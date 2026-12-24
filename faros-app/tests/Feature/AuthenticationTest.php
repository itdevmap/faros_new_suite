<?php

namespace Tests\Feature;

use App\Models\AuthEvent;
use App\Models\User;
use App\Services\AuthEventRecorder;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Tests\TestCase;

class AuthenticationTest extends TestCase
{
    use DatabaseTransactions;

    private const PASSWORD = 'OnlyForTesting421!';

    protected function setUp(): void
    {
        parent::setUp();
        RateLimiter::clear($this->throttleKey());
    }

    private function throttleKey(string $email = 'auth-test@example.invalid'): string
    {
        return 'login:'.hash_hmac('sha256', $email.'|127.0.0.1', config('app.key'));
    }

    private function user(array $attributes = []): User
    {
        return User::factory()->create(array_merge(['email' => 'auth-test@example.invalid', 'password' => self::PASSWORD], $attributes));
    }

    public function test_login_form_is_accessible_and_does_not_offer_public_registration(): void
    {
        $response = $this->get('/login')->assertOk()->assertSee('for="nik"', false)->assertSee('for="password"', false)->assertSee('name="_token"', false)->assertDontSee('Daftar akun');
        if ($directory = getenv('FAROS_NIK_BROWSER_OUTPUT')) {
            $html = preg_replace('~<script\b[^>]*>.*?</script>~si', '', $response->getContent());
            $html = preg_replace('~<input[^>]*name="_token"[^>]*>|<meta[^>]*name="csrf-token"[^>]*>~i', '', $html);
            file_put_contents($directory.'/login.synthetic.html', $html);
        }
        $this->get('/register')->assertNotFound();
    }

    public function test_guests_cannot_access_the_workspace(): void
    {
        foreach (['/dashboard', '/workspace/bank', '/workspace/working-capital', '/workspace/administration'] as $path) {
            $this->get($path)->assertRedirect('/login');
        }
    }

    public function test_expired_login_form_opens_a_fresh_form_and_accepts_a_new_login(): void
    {
        $this->enforceCsrf();
        $user = $this->user();
        $this->post('/login', [
            '_token' => 'stale-token', 'email' => $user->email, 'password' => self::PASSWORD,
        ])->assertStatus(303)->assertRedirect('/login?expired=1')
            ->assertSessionMissing('_old_input.password');
        $this->assertGuest();
        $this->assertDatabaseMissing('auth_events', ['action' => 'login.succeeded', 'user_id' => $user->id]);

        $this->get('/login?expired=1')->assertOk()->assertHeader('Cache-Control', 'no-store, private')
            ->assertSee('Sesi login berakhir. Silakan masuk kembali.');
        $this->post('/login', [
            '_token' => session()->token(), 'email' => $user->email, 'password' => self::PASSWORD,
        ])->assertRedirect('/dashboard');
        $this->assertAuthenticatedAs($user);
    }

    public function test_expired_workspace_session_signals_login_for_ajax_get_and_post(): void
    {
        $this->enforceCsrf();
        $this->getJson('/workspace/ar')->assertUnauthorized()->assertHeader('X-Faros-Session-Expired', '1');
        $this->postJson('/context/source', ['_token' => 'stale-token'])
            ->assertStatus(419)->assertHeader('X-Faros-Session-Expired', '1');
    }

    public function test_stale_form_from_an_active_session_requires_refresh_without_logging_out(): void
    {
        $this->enforceCsrf();
        $user = $this->user();
        $this->actingAs($user)->postJson('/logout', ['_token' => 'stale-token'])
            ->assertStatus(419)->assertHeaderMissing('X-Faros-Session-Expired')
            ->assertJsonPath('message', 'Sesi formulir telah berakhir. Muat ulang halaman sebelum melanjutkan.');
        $this->assertAuthenticatedAs($user);
    }

    private function enforceCsrf(): void
    {
        $this->app->instance(PreventRequestForgery::class, new class($this->app, $this->app['encrypter']) extends PreventRequestForgery
        {
            protected function runningUnitTests()
            {
                return false;
            }
        });
    }

