<?php

namespace Tests\Feature;

use App\Models\BankAccount;
use App\Models\MailboxConnection;
use App\Models\MailFetchRun;
use App\Models\OAuthChallenge;
use App\Models\Role;
use App\Models\StatementImport;
use App\Models\User;
use App\Services\AuditTrailService;
use App\Services\Gmail\GmailApi;
use App\Services\Gmail\GmailFetch;
use App\Services\Gmail\GmailOAuth;
use App\Services\Intake\StatementIntake;
use App\Services\SecurityAdministration;
use App\Services\SecurityCatalog;
use Carbon\CarbonImmutable;
use DomainException;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\Client\Factory;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

class GmailPhase04Test extends TestCase
{
    use DatabaseTransactions;

    private User $admin;

    private User $operator;

    private BankAccount $account;

    private MailboxConnection $mailbox;

    protected function setUp(): void
    {
        parent::setUp();
        Queue::fake();
        Http::preventStrayRequests();
        Storage::fake('statements');
        app(SecurityCatalog::class)->install();
        config(['app.url' => 'http://127.0.0.1:8871', 'gmail.redirect_uri' => 'http://127.0.0.1:8871/gmail/callback', 'gmail.client_id' => 'contract.apps.googleusercontent.com', 'gmail.client_secret' => 'synthetic-oauth-client-secret']);
        $this->admin = User::factory()->create();
        $this->give($this->admin, 'system_admin');
        $this->operator = User::factory()->create();
        $this->give($this->operator, 'finance_staff');
        $company = app(SecurityAdministration::class)->company($this->admin, ['company_code' => 'GMAIL_QA', 'company_name' => 'Synthetic Gmail QA']);
        app(SecurityAdministration::class)->grantCompany($this->admin, $this->operator->id, $company->id, true, false);
        $this->account = app(StatementIntake::class)->account($this->admin, ['company_id' => $company->id, 'environment' => 'Testing', 'bank_code' => 'QA_BANK', 'account_number' => '123456789012', 'currency_code' => 'IDR']);
        $this->mailbox = app(GmailOAuth::class)->create($this->admin, ['bank_account_id' => $this->account->id, 'mailbox_address' => 'operations@example.invalid', 'allowed_senders' => ['statement@bank.example.invalid']]);
    }

    private function give(User $u, string $r): void
    {
        DB::table('user_roles')->insert(['user_id' => $u->id, 'role_id' => Role::where('code', $r)->value('id')]);
    }

    private function fake(?callable $business = null, array $token = []): void
    {
        Http::swap(new Factory);
        Http::preventStrayRequests();
        Http::fake(function ($r) use ($business, $token) {
            if ($r->url() === 'https://oauth2.googleapis.com/token') {
                return Http::response($token + ['access_token' => 'synthetic-access-token', 'refresh_token' => 'synthetic-refresh-token', 'token_type' => 'Bearer', 'scope' => config('gmail.scope'), 'expires_in' => 3600]);
            }
            if (str_ends_with($r->url(), '/profile')) {
                return Http::response(['emailAddress' => 'operations@example.invalid']);
            }

            return $business ? $business($r) : Http::response(['messages' => []]);
        });
    }

    private function start(): array
    {
        $url = app(GmailOAuth::class)->start($this->admin, $this->mailbox->id, 'synthetic-session');
        parse_str(parse_url($url, PHP_URL_QUERY), $q);

        return $q;
    }

    private function connect(): void
    {
        $this->fake();
        $q = $this->start();
        app(GmailOAuth::class)->callback($this->admin, $q['state'], 'synthetic-code', 'synthetic-session');
        $this->mailbox->refresh();
    }

    private function request(array $extra = []): MailFetchRun
    {
        return app(GmailFetch::class)->request($this->operator, $this->mailbox->id, $extra + ['period_start' => '2026-11-01', 'period_end' => '2026-11-15', 'request_key' => (string) Str::uuid()]);
    }

    private function message(string $id = 'msg-1', ?array $headers = null): array
    {
        return ['id' => $id, 'internalDate' => (string) (CarbonImmutable::parse('2026-11-10T12:00:00+07:00')->timestamp * 1000), 'payload' => ['mimeType' => 'multipart/mixed', 'headers' => $headers ?? [['name' => 'From', 'value' => 'Bank <statement@bank.example.invalid>'], ['name' => 'Authentication-Results', 'value' => 'mx.google.com; dkim=pass header.i=@bank.example.invalid; dmarc=pass header.from=bank.example.invalid']], 'parts' => [['partId' => '1', 'filename' => 'statement.csv', 'body' => ['attachmentId' => 'att-1']]]]];
    }

