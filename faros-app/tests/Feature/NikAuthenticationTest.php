<?php

namespace Tests\Feature;

use App\Models\AuthEvent;
use App\Models\User;
use App\Services\AuthEventRecorder;
use App\Services\UserNik;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\RateLimiter;
use Tests\TestCase;

class NikAuthenticationTest extends TestCase
{
    use DatabaseTransactions;

    private const PASSWORD = 'OnlyForTesting421!';

    protected function setUp(): void
    {
        parent::setUp();
        foreach (['0012-ab/3', 'nik-test@example.invalid'] as $identity) {
            RateLimiter::clear('login:'.hash_hmac('sha256', $identity.'|127.0.0.1', config('app.key')));
        }
    }

    private function user(bool $mapped = true, bool $active = true): User
    {
        $user = User::factory()->create(['email' => 'nik-test@example.invalid', 'password' => self::PASSWORD, 'is_active' => $active]);
        if ($mapped) {
            $user->nik = '0012-AB/3';
            $user->save();
        }

        return $user;
    }

    public function test_nik_login_preserves_leading_zero_normalizes_case_and_regenerates_session(): void
    {
        $user = $this->user();
        $this->withSession(['marker' => 'preserve', 'url.intended' => '/workspace/administration?tab=Pengguna']);
        $before = session()->getId();
        $this->post('/login', ['nik' => ' 0012-ab/3 ', 'password' => self::PASSWORD])
            ->assertRedirect('/workspace/administration?tab=Pengguna')->assertSessionHas('marker', 'preserve');
        $this->assertAuthenticatedAs($user);
        $this->assertNotSame($before, session()->getId());
        $this->assertDatabaseHas('auth_events', ['user_id' => $user->id, 'action' => 'login.succeeded']);
        $this->post('/logout')->assertRedirect('/login');
        $this->assertGuest();
    }

    public function test_email_transition_accepts_only_unmapped_accounts_in_both_form_versions(): void
    {
        $user = $this->user(false);
        foreach (['nik', 'email'] as $field) {
            $this->post('/login', [$field => ' NIK-TEST@EXAMPLE.INVALID ', 'password' => self::PASSWORD])->assertRedirect('/dashboard');
            $this->assertAuthenticatedAs($user);
            $this->post('/logout');
        }
        $user->nik = '0012-AB/3';
        $user->save();
        foreach (['nik', 'email'] as $field) {
            $this->post('/login', [$field => $user->email, 'password' => self::PASSWORD])->assertSessionHasErrors($field);
            $this->assertGuest();
        }
    }

    public function test_inactive_accounts_and_wrong_passwords_are_rejected_without_flashing_nik(): void
    {
        $user = $this->user(true, false);
        $this->post('/login', ['nik' => $user->nik, 'password' => self::PASSWORD])
            ->assertSessionHasErrors('nik')->assertSessionMissing('_old_input.nik')->assertSessionMissing('_old_input.password');
        $this->assertGuest();
        $user->update(['is_active' => true]);
        $this->post('/login', ['nik' => $user->nik, 'password' => 'NeverLogThis123!'])->assertSessionHasErrors('nik');
        $this->assertGuest();
        foreach (AuthEvent::where('action', 'login.failed')->get() as $event) {
            $this->assertStringNotContainsString($user->nik, $event->toJson());
            $this->assertStringNotContainsString('NeverLogThis123!', $event->toJson());
        }
    }

    public function test_case_variants_share_the_same_nik_rate_limit(): void
    {
        $this->user();
        for ($attempt = 0; $attempt < 5; $attempt++) {
            $this->post('/login', ['nik' => $attempt % 2 ? '0012-AB/3' : ' 0012-ab/3 ', 'password' => 'wrong'])->assertSessionHasErrors('nik');
        }
        $this->post('/login', ['nik' => '0012-AB/3', 'password' => self::PASSWORD])->assertSessionHasErrors('nik');
        $this->assertGuest();
        $this->assertDatabaseHas('auth_events', ['action' => 'login.throttled']);
    }

    public function test_cached_email_and_new_identity_field_share_the_same_rate_limit(): void
    {
        $user = $this->user(false);
        for ($attempt = 0; $attempt < 5; $attempt++) {
            $field = $attempt % 2 ? 'nik' : 'email';
            $this->post('/login', [$field => $user->email, 'password' => 'wrong'])->assertSessionHasErrors($field);
        }
        $this->post('/login', ['nik' => $user->email, 'password' => self::PASSWORD])->assertSessionHasErrors('nik');
        $this->assertGuest();
        $this->assertDatabaseHas('auth_events', ['action' => 'login.throttled']);
    }

    public function test_malformed_nik_cannot_fall_back_to_another_supplied_email(): void
    {
        $user = $this->user(false);
        foreach ([['invalid'], 'HAS SPACE', 'x<script>', '', str_repeat('1', 65)] as $invalid) {
            $this->post('/login', ['nik' => $invalid, 'email' => $user->email, 'password' => self::PASSWORD])
                ->assertSessionHasErrors('nik')->assertSessionMissing('_old_input.nik')->assertSessionMissing('_old_input.email');
            $this->assertGuest();
        }
    }

    public function test_schema_not_yet_migrated_rejects_nik_without_an_unknown_column_error(): void
    {
        $this->partialMock(UserNik::class)->shouldReceive('ready')->once()->andReturn(false);
        $this->post('/login', ['nik' => '0012-AB/3', 'password' => self::PASSWORD])->assertSessionHasErrors('nik');
        $this->assertGuest();
    }

    public function test_email_transition_remains_accessible_before_schema_migration(): void
    {
        $user = $this->user(false);
        $this->partialMock(UserNik::class)->shouldReceive('ready')->once()->andReturn(false);
        $this->post('/login', ['nik' => $user->email, 'password' => self::PASSWORD])->assertRedirect('/dashboard');
        $this->assertAuthenticatedAs($user);
    }

    public function test_nik_audit_failure_fails_closed(): void
    {
        $user = $this->user();
        $this->mock(AuthEventRecorder::class)->shouldReceive('record')->once()->andThrow(new \RuntimeException('Audit unavailable'));
        $this->post('/login', ['nik' => $user->nik, 'password' => self::PASSWORD])->assertServerError();
        $this->assertGuest();
    }
}