    public function test_active_user_can_login_with_normalized_email_and_hashed_password(): void
    {
        $user = $this->user();
        $this->assertNotSame(self::PASSWORD, $user->password);
        $this->assertTrue(Hash::check(self::PASSWORD, $user->password));
        $this->post('/login', ['email' => ' AUTH-TEST@EXAMPLE.INVALID ', 'password' => self::PASSWORD])->assertRedirect('/dashboard');
        $this->assertAuthenticatedAs($user);
        $this->assertDatabaseHas('auth_events', ['action' => 'login.succeeded', 'user_id' => $user->id]);
        $this->get('/login')->assertRedirect('/dashboard');
    }

    public function test_wrong_password_is_rejected_without_logging_plaintext_identity_or_secret(): void
    {
        $this->user();
        $this->post('/login', ['email' => 'auth-test@example.invalid', 'password' => 'NeverLogThis123!'])->assertSessionHasErrors('email')->assertSessionMissing('_old_input.password');
        $this->assertGuest();
        $event = AuthEvent::where('action', 'login.failed')->sole();
        $this->assertSame(64, strlen($event->identity_hash));
        $json = $event->toJson();
        $this->assertStringNotContainsString('auth-test@example.invalid', $json);
        $this->assertStringNotContainsString('NeverLogThis123!', $json);
        $this->assertNull($event->user_id);
    }

    public function test_login_regenerates_session_id_and_preserves_intended_state(): void
    {
        $this->user();
        $this->withSession(['marker' => 'before-login']);
        $before = session()->getId();
        $this->post('/login', ['email' => 'auth-test@example.invalid', 'password' => self::PASSWORD])
            ->assertRedirect('/dashboard')->assertSessionHas('marker', 'before-login');
        $this->assertNotSame($before, session()->getId());
    }

    public function test_inactive_account_cannot_login(): void
    {
        $this->user(['is_active' => false]);
        $this->post('/login', ['email' => 'auth-test@example.invalid', 'password' => self::PASSWORD])->assertSessionHasErrors('email');
        $this->assertGuest();
    }

    public function test_missing_and_array_credentials_are_validation_errors(): void
    {
        $this->post('/login', [])->assertSessionHasErrors(['nik', 'password']);
        $this->post('/login', ['email' => ['invalid'], 'password' => ['invalid']])->assertSessionHasErrors(['email', 'password']);
        $this->assertGuest();
    }

    public function test_sixth_failed_attempt_is_throttled_even_with_correct_password(): void
    {
        $this->user();
        for ($i = 0; $i < 5; $i++) {
            $this->post('/login', ['email' => 'auth-test@example.invalid', 'password' => 'wrong'])->assertSessionHasErrors('email');
        }
        $this->post('/login', ['email' => 'auth-test@example.invalid', 'password' => self::PASSWORD])->assertSessionHasErrors('email');
        $this->assertGuest();
        $this->assertDatabaseHas('auth_events', ['action' => 'login.throttled']);
    }

    public function test_deactivated_account_loses_an_existing_session(): void
    {
        $user = $this->user(['is_active' => false]);
        $this->actingAs($user)->get('/dashboard')->assertRedirect('/login');
        $this->assertGuest();
        $this->assertDatabaseHas('auth_events', ['action' => 'session.revoked', 'user_id' => $user->id]);
    }

    public function test_logout_invalidates_authentication_and_records_event(): void
    {
        $user = $this->user();
        $this->actingAs($user)->post('/logout')->assertRedirect('/login');
        $this->assertGuest();
        $this->assertDatabaseHas('auth_events', ['action' => 'logout', 'user_id' => $user->id]);
        $this->get('/logout')->assertMethodNotAllowed();
    }

    public function test_audit_failure_does_not_leave_the_user_authenticated(): void
    {
        $this->user();
        $this->mock(AuthEventRecorder::class, function ($mock) {
            $mock->shouldReceive('record')->once()->andThrow(new \RuntimeException('Audit unavailable'));
        });
        $this->post('/login', ['email' => 'auth-test@example.invalid', 'password' => self::PASSWORD])->assertServerError();
        $this->assertGuest();
    }
}
