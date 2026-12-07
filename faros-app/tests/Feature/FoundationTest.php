<?php

namespace Tests\Feature;

use App\Models\AuthEvent;
use App\Models\Company;
use App\Models\User;
use App\Services\AuthEventRecorder;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use LogicException;
use Tests\TestCase;

class FoundationTest extends TestCase
{
    use DatabaseTransactions;

    public function test_runs_on_mysql8_with_a_user_denied_access_to_development_database(): void
    {
        $this->assertSame('faros_phase01_testing', DB::connection()->getDatabaseName());
        $this->assertStringStartsWith('8.', DB::selectOne('SELECT VERSION() AS version')->version);
        try {
            DB::select('SELECT COUNT(*) FROM faros_phase01_local.users');
            $this->fail('Testing credential must not read the development schema.');
        } catch (QueryException $error) {
            $this->assertSame(1142, $error->errorInfo[1]);
        }
    }

    public function test_has_foundation_security_tables_and_no_unimplemented_financial_storage(): void
    {
        foreach (['users', 'sessions', 'companies', 'auth_events', 'cache', 'jobs', 'roles', 'permissions', 'role_permissions', 'user_roles', 'user_company_access', 'audit_streams', 'audit_events', 'sap_data_sources', 'sap_sync_runs', 'sap_snapshots', 'sap_snapshot_rows', 'bank_accounts', 'mailbox_connections', 'oauth_challenges', 'mail_fetch_runs', 'statement_imports', 'statement_origins', 'statement_parse_runs', 'bank_statements', 'statement_corrections', 'statement_approvals', 'approved_statement_snapshots', 'bank_transactions', 'statement_transaction_links', 'reconciliation_cases', 'reconciliation_snapshots', 'bank_allocations', 'bank_transfer_legs', 'ar_settlements', 'ap_settlements', 'holding_payment_links'] as $table) {
            $this->assertTrue(Schema::hasTable($table));
        }
        foreach (['sap_documents', 'cash_weekly_budgets', 'reconciliation_matches'] as $table) {
            $this->assertFalse(Schema::hasTable($table));
        }
    }

    public function test_company_code_uniqueness_is_enforced_by_mysql(): void
    {
        Company::create(['company_code' => 'TEST_ONLY', 'company_name' => 'Synthetic test company']);
        $this->expectException(QueryException::class);
        Company::create(['company_code' => 'TEST_ONLY', 'company_name' => 'Duplicate']);
    }

    public function test_auth_event_foreign_key_rejects_unknown_user(): void
    {
        $this->expectException(QueryException::class);
        AuthEvent::create(['user_id' => 999999999, 'request_id' => (string) Str::uuid(), 'action' => 'test', 'occurred_at' => now()]);
    }

    public function test_workspace_views_remain_authenticated_without_outbound_requests(): void
    {
        Http::preventStrayRequests();
        $this->actingAs(User::factory()->create());
        $this->get('/dashboard')->assertOk()->assertSee('SIMULASI LOKAL')->assertSee('Belum tersedia');
        foreach (config('faros.modules') as $key => $definition) {
            if (in_array($key, ['administration', 'sap'], true)) {
                $this->get('/workspace/'.$key)->assertForbidden()->assertSee('data-state-code="403"', false)->assertDontSee('data-canonical-page="'.$key.'"', false);

                continue;
            }
            $this->get('/workspace/'.$key)->assertOk()->assertSee($definition['label'])->assertSee('data-canonical-page="'.$key.'"', false)->assertSee('SIMULASI LOKAL')->assertDontSee('SAP Connected');
        }
        Http::assertNothingSent();
    }

    public function test_all_weekly_budget_tabs_exist_and_unknown_tabs_are_rejected(): void
    {
        $this->actingAs(User::factory()->create());
        $response = $this->get('/workspace/working-capital');
        foreach (config('faros.modules.working-capital.tabs') as $tab) {
            $response->assertSee($tab);
            $this->get('/workspace/working-capital?'.http_build_query(['tab' => $tab]))->assertOk()->assertSee('data-canonical-page="working-capital"', false)->assertSee($tab);
        }
        $this->get('/workspace/working-capital?tab=unknown')->assertNotFound();
        $this->get('/workspace/working-capital?tab[]=invalid')->assertNotFound();
        $this->get('/workspace/unknown')->assertNotFound();
        $this->app['env'] = 'production';
        foreach (config('faros.modules.working-capital.tabs') as $tab) {
            $this->get('/workspace/working-capital?'.http_build_query(['tab' => $tab]))->assertForbidden()->assertDontSee('wc-preview-data');
        }
    }

    public function test_no_financial_or_sap_mutation_route_exists(): void
    {
        $this->actingAs(User::factory()->create());
        $this->post('/workspace/working-capital')->assertMethodNotAllowed();
        foreach (['/sap/sync', '/bank/reconcile', '/working-capital/budgets/1/approve'] as $path) {
            $this->post($path)->assertNotFound();
        }
    }

    public function test_security_headers_and_request_id_are_present(): void
    {
        $response = $this->get('/login');
        $response->assertHeader('X-Content-Type-Options', 'nosniff')->assertHeader('X-Frame-Options', 'DENY');
        $this->assertTrue(Str::isUuid($response->headers->get('X-Request-ID')));
        $this->assertStringContainsString('no-store', $response->headers->get('Cache-Control'));
    }

    public function test_auth_events_cannot_be_edited_through_the_model(): void
    {
        app(AuthEventRecorder::class)->record('test.event');
        $event = AuthEvent::where('action', 'test.event')->sole();
        $this->expectException(LogicException::class);
        $event->update(['action' => 'rewritten']);
    }

    public function test_auth_events_cannot_be_deleted_through_the_model(): void
    {
        app(AuthEventRecorder::class)->record('test.event');
        $this->expectException(LogicException::class);
        AuthEvent::where('action', 'test.event')->sole()->delete();
    }
}
