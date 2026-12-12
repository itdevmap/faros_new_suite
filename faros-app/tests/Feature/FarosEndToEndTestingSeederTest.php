<?php

namespace Tests\Feature;

use App\Models\BankAccount;
use App\Models\BankStatement;
use App\Models\Company;
use App\Models\FarosUatBatch;
use App\Models\SapSnapshot;
use App\Models\StatementImport;
use App\Models\User;
use App\Services\GlobalSourceContext;
use App\Services\Intake\MalwareScanner;
use App\Services\Intake\StatementIntake;
use App\Services\Sap\SapPolicy;
use App\Services\Uat\UatBatchCleanup;
use App\Services\Uat\UatBatchSeeder;
use App\Services\Uat\UatRuntime;
use DomainException;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use RuntimeException;
use Tests\TestCase;

final class FarosEndToEndTestingSeederTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        if (DB::connection()->getDatabaseName() !== UatRuntime::DATABASE) {
            $this->markTestSkipped('Run this scenario on the existing isolated E2E schema.');
        }
        config(['faros.e2e_uat' => true]);
        app(UatRuntime::class)->boot();
        if (getenv('FAROS_E2E_REAL_SCANNER') !== '1') {
            $this->mock(MalwareScanner::class)->shouldReceive('scan')->andReturn('clean');
        }
    }

    public function test_seeded_raw_documents_go_through_actual_http_workflows_and_cleanup(): void
    {
        $other = Company::create(['company_code' => 'E2E_SENTINEL', 'company_name' => 'Independent testing fixture', 'is_active' => true]);
        $batches = app(UatBatchSeeder::class);
        $batch = $batches->create();
        try {
            $import = StatementImport::where('company_id', $batch->company_id)->sole();
            $snapshot = SapSnapshot::where('company_id', $batch->company_id)->sole();
            $account = BankAccount::findOrFail($import->bank_account_id);
            $cutoff = $batch->cutoff->toDateString();
            $this->assertSame('UAT_BANK', $account->gl_account);
            $this->assertSame('clean', $import->scan_status);
            $this->assertDatabaseMissing('bank_statements', ['company_id' => $batch->company_id]);
            $this->assertDatabaseMissing('bank_matching_runs', ['company_id' => $batch->company_id]);
            $this->assertDatabaseMissing('reconciliation_cases', ['company_id' => $batch->company_id]);
            try {
                DB::table('sap_snapshot_rows')->where('sap_snapshot_id', $snapshot->id)->delete();
                $this->fail('Immutable snapshot rows must remain protected outside an owned cleanup.');
            } catch (QueryException $error) {
                $this->assertSame(1644, (int) $error->errorInfo[1]);
            }

            $outsider = User::factory()->create();
            $this->actingAs($outsider)->get('/workspace/statements?tab=Spreadsheet+Mapping')->assertForbidden();
            $maker = $this->selectActor($batch, 'maker');
            $this->get('/workspace/statements?tab=Email+Inbox')->assertOk()->assertSee($batch->code.'-statement.csv');
            $this->get('/workspace/statements?tab=Spreadsheet+Mapping')->assertOk()->assertViewHas('selectedImport',
                fn ($document) => $document?->id === $import->id);
            $this->get(route('intake.download', $import->id))->assertOk();
            $duplicate = app(StatementIntake::class)->upload($maker, $account->id, app(StatementIntake::class)->privatePath($import), 'copy.csv');
            $this->assertSame($import->id, $duplicate->id);
            $this->post("/parsing/imports/{$import->id}/request", $this->input())->assertRedirect();
            $statement = BankStatement::where('company_id', $batch->company_id)->sole();
            $this->assertSame([], array_keys(array_filter($statement->source_checks, fn ($passed) => ! $passed)));
            $this->post("/statements/{$statement->id}/submit", $this->input(['version' => $statement->version]))->assertRedirect();
            $this->assertSame('submitted', $statement->fresh()->status);
            $this->selectActor($batch, 'reviewer');
            $this->post("/statements/{$statement->id}/review", $this->input(['version' => $statement->fresh()->version]))->assertRedirect();
            $this->assertSame('reviewed', $statement->fresh()->status);
            $this->selectActor($batch, 'approver');
            $this->post("/statements/{$statement->id}/approve", $this->input(['version' => $statement->fresh()->version]))->assertRedirect();
            $this->assertSame('approved', $statement->fresh()->status);
            $this->assertSame(22, DB::table('bank_transactions')->where('company_id', $batch->company_id)->count());

            $this->selectActor($batch, 'maker');
            $this->postJson('/bank/matching-runs', $this->input(['bank_account_id' => $account->id,
                'sap_snapshot_id' => $snapshot->id, 'cutoff' => $cutoff]))->assertRedirect();
            $bankRun = DB::table('bank_matching_runs')->where('company_id', $batch->company_id)->sole();
            $this->assertSame('completed', $bankRun->status);
            $this->assertDatabaseHas('bank_match_results', ['bank_matching_run_id' => $bankRun->id, 'reason_code' => 'UNIQUE_EXACT_PROVISIONAL']);
            foreach (['ar', 'ap'] as $side) {
                $this->post("/documents/{$side}/analysis", $this->input(['sap_snapshot_id' => $snapshot->id,
                    'cutoff' => $cutoff, 'currency' => 'IDR']))->assertRedirect();
                $this->assertDatabaseHas($side.'_analysis_runs', ['company_id' => $batch->company_id, 'status' => 'completed']);
            }
        } finally {
            $this->flushSession();
            $cleanup = app(UatBatchCleanup::class);
            $plan = $cleanup->plan($batch);
            $this->assertSame(1, $plan['delete']['statement_imports']);
            $this->assertGreaterThan(0, $plan['files']);
            $cleanup->cleanup($batch);
            $this->assertSame('cleaned', $batch->fresh()->state);
            $this->assertSame([], $cleanup->cleanup($batch)['delete']);
        }

        $this->assertFileDoesNotExist($batches->loginPath($batch));
        $this->assertDatabaseHas('companies', ['id' => $other->id, 'is_active' => true]);
        $this->assertDatabaseHas('companies', ['id' => $batch->company_id, 'is_active' => false]);
        $this->assertDatabaseHas('audit_events', ['entity_id' => $batch->id, 'action' => 'uat.batch_data_removed']);
    }

    public function test_provider_write_and_stray_requests_are_refused_before_transport(): void
    {
        foreach (['IncomingPayments', 'VendorPayments'] as $resource) {
            try {
                app(SapPolicy::class)->request('POST', $resource);
                $this->fail('A business write was accepted.');
            } catch (DomainException $exception) {
                $this->assertSame('SAP_BUSINESS_WRITE_OR_PATH_FORBIDDEN', $exception->getMessage());
            }
        }
        $this->expectException(RuntimeException::class);
        Http::get('https://faros-e2e.invalid:50000/b1s/v2/ChartOfAccounts');
    }

    private function selectActor(FarosUatBatch $batch, string $role): User
    {
        $actor = User::findOrFail($batch->actors[$role]);
        $this->actingAs($actor)->post('/context/source', ['source_choice' => 'sap:'.$batch->source_id])->assertRedirect();
        $this->assertEquals($batch->source_id, session(GlobalSourceContext::KEY)['source_id']);

        return $actor;
    }

    private function input(array $fields = []): array
    {
        return $fields + ['request_key' => (string) Str::uuid(), '_source_revision' => session(GlobalSourceContext::KEY)['revision']];
    }
}
