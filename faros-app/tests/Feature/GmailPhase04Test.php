<?php

namespace Tests\Feature;

use App\Models\BankAccount;
use App\Models\GmailInboxAttachment;
use App\Models\GmailInboxMessage;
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

    private function fake(?callable $business = null, array $token = [], string $historyId = '100'): void
    {
        Http::swap(new Factory);
        Http::preventStrayRequests();
        Http::fake(function ($r) use ($business, $token, $historyId) {
            if ($r->url() === 'https://oauth2.googleapis.com/token') {
                return Http::response($token + ['access_token' => 'synthetic-access-token', 'refresh_token' => 'synthetic-refresh-token', 'token_type' => 'Bearer', 'scope' => config('gmail.scope'), 'expires_in' => 3600]);
            }
            if (str_ends_with($r->url(), '/profile')) {
                return Http::response(['emailAddress' => 'operations@example.invalid', 'historyId' => $historyId]);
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
        return ['data' => rtrim(strtr(base64_encode(file_get_contents(base_path('tests/Fixtures/bank-documents/statements/statement-synthetic.csv'))), '+/', '-_'), '=')];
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

    public function test_card_mailbox_routes_only_unambiguous_card_attachments(): void
    {
        $this->connect();
        $bank = \App\Models\Bank::create(['code' => 'QA_BANK', 'name' => 'Synthetic Bank', 'is_active' => true]);
        $card = \App\Models\CreditCardAccount::create([
            'bank_id' => $bank->id, 'company_id' => $this->account->company_id, 'environment' => 'Testing',
            'name' => 'Synthetic card', 'last_four' => '0073', 'currency_code' => 'IDR', 'is_active' => true,
        ]);
        $this->mailbox->update(['credit_card_account_id' => $card->id, 'version' => $this->mailbox->version + 1]);
        $this->mock(\App\Services\Intake\MalwareScanner::class)->shouldReceive('scan')->andReturn('clean');
        $csv = <<<'CSV'
issuer,QA_BANK
card_last_four,0073
currency,IDR
period_start,2026-11-01
period_end,2026-11-30
previous_balance,0
statement_balance,10
transaction_date,posting_date,description,reference,type,amount,currency
2026-11-08,,Purchase,QA1,purchase,10,IDR
CSV;
        $this->fake(function ($request) use (&$csv) {
            $path = parse_url($request->url(), PHP_URL_PATH);
            if (str_ends_with($path, '/messages')) {
                return Http::response(['messages' => [['id' => 'msg-1']]]);
            }
            if (str_contains($path, '/attachments/')) {
                return Http::response(['data' => strtr(base64_encode($csv), '+/', '-_')]);
            }

            return Http::response($this->message());
        });

        $run = $this->request();
        $this->assertSame('credit_card_statement', $run->document_type);
        app(GmailFetch::class)->execute($run->id);
        $this->assertSame('completed', $run->refresh()->status);
        $this->assertSame(1, $run->imported_count);
        $statement = \App\Models\CreditCardStatement::where('credit_card_account_id', $card->id)->sole();
        $this->assertSame('gmail', $statement->origin);
        $this->assertNotNull($statement->origin_key);
        $this->assertSame(0, StatementImport::where('bank_account_id', $this->account->id)->count());

        $card->replicate()->fill(['name' => 'Another card with the same last four'])->save();
        $csv = str_replace('QA1', 'QA2', $csv);
        $this->fake(function ($request) use ($csv) {
            $path = parse_url($request->url(), PHP_URL_PATH);
            if (str_ends_with($path, '/messages')) {
                return Http::response(['messages' => [['id' => 'msg-2']]]);
            }

            return str_contains($path, '/attachments/')
                ? Http::response(['data' => strtr(base64_encode($csv), '+/', '-_')])
                : Http::response($this->message('msg-2'));
        });
        $ambiguous = $this->request();
        app(GmailFetch::class)->execute($ambiguous->id);
        $this->assertSame(0, $ambiguous->refresh()->imported_count);
        $this->assertSame(1, $ambiguous->skipped_count);
        $this->assertDatabaseHas('audit_events', ['action' => 'card.attachment_needs_review', 'entity_id' => $ambiguous->id]);
        $this->assertSame(1, \App\Models\CreditCardStatement::where('company_id', $this->account->company_id)->count());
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

    public function test_initial_sync_catches_up_through_history_and_records_each_mime_attachment(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-11-10 13:00:00', 'Asia/Jakarta'));
        $this->connect();
        app(GmailOAuth::class)->updateFilters($this->admin, $this->mailbox->id, [
            'version' => $this->mailbox->version, 'allowed_senders' => ['statement@bank.example.invalid'],
            'label_id' => 'Label_42', 'subject_filter' => 'Rekening',
        ]);
        $initial = '18446744073709551610';
        $last = '18446744073709551614';
        $this->fake(function ($r) use ($initial, $last) {
            $path = parse_url($r->url(), PHP_URL_PATH);
            parse_str(parse_url($r->url(), PHP_URL_QUERY) ?? '', $query);
            if (str_ends_with($path, '/messages')) {
                $this->assertSame('Label_42', $query['labelIds']);
                $this->assertStringContainsString('has:attachment', $query['q']);

                return Http::response(['messages' => [['id' => 'msg-1']]]);
            }
            if (str_ends_with($path, '/history')) {
                $this->assertSame($initial, $query['startHistoryId']);

                return Http::response(isset($query['pageToken'])
                    ? ['historyId' => $last, 'history' => [['messagesAdded' => [['message' => ['id' => 'msg-2']], ['message' => ['id' => 'msg-3']]]]]]
                    : ['historyId' => $last, 'nextPageToken' => 'catchup', 'history' => [['messagesAdded' => [['message' => ['id' => 'msg-1']]]]]]);
            }
            $id = basename($path);
            $message = $this->message($id);
            $message['threadId'] = 'thread-1';
            $message['labelIds'] = [$id === 'msg-3' ? 'OTHER' : 'Label_42'];
            $message['payload']['headers'][] = ['name' => 'Subject', 'value' => '<b>Rekening Synthetic</b>'];
            $message['payload']['parts'] = [['parts' => [
                ['partId' => '1.2', 'filename' => 'bank.csv', 'body' => $this->attachment()],
                ['partId' => '1.3', 'filename' => 'legacy.xls', 'body' => ['attachmentId' => 'do-not-download']],
                ['partId' => '1.4', 'filename' => 'invalid.pdf', 'body' => ['data' => '%%%']],
            ]]];
            return Http::response($message);
        }, historyId: $initial);
        $this->actingAs($this->operator)->post(route('gmail.sync', $this->mailbox->id), ['request_key' => (string) Str::uuid()])
            ->assertRedirect()->assertSessionHasNoErrors();
        Http::assertNothingSent();
        $run = MailFetchRun::where('mailbox_connection_id', $this->mailbox->id)->sole();
        Queue::assertPushedOn('email', \App\Jobs\FetchGmail::class);
        app(GmailFetch::class)->execute($run->id);
        $this->assertSame('completed', $run->fresh()->status);
        $this->assertSame(3, $run->fresh()->processed_count);
        $this->assertSame($last, $this->mailbox->fresh()->history_id);
        $this->assertSame('2026-10-12', $this->mailbox->fresh()->history_floor);
        $this->assertSame(2, GmailInboxMessage::where('mailbox_connection_id', $this->mailbox->id)->count());
        $message = GmailInboxMessage::where('mailbox_connection_id', $this->mailbox->id)->where('message_id', 'msg-1')->sole();
        $this->assertSame('thread-1', $message->thread_id);
        $this->assertSame('needs_review', $message->status);
        $this->assertSame(['imported', 'ignored', 'needs_review'], $message->attachments()->orderBy('id')->pluck('status')->all());
        $this->assertStringNotContainsString('Synthetic', $message->getRawOriginal('subject'));
        $import = StatementImport::where('bank_account_id', $this->account->id)->sole();
        $this->assertSame('quarantined', $import->status);
        $this->assertSame(2, DB::table('statement_origins')->where('statement_import_id', $import->id)->count());
        Queue::assertPushed(\App\Jobs\ScanStatement::class, 1);
        Http::assertNotSent(fn ($request) => str_contains($request->url(), '/attachments/'));
        $this->get('/workspace/statements?mode=operational&tab=Email%20Inbox')->assertOk()
            ->assertSee('<b>Rekening Synthetic</b>')->assertDontSee('<b>Rekening Synthetic</b>', false)
            ->assertSee('operations@example.invalid')
            ->assertSee('Sinkronisasi Sekarang')->assertSee('Perlu ditinjau');
        $stranger = User::factory()->create();
        $this->give($stranger, 'finance_staff');
        $this->actingAs($stranger)->get(route('gmail.status', $run->id))->assertForbidden();
        $this->post(route('gmail.sync', $this->mailbox->id), ['request_key' => (string) Str::uuid()])->assertForbidden();
    }

    public function test_history_partial_failure_retries_without_checkpoint_or_duplicate_import(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-11-10 13:00:00', 'Asia/Jakarta'));
        $this->connect();
        $this->mailbox->update(['history_id' => '100', 'history_floor' => '2026-11-01']);
        $throttle = true;
        $this->fake(function ($r) use (&$throttle) {
            $path = parse_url($r->url(), PHP_URL_PATH);
            if (str_ends_with($path, '/history')) {
                $this->assertStringContainsString('startHistoryId=100', $r->url());

                return Http::response(['historyId' => '200', 'history' => [
                    ['messagesAdded' => [['message' => ['id' => 'msg-1']], ['message' => ['id' => 'msg-2']]]],
                    ['messagesDeleted' => [['message' => ['id' => 'deleted-id']]]],
                ]]);
            }
            if (str_contains($path, '/attachments/')) {
                return $throttle && str_ends_with($path, '/att-limited') ? Http::response([], 429) : Http::response($this->attachment());
            }

            $message = $this->message(basename($path));
            if ($message['id'] === 'msg-1') {
                $message['payload']['parts'][] = ['partId' => '2', 'filename' => 'copy.csv', 'body' => ['attachmentId' => 'att-limited']];
            }

            return Http::response($message);
        });
        $fetch = app(GmailFetch::class);
        $run = $fetch->requestSync($this->operator, $this->mailbox->id, ['request_key' => (string) Str::uuid()]);
        try {
            $fetch->execute($run->id, true);
            $this->fail('Rate limiting must release the same job for retry.');
        } catch (DomainException $error) {
            $this->assertSame('GMAIL_RATE_LIMITED', $error->getMessage());
        }
        $this->assertSame('queued', $run->fresh()->status);
        $this->assertSame(1, $run->fresh()->imported_count);
        $this->assertSame('100', $this->mailbox->fresh()->history_id);
        $this->assertSame('pending', GmailInboxMessage::where('mailbox_connection_id', $this->mailbox->id)->where('message_id', 'msg-1')->sole()->status);
        $throttle = false;
        $fetch->execute($run->id);
        $this->assertSame('200', $this->mailbox->fresh()->history_id);
        $this->assertSame('completed', $run->fresh()->status);
        $this->assertSame(1, $run->fresh()->imported_count);
        $this->assertSame(2, GmailInboxAttachment::where('status', 'duplicate')->whereIn('gmail_inbox_message_id',
            GmailInboxMessage::where('mailbox_connection_id', $this->mailbox->id)->select('id'))->count());
        Queue::assertPushed(\App\Jobs\ScanStatement::class, 1);
        Http::assertNotSent(fn ($request) => str_contains($request->url(), 'deleted-id') || str_ends_with($request->url(), '/profile'));
    }

    public function test_expired_history_uses_bounded_resync_and_retains_manual_import_provenance(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-11-10 13:00:00', 'Asia/Jakarta'));
        $this->connect();
        config(['gmail.initial_sync_days' => 3]);
        $this->mailbox->update(['history_id' => '50', 'history_floor' => '2026-10-01']);
        $manual = app(StatementIntake::class)->upload($this->operator, $this->account->id, base_path('tests/Fixtures/bank-documents/statements/statement-synthetic.csv'), 'manual.csv');
        $this->fake(function ($r) {
            $path = parse_url($r->url(), PHP_URL_PATH);
            if (str_ends_with($path, '/history')) {
                return str_contains($r->url(), 'startHistoryId=50') ? Http::response([], 404) : Http::response(['historyId' => '300']);
            }
            if (str_ends_with($path, '/messages')) {
                $this->assertStringContainsString('after:'.(CarbonImmutable::parse('2026-11-08', 'Asia/Jakarta')->timestamp - 1), $r->data()['q']);

                return Http::response(['messages' => [['id' => 'msg-1']]]);
            }

            return Http::response(str_contains($path, '/attachments/') ? $this->attachment() : $this->message());
        }, historyId: '250');
        $run = app(GmailFetch::class)->requestSync($this->operator, $this->mailbox->id, ['request_key' => (string) Str::uuid()]);
        app(GmailFetch::class)->execute($run->id);
        $this->assertSame('completed', $run->fresh()->status);
        $this->assertSame('300', $this->mailbox->fresh()->history_id);
        $this->assertSame('2026-11-08', $this->mailbox->fresh()->history_floor);
        $this->assertSame('manual', $manual->fresh()->source);
        $this->assertSame(2, DB::table('statement_origins')->where('statement_import_id', $manual->id)->count());
        Queue::assertPushed(\App\Jobs\ScanStatement::class, 1);
    }

    public function test_multiple_accounts_and_scheduler_respect_the_per_mailbox_interval(): void
    {
        $this->connect();
        $second = app(GmailOAuth::class)->create($this->admin, ['bank_account_id' => $this->account->id,
            'mailbox_address' => 'second@example.invalid', 'allowed_senders' => ['statement@bank.example.invalid']]);
        $second->update(['tokens' => $this->mailbox->tokens, 'is_active' => true]);
        $fetch = app(GmailFetch::class);
        foreach ([$this->mailbox, $second] as $mailbox) {
            $fetch->schedule($this->operator, $mailbox->id, true);
        }
        config(['gmail.sync_enabled' => false]);
        $this->artisan('faros:gmail:enqueue')->assertSuccessful();
        Queue::assertNothingPushed();
        config(['gmail.sync_enabled' => true, 'gmail.sync_interval_minutes' => 5]);
        $this->artisan('faros:gmail:enqueue')->assertSuccessful();
        Queue::assertPushed(\App\Jobs\FetchGmail::class, 2);
        $this->assertSame(2, MailFetchRun::whereIn('mailbox_connection_id', [$this->mailbox->id, $second->id])->where('checkpoint_sync', true)->count());
        MailFetchRun::whereIn('mailbox_connection_id', [$this->mailbox->id, $second->id])->update(['status' => 'completed']);
        $this->artisan('faros:gmail:enqueue')->assertSuccessful();
        Queue::assertPushed(\App\Jobs\FetchGmail::class, 2);
        $this->travel(6)->minutes();
        app(GmailOAuth::class)->deactivate($this->admin, $second->id);
        $this->artisan('faros:gmail:enqueue')->assertSuccessful();
        Queue::assertPushed(\App\Jobs\FetchGmail::class, 3);
    }

    public function test_declined_consent_is_single_use_and_reconnect_preserves_the_refresh_token(): void
    {
        $oauth = app(GmailOAuth::class);
        $this->connect();
        $q = $this->start();
        $this->assertArrayNotHasKey('prompt', $q);
        $this->fake(token: ['refresh_token' => null, 'access_token' => 'synthetic-reconnected']);
        $oauth->callback($this->admin, $q['state'], 'synthetic-code', 'synthetic-session');
        $this->assertSame('synthetic-refresh-token', $this->mailbox->fresh()->tokens['refresh_token']);
        $this->assertSame('synthetic-reconnected', $this->mailbox->fresh()->tokens['access_token']);

        $redirect = $this->actingAs($this->admin)->post(route('gmail.authorize', $this->mailbox->id))->assertRedirect();
        parse_str(parse_url($redirect->headers->get('Location'), PHP_URL_QUERY), $q);
        $cookie = config('session.cookie');
        $this->withUnencryptedCookie($cookie, $redirect->getCookie($cookie, false)->getValue());
        $this->fake();
        $this->get(route('gmail.callback', ['state' => $q['state'], 'error' => 'access_denied']))->assertRedirect()
            ->assertHeader('Referrer-Policy', 'no-referrer')->assertSessionHas('control_error');
        $this->assertNotNull(OAuthChallenge::where('state_hash', hash('sha256', $q['state']))->sole()->used_at);
        $this->get(route('gmail.callback', ['state' => $q['state'], 'code' => 'synthetic-code']))->assertRedirect()->assertSessionHas('control_error');
        $this->assertStringNotContainsString('synthetic-code', $this->app['session']->previousUrl());
        Http::assertNothingSent();
    }

    public function test_invalid_grant_requires_reconnect_without_advancing_checkpoint(): void
    {
        $this->connect();
        $this->mailbox->update(['tokens' => ['expires_at' => now()->timestamp - 100] + $this->mailbox->tokens,
            'history_id' => '100', 'history_floor' => '2026-11-01']);
        $fetch = app(GmailFetch::class);
        $fetch->schedule($this->operator, $this->mailbox->id, true);
        $run = $fetch->requestSync($this->operator, $this->mailbox->id, ['request_key' => (string) Str::uuid()]);
        Http::swap(new Factory);
        Http::preventStrayRequests();
        Http::fake(['https://oauth2.googleapis.com/token' => Http::response(['error' => 'invalid_grant', 'error_description' => 'synthetic-private-message'], 400)]);
        $fetch->execute($run->id);
        $this->assertSame('GMAIL_REAUTHORIZE_REQUIRED', $run->fresh()->error_code);
        $mailbox = $this->mailbox->fresh();
        $this->assertSame('GMAIL_REAUTHORIZE_REQUIRED', $mailbox->last_error);
        $this->assertFalse($mailbox->is_active);
        $this->assertFalse($mailbox->schedule_enabled);
        $this->assertNull($mailbox->tokens);
        $this->assertSame('100', $mailbox->history_id);
        $this->actingAs($this->operator)->get(route('gmail.status', $run->id))->assertOk()->assertDontSee('synthetic-private-message');
        Http::assertSentCount(1);
    }

    public function test_google_revocation_requires_the_consent_owner_and_a_single_registration(): void
    {
        $this->connect();
        $oauth = app(GmailOAuth::class);
        $other = User::factory()->create();
        $this->give($other, 'system_admin');
        $this->fake();
        $this->actingAs($other)->post(route('gmail.disconnect', $this->mailbox->id), ['revoke' => true])
            ->assertRedirect()->assertSessionHas('control_error');
        Http::assertNothingSent();
        $this->assertTrue($this->mailbox->fresh()->is_active);
        Http::swap(new Factory);
        Http::preventStrayRequests();
        Http::fake(['https://oauth2.googleapis.com/revoke' => Http::response()]);
        $this->actingAs($this->admin)->post(route('gmail.disconnect', $this->mailbox->id), ['revoke' => true])
            ->assertRedirect()->assertSessionHas('status');
        Http::assertSent(fn ($request) => $request->method() === 'POST' && $request->data()['token'] === 'synthetic-refresh-token');
        $this->assertNull($this->mailbox->fresh()->tokens);
        $this->assertDatabaseHas('audit_events', ['action' => 'oauth.revocation_attempted', 'entity_id' => $this->mailbox->id]);
        $this->connect();
        $account = app(StatementIntake::class)->account($this->admin, ['company_id' => $this->account->company_id,
            'environment' => 'Testing', 'bank_code' => 'QA_BANK', 'account_number' => '7654320012', 'currency_code' => 'IDR']);
        $oauth->create($this->admin, ['bank_account_id' => $account->id,
            'mailbox_address' => $this->mailbox->mailbox_address, 'allowed_senders' => ['statement@bank.example.invalid']]);
        $this->fake();
        $this->post(route('gmail.disconnect', $this->mailbox->id), ['revoke' => true])->assertRedirect()->assertSessionHas('control_error');
        Http::assertNothingSent();
        $this->assertTrue($this->mailbox->fresh()->is_active);
    }
}