    private function attachment(): array
    {
        return ['data' => rtrim(strtr(base64_encode(file_get_contents(resource_path('fixtures/statements/statement-synthetic.csv'))), '+/', '-_'), '=')];
    }

    public function test_oauth_state_pkce_readonly_encrypted_tokens_and_disabled_schedule(): void
    {
        $this->fake();
        $q = $this->start();
        $this->assertSame(config('gmail.scope'), $q['scope']);
        $this->assertSame('offline', $q['access_type']);
        $this->assertSame('S256', $q['code_challenge_method']);
        $row = OAuthChallenge::where('state_hash', hash('sha256', $q['state']))->sole();
        $this->assertSame(rtrim(strtr(base64_encode(hash('sha256', $row->verifier, true)), '+/', '-_'), '='), $q['code_challenge']);
        $this->assertNotSame($row->verifier, DB::table('oauth_challenges')->where('id', $row->id)->value('verifier'));
        app(GmailOAuth::class)->callback($this->admin, $q['state'], 'synthetic-code', 'synthetic-session');
        $this->mailbox->refresh();
        $this->assertTrue($this->mailbox->is_active);
        $this->assertFalse($this->mailbox->schedule_enabled);
        $raw = DB::table('mailbox_connections')->where('id', $this->mailbox->id)->value('tokens');
        $this->assertStringNotContainsString('synthetic-refresh-token', $raw);
        $this->assertArrayNotHasKey('tokens', $this->mailbox->toArray());
        $audit = DB::table('audit_events')->where('module', 'gmail')->pluck('after_data')->implode('');
        $this->assertStringNotContainsString('synthetic-access-token', $audit);
        $this->assertStringNotContainsString('operations@', $audit);
    }

    public function test_expired_wrong_actor_session_and_replayed_state_are_rejected_before_http(): void
    {
        $q = $this->start();
        $other = User::factory()->create();
        $this->give($other, 'system_admin');
        foreach ([[$this->admin, $q['state'], 'wrong-session'], [$other, $q['state'], 'synthetic-session'], [$this->admin, str_repeat('x', 64), 'synthetic-session']] as [$u,$state,$session]) {
            try {
                app(GmailOAuth::class)->callback($u, $state, 'code', $session);
                $this->fail();
            } catch (DomainException $e) {
                $this->assertSame('GMAIL_STATE_INVALID', $e->getMessage());
            }
        }
        Http::assertNothingSent();
        OAuthChallenge::where('state_hash', hash('sha256', $q['state']))->update(['expires_at' => now()->subMinute()]);
        try {
            app(GmailOAuth::class)->callback($this->admin, $q['state'], 'code', 'synthetic-session');
            $this->fail();
        } catch (DomainException $e) {
            $this->assertSame('GMAIL_STATE_INVALID', $e->getMessage());
        }
        $this->connect();
        $used = OAuthChallenge::whereNotNull('used_at')->first();
        $this->assertNotNull($used);
        // The original raw state was not persisted. Replay a known successfully consumed challenge.
        $this->fake();
        $q2 = $this->start();
        app(GmailOAuth::class)->callback($this->admin, $q2['state'], 'code', 'synthetic-session');
        try {
            app(GmailOAuth::class)->callback($this->admin, $q2['state'], 'code', 'synthetic-session');
            $this->fail();
        } catch (DomainException $e) {
            $this->assertSame('GMAIL_STATE_INVALID', $e->getMessage());
        }
    }

    public function test_wider_scope_identity_mismatch_and_provider_failure_cannot_activate(): void
    {
        foreach (['scope', 'identity', 'provider'] as $kind) {
            $q = $this->start();
            $this->fake(null, $kind === 'scope' ? ['scope' => 'https://mail.google.com/'] : []);
            if ($kind === 'identity') {
                Http::swap(new Factory);
                Http::fake(fn ($r) => str_ends_with($r->url(), '/profile') ? Http::response(['emailAddress' => 'wrong@example.invalid']) : Http::response(['access_token' => 'synthetic-token', 'refresh_token' => 'synthetic-refresh', 'token_type' => 'Bearer', 'scope' => config('gmail.scope'), 'expires_in' => 3600]));
            }
            if ($kind === 'provider') {
                Http::swap(new Factory);
                Http::fake(fn () => Http::response(['error' => 'private-remote-message'], 400));
            }
            try {
                app(GmailOAuth::class)->callback($this->admin, $q['state'], 'code', 'synthetic-session');
                $this->fail();
            } catch (DomainException $e) {
                $this->assertStringStartsWith('GMAIL_', $e->getMessage());
                $this->assertStringNotContainsString('private-remote-message', $e->getMessage());
            }
            $this->assertFalse($this->mailbox->fresh()->is_active);
            $this->assertNull($this->mailbox->fresh()->tokens);
            $this->assertNotNull(OAuthChallenge::where('state_hash', hash('sha256', $q['state']))->value('used_at'));
        }
    }

