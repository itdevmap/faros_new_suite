<?php

namespace Tests\Feature;

use App\Models\AuditEvent;
use App\Models\Role;
use App\Models\User;
use App\Services\SecurityAdministration;
use App\Services\SecurityCatalog;
use App\Services\UserNik;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class UserNikTest extends TestCase
{
    use DatabaseTransactions;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        app(SecurityCatalog::class)->install();
        $this->admin = User::factory()->create();
        DB::table('user_roles')->insert(['user_id' => $this->admin->id, 'role_id' => Role::where('code', 'system_admin')->value('id')]);
    }

    public function test_missing_migration_is_a_validation_error_instead_of_an_unknown_column_query(): void
    {
        $this->partialMock(UserNik::class)->shouldReceive('ready')->once()->andReturn(false);
        $this->actingAs($this->admin)->from('/workspace/administration?tab=Pengguna')
            ->post(route('control.users.nik', $this->admin->id), ['nik' => '001234'])
            ->assertSessionHasErrors('nik');
    }

    public function test_an_unprivileged_user_cannot_change_an_account_identity(): void
    {
        $other = User::factory()->create();
        $this->actingAs($other)->post(route('control.users.nik', $this->admin->id), ['nik' => '001234'])->assertForbidden();
    }

    public function test_assignment_preserves_leading_zero_and_does_not_change_other_account_fields(): void
    {
        $this->assertTrue(app(UserNik::class)->ready(), 'Apply the NIK migration to the isolated QA schema before this test.');
        $target = User::factory()->create();
        $before = $target->fresh()->getRawOriginal();
        app(UserNik::class)->assign($this->admin, $target->id, ['nik' => ' 001234 ']);
        $target->refresh();
        $this->assertSame('001234', $target->nik);
        foreach (['email', 'password', 'is_active', 'remember_token'] as $field) {
            $this->assertSame($before[$field] ?? null, $target->getRawOriginal($field));
        }
        $this->assertArrayNotHasKey('nik', $target->toArray());
        $event = AuditEvent::where('action', 'user.nik_changed')->where('entity_id', (string) $target->id)->sole();
        $this->assertStringNotContainsString('001234', $event->toJson());
    }

    public function test_duplicate_nik_is_rejected_without_overwriting_the_existing_owner(): void
    {
        $this->assertTrue(app(UserNik::class)->ready(), 'Apply the NIK migration to the isolated QA schema before this test.');
        $first = User::factory()->create();
        $second = User::factory()->create();
        app(UserNik::class)->assign($this->admin, $first->id, ['nik' => '001234']);
        try {
            app(UserNik::class)->assign($this->admin, $second->id, ['nik' => '001234']);
            $this->fail('Duplicate NIK was accepted');
        } catch (ValidationException $error) {
            $this->assertArrayHasKey('nik', $error->errors());
        }
        $this->assertSame('001234', $first->fresh()->nik);
        $this->assertNull($second->fresh()->nik);
    }

    public function test_assignment_normalizes_case_and_rejects_email_or_whitespace_identities(): void
    {
        $target = User::factory()->create();
        app(UserNik::class)->assign($this->admin, $target->id, ['nik' => ' 0012-ab/3 ']);
        $this->assertSame('0012-AB/3', $target->fresh()->nik);
        foreach (['user@example.invalid', 'HAS SPACE', ['invalid'], str_repeat('0', 65)] as $invalid) {
            $this->actingAs($this->admin)->post(route('control.users.nik', $target->id), ['nik' => $invalid])->assertSessionHasErrors('nik');
            $this->assertSame('0012-AB/3', $target->fresh()->nik);
        }
        $other = User::factory()->create();
        $this->post(route('control.users.nik', $other->id), ['nik' => '0012-ab/3'])->assertSessionHasErrors('nik');
        $this->assertNull($other->fresh()->nik);
    }

    public function test_new_user_nik_is_assigned_atomically_and_duplicate_rolls_back_the_user(): void
    {
        $service = app(SecurityAdministration::class);
        $input = ['name' => 'Synthetic NIK QA', 'email' => 'nik-new@example.invalid', 'password' => 'OnlyForTesting421!', 'nik' => ' 00017-qa '];
        $created = $service->user($this->admin, $input);
        $this->assertSame('00017-QA', $created->fresh()->nik);
        $this->assertSame(0, $created->roles()->count());
        $this->assertSame(0, DB::table('user_company_access')->where('user_id', $created->id)->count());
        try {
            $service->user($this->admin, array_replace($input, ['email' => 'nik-duplicate@example.invalid']));
            $this->fail('Duplicate identity allowed a new account');
        } catch (ValidationException $error) {
            $this->assertArrayHasKey('nik', $error->errors());
        }
        $this->assertDatabaseMissing('users', ['email' => 'nik-duplicate@example.invalid']);
        $this->assertSame('00017-QA', $created->fresh()->nik);
    }

    public function test_user_management_shows_nik_controls_only_to_authorized_administrators(): void
    {
        $this->admin->update(['name' => 'Synthetic NIK Administrator', 'email' => 'nik-ui@example.invalid']);
        app(UserNik::class)->assign($this->admin, $this->admin->id, ['nik' => '00019-QA']);
        $response = $this->actingAs($this->admin)->get('/workspace/administration?tab=Pengguna&q=nik-ui%40example.invalid');
        $response->assertOk()->assertSee('Atur NIK')->assertSee('name="nik"', false)->assertHeader('Cache-Control', 'no-store, private');
        if ($directory = getenv('FAROS_NIK_BROWSER_OUTPUT')) {
            $html = preg_replace('~<script\b[^>]*>.*?</script>~si', '', $response->getContent());
            $html = preg_replace('~<input[^>]*name="_token"[^>]*>|<meta[^>]*name="csrf-token"[^>]*>~i', '', $html);
            file_put_contents($directory.'/users.synthetic.html', $html);
        }
        $this->actingAs(User::factory()->create())->get('/workspace/administration?tab=Pengguna')->assertForbidden();
    }

    public function test_create_user_endpoint_accepts_nik_and_the_user_can_login_immediately(): void
    {
        $this->actingAs($this->admin)->post(route('control.users.create'), [
            'name' => 'Synthetic NIK Account', 'email' => 'nik-http@example.invalid', 'nik' => '00020-qa', 'password' => 'OnlyForTesting421!',
        ])->assertSessionHasNoErrors();
        $target = User::where('email', 'nik-http@example.invalid')->sole();
        $this->assertSame('00020-QA', $target->nik);
        $this->post('/logout');
        $this->post('/login', ['nik' => '00020-QA', 'password' => 'OnlyForTesting421!'])->assertRedirect('/dashboard');
        $this->assertAuthenticatedAs($target);
    }
}
