<?php

namespace Tests\Feature;

use App\Models\AuditEvent;
use App\Models\Role;
use App\Models\User;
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
        $before = $target->getRawOriginal();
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
}