    public function test_unconfigured_oauth_unsafe_redirect_and_no_permission_fail_closed(): void
    {
        config(['gmail.client_id' => null]);
        try {
            $this->start();
            $this->fail();
        } catch (DomainException $e) {
            $this->assertSame('GMAIL_OAUTH_NOT_CONFIGURED', $e->getMessage());
        }
        config(['gmail.client_id' => 'contract.apps.googleusercontent.com', 'gmail.redirect_uri' => 'https://evil.invalid/gmail/callback']);
        try {
            $this->start();
            $this->fail();
        } catch (DomainException $e) {
            $this->assertSame('GMAIL_REDIRECT_INVALID', $e->getMessage());
        }
        $this->actingAs($this->operator)->post('/gmail/connections', [])->assertForbidden();
        Http::assertNothingSent();
    }

    public function test_readonly_fetch_stores_quarantined_attachment_with_all_duplicate_origins(): void
    {
        $this->connect();
        $this->fake(function ($r) {
            $path = parse_url($r->url(), PHP_URL_PATH);
            if (str_ends_with($path, '/messages')) {
                return Http::response(['messages' => [['id' => 'msg-1'], ['id' => 'msg-2']]]);
            }if (str_contains($path, '/attachments/')) {
                return Http::response($this->attachment());
            }

return Http::response($this->message(str_ends_with($path, 'msg-2') ? 'msg-2' : 'msg-1'));
        });
        $run = $this->request();
        app(GmailFetch::class)->execute($run->id);
        $run->refresh();
        $this->assertSame('completed', $run->status);
        $this->assertSame(2, $run->processed_count);
        $this->assertSame(1, $run->imported_count);
        $this->assertSame(1, $run->skipped_count);
        $i = StatementImport::where('bank_account_id', $this->account->id)->sole();
        $this->assertSame('gmail', $i->source);
        $this->assertSame('quarantined', $i->status);
        $this->assertSame(2, DB::table('statement_origins')->where('statement_import_id', $i->id)->count());
        $this->assertCount(1, Storage::disk('statements')->allFiles());
        foreach (Http::recorded() as [$request,$response]) {
            $this->assertSame('GET', $request->method());
        }
        $retry = $this->request();
        app(GmailFetch::class)->execute($retry->id);
        $this->assertSame(0, $retry->fresh()->imported_count);
        $this->assertSame(2, DB::table('statement_origins')->where('statement_import_id', $i->id)->count());
        $this->assertTrue(app(AuditTrailService::class)->verify());
    }

    public function test_spoofed_unknown_and_out_of_window_messages_are_skipped_not_approved(): void
    {
        $this->connect();
        foreach (['missing-auth', 'unknown-sender', 'duplicate-from', 'old-date'] as $kind) {
            $message = $this->message();
            if ($kind === 'missing-auth') {
                $message['payload']['headers'] = [['name' => 'From', 'value' => 'statement@bank.example.invalid']];
            }if ($kind === 'unknown-sender') {
                $message['payload']['headers'][0]['value'] = 'attacker@example.invalid';
            }if ($kind === 'duplicate-from') {
                $message['payload']['headers'][] = ['name' => 'From', 'value' => 'statement@bank.example.invalid'];
            }if ($kind === 'old-date') {
                $message['internalDate'] = '1';
            }
            $this->fake(fn ($r) => Http::response(str_ends_with(parse_url($r->url(), PHP_URL_PATH), '/messages') ? ['messages' => [['id' => 'msg-1']]] : $message));
            $run = $this->request();
            app(GmailFetch::class)->execute($run->id);
            $this->assertSame('completed', $run->fresh()->status);
            $this->assertSame(1, $run->fresh()->skipped_count);
        }
        $this->assertSame(0, StatementImport::where('bank_account_id', $this->account->id)->count());
    }

    public function test_expired_token_refresh_is_encrypted_and_unauthorized_api_error_sanitized(): void
    {
        $this->connect();
        $tokens = $this->mailbox->tokens;
        $tokens['expires_at'] = 1;
        $this->mailbox->update(['tokens' => $tokens]);
        $this->fake();
        $run = $this->request();
        app(GmailFetch::class)->execute($run->id);
        $this->assertSame('completed', $run->fresh()->status);
        $this->assertGreaterThan(now()->timestamp, $this->mailbox->fresh()->tokens['expires_at']);
        $this->assertDatabaseHas('audit_events', ['action' => 'mailbox.token_refreshed']);
        $this->fake(fn () => Http::response(['error' => 'SENSITIVE_PROVIDER_ERROR'], 401));
        $failed = $this->request();
        app(GmailFetch::class)->execute($failed->id);
        $this->assertSame('GMAIL_REAUTHORIZE_REQUIRED', $failed->fresh()->error_code);
        $this->assertStringNotContainsString('SENSITIVE', DB::table('audit_events')->where('module', 'gmail')->pluck('after_data')->implode(''));
    }

    public function test_refresh_omitted_scope_uses_previously_verified_readonly_grant(): void
    {
        $this->connect();
        $tokens = $this->mailbox->tokens;
        $tokens['expires_at'] = 1;
        $this->mailbox->update(['tokens' => $tokens]);
        Http::swap(new Factory);
        Http::fake(fn ($r) => $r->method() === 'POST' ? Http::response(['access_token' => 'synthetic-refreshed-access', 'token_type' => 'Bearer', 'expires_in' => 3600]) : Http::response(['messages' => []]));
        $run = $this->request();
        app(GmailFetch::class)->execute($run->id);
        $this->assertSame('completed', $run->fresh()->status);
        $this->assertSame(config('gmail.scope'), $this->mailbox->fresh()->tokens['scope']);
    }

    public function test_fetch_idempotence_conflict_pending_and_schedule_require_scoped_operator(): void
    {
        try {
            $this->request();
            $this->fail();
        } catch (DomainException $e) {
            $this->assertSame('GMAIL_CONNECTION_NOT_READY', $e->getMessage());
        }
        $this->connect();
        app(GmailFetch::class)->schedule($this->operator, $this->mailbox->id, true);
        $this->assertTrue($this->mailbox->fresh()->schedule_enabled);
        $this->assertSame($this->operator->id, $this->mailbox->fresh()->actor_id);
        $key = (string) Str::uuid();
        $run = $this->request(['request_key' => $key]);
        $this->assertSame($run->id, $this->request(['request_key' => $key])->id);
        foreach ([[], ['request_key' => $key, 'period_end' => '2026-11-14']] as $data) {
            try {
                $this->request($data);
                $this->fail();
            } catch (DomainException) {
                $this->addToAssertionCount(1);
            }
        }
        $this->actingAs($this->admin)->post('/gmail/connections/'.$this->mailbox->id.'/fetch', [])->assertForbidden();
        app(GmailOAuth::class)->deactivate($this->admin, $this->mailbox->id);
        $this->assertNull($this->mailbox->fresh()->tokens);
        $this->assertFalse($this->mailbox->fresh()->schedule_enabled);
        app(GmailFetch::class)->execute($run->id);
        $this->assertSame('failed', $run->fresh()->status);
    }

    public function test_connection_and_actor_revocation_and_wrong_scope_status_fail_closed(): void
    {
        $this->connect();
        $run = $this->request();
        app(SecurityAdministration::class)->grantCompany($this->admin, $this->operator->id, $this->account->company_id, false, false);
        app(GmailFetch::class)->execute($run->id);
        $this->assertSame('failed', $run->fresh()->status);
        $this->actingAs($this->operator)->get('/gmail/runs/'.$run->id)->assertForbidden();
        $stranger = User::factory()->create();
        $this->give($stranger, 'finance_staff');
        $this->actingAs($stranger)->post('/gmail/connections/'.$this->mailbox->id.'/fetch', [])->assertForbidden();
        $this->assertSame(0, StatementImport::where('bank_account_id', $this->account->id)->count());
        $this->assertTrue(app(AuditTrailService::class)->verify());
    }

    public function test_pagination_and_transient_retry_and_forbidden_resource_do_not_write_email(): void
    {
        $this->connect();
        $calls = 0;
        $this->fake(function ($r) use (&$calls) {
            $calls++;
            if ($calls === 1) {
                return Http::response('', 503);
            }

return str_contains($r->url(), 'pageToken=second') ? Http::response(['messages' => []]) : Http::response(['messages' => [], 'nextPageToken' => 'second']);
        });
        $run = $this->request();
        app(GmailFetch::class)->execute($run->id);
        $this->assertSame('completed',$run->fresh()->status);
        $this->assertSame(3,$calls);
        try {
            app(GmailApi::class)->get($this->mailbox,'messages/send');
            $this->fail();
        } catch (DomainException $e) {
            $this->assertSame('GMAIL_RESOURCE_FORBIDDEN',$e->getMessage());
        }
        foreach (Http::recorded() as [$request,$response]) {
            $this->assertSame('GET',$request->method());
        }
    }
}
