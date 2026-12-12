<?php

namespace Tests\Feature;

use App\Jobs\ParseStatement;
use App\Jobs\ScanStatement;
use App\Models\BankAccount;
use App\Models\Role;
use App\Models\StatementImport;
use App\Models\StatementParseRun;
use App\Models\User;
use App\Services\AuditTrailService;
use App\Services\Intake\IntakeRuntime;
use App\Services\Intake\MalwareScanner;
use App\Services\Intake\ScannerHealth;
use App\Services\Intake\StatementIntake;
use App\Services\Parsing\StatementParsing;
use App\Services\SecurityAdministration;
use App\Services\SecurityCatalog;
use DomainException;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Queue\Connectors\DatabaseConnector;
use Illuminate\Queue\QueueManager;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

class IntakeScanRuntimeTest extends TestCase
{
    use DatabaseTransactions;

    private User $admin;

    private User $operator;

    private BankAccount $account;

    protected function setUp(): void
    {
        parent::setUp();
        Queue::fake();
        Http::preventStrayRequests();
        Storage::fake('statements');
        app(SecurityCatalog::class)->install();
        $this->admin = User::factory()->create();
        $this->give($this->admin, 'system_admin');
        $this->operator = User::factory()->create();
        $this->give($this->operator, 'finance_staff');
        $company = app(SecurityAdministration::class)->company($this->admin, ['company_code' => 'SCAN_RT_QA', 'company_name' => 'Synthetic intake QA']);
        app(SecurityAdministration::class)->grantCompany($this->admin, $this->operator->id, $company->id, true, false);
        $this->account = app(StatementIntake::class)->account($this->admin, ['company_id' => $company->id, 'environment' => 'Testing', 'bank_code' => 'QA_BANK', 'account_number' => '987654321012', 'currency_code' => 'IDR']);
    }

    private function give(User $u, string $role): void
    {
        DB::table('user_roles')->insert(['user_id' => $u->id, 'role_id' => Role::where('code', $role)->value('id')]);
    }

    private function upload(): StatementImport
    {
        return app(StatementIntake::class)->upload($this->operator, $this->account->id, base_path('tests/Fixtures/bank-documents/statements/statement-synthetic.csv'), 'synthetic.csv');
    }

    public function test_stopped_worker_keeps_pending_and_parser_refuses_quarantine(): void
    {
        $i = $this->upload();
        $this->mock(ScannerHealth::class)->shouldReceive('check')->andReturn(['ready' => true, 'reason_code' => null]);
        $p = app(IntakeRuntime::class)->presentation($i);
        $this->assertSame('PENDING_SCAN', $p['security_state']);
        $this->assertSame('quarantined', $i->fresh()->status);
        $this->assertNull($i->scan_started_at);
        $this->expectExceptionMessage('PARSER_SOURCE_NOT_CLEAN');
        app(StatementParsing::class)->request($this->operator, $i->id, ['request_key' => (string) Str::uuid()]);
    }

    public function test_unavailable_retry_requires_repair_and_exposes_safe_state(): void
    {
        config(['intake.scanner_binary' => null]);
        $i = $this->upload();
        (new ScanStatement($i->id))->handle();
        $p = app(IntakeRuntime::class)->presentation($i->fresh());
        $this->assertSame('SCANNER_UNAVAILABLE', $p['security_state']);
        $this->assertFalse($p['retry_ready']);
        $this->assertNotNull($i->fresh()->scan_started_at);
        $this->assertNotNull($i->fresh()->scan_finished_at);
        $this->assertSame(0, StatementParseRun::where('statement_import_id', $i->id)->count());
        $this->expectExceptionMessage('INTAKE_SCANNER_NOT_CONFIGURED');
        app(StatementIntake::class)->retry($this->operator, $i->id);
    }

    public function test_timeout_retains_original_and_repaired_retry_dispatches_parser_once(): void
    {
        $i = $this->upload();
        $scanner = $this->mock(MalwareScanner::class);
        $scanner->shouldReceive('scan')->once()->andThrow(new DomainException('INTAKE_SCAN_TIMEOUT'));
        (new ScanStatement($i->id))->handle();
        $this->assertSame('INTAKE_SCAN_TIMEOUT', $i->fresh()->error_code);
        $this->assertSame('quarantined', $i->fresh()->status);
        Storage::disk('statements')->assertExists($i->private_path);
        $this->mock(ScannerHealth::class)->shouldReceive('assertReady')->once()->andReturnNull();
        app(StatementIntake::class)->retry($this->operator, $i->id);
        $scanner->shouldReceive('scan')->once()->andReturn('clean');
        (new ScanStatement($i->id))->handle();
        (new ScanStatement($i->id))->handle();
        $this->assertSame('clean', $i->fresh()->scan_status);
        $this->assertSame(1, StatementParseRun::where('statement_import_id', $i->id)->count());
        Queue::assertPushed(ParseStatement::class, 1);
        app(StatementIntake::class)->assertCleanEvidence($i->fresh());
        $this->assertTrue(app(AuditTrailService::class)->verify());
    }

    public function test_duplicate_inflight_and_late_attempt_cannot_overwrite_clean_evidence(): void
    {
        $i = $this->upload();
        $attempt = (string) Str::uuid();
        $i->update(['scan_status' => 'scanning', 'scan_started_at' => now(), 'scan_attempt_id' => $attempt]);
        $this->mock(MalwareScanner::class)->shouldNotReceive('scan');
        app(StatementIntake::class)->scan($i->id);
        app(StatementIntake::class)->scanFailed($i->id, 'INTAKE_SCAN_TIMEOUT', 'other-attempt');
        $this->assertSame('scanning', $i->fresh()->scan_status);
        $this->assertNull($i->fresh()->scan_finished_at);
        $this->assertSame($attempt, $i->fresh()->scan_attempt_id);
    }

    public function test_infected_job_never_queues_parser_or_allows_download(): void
    {
        $i = $this->upload();
        $this->mock(MalwareScanner::class)->shouldReceive('scan')->once()->andReturn('infected');
        (new ScanStatement($i->id))->handle();
        Queue::assertNotPushed(ParseStatement::class);
        $this->assertSame('rejected', $i->fresh()->status);
        $this->actingAs($this->operator)->get('/intake/imports/'.$i->id.'/download')->assertStatus(409);
    }

    public function test_real_database_duplicate_dispatch_has_one_scan_job(): void
    {
        config(['queue.default' => 'database']);
        $manager = new QueueManager(app());
        $manager->addConnector('database', fn () => new DatabaseConnector(app('db')));
        Queue::swap($manager);
        $before = DB::table('jobs')->count();
        $i = $this->upload();
        // Laravel's test transaction manager executes afterCommit callbacks at the test boundary.
        ScanStatement::dispatch($i->id)->onQueue('intake')->beforeCommit();
        ScanStatement::dispatch($i->id)->onQueue('intake')->beforeCommit();
        $this->assertSame($before + 1, DB::table('jobs')->count());
    }

    public function test_real_clamav_clean_pdf_xlsx_csv(): void
    {
        if (getenv('FAROS_TEST_REAL_CLAMAV') !== '1') {
            $this->markTestSkipped('Explicit real scanner integration opt-in required.');
        }
        $this->assertTrue(app(ScannerHealth::class)->check()['ready']);
        foreach (['pdf', 'xlsx', 'csv'] as $format) {
            $i = app(StatementIntake::class)->upload($this->operator, $this->account->id, base_path('tests/Fixtures/bank-documents/parsing/statement-valid.'.$format), 'normal.'.$format);
            (new ScanStatement($i->id))->handle();
            $this->assertSame('clean', $i->fresh()->scan_status, 'Real scan '.$format.' error: '.$i->fresh()->error_code);
            app(StatementIntake::class)->assertCleanEvidence($i->fresh());
            $this->assertSame(1, StatementParseRun::where('statement_import_id', $i->id)->count());
        }
    }

    public function test_real_clamav_eicar_if_host_antivirus_permits_fixture(): void
    {
        if (getenv('FAROS_TEST_REAL_CLAMAV') !== '1') {
            $this->markTestSkipped('Real scanner opt-in required.');
        }
        $eicar = base_path('../.runtime/eicar.com.txt');
        if (! is_file($eicar)) {
            $this->markTestSkipped('Official EICAR removed by host antivirus; no exclusions or bypass permitted.');
        }
        $this->assertSame('infected', app(MalwareScanner::class)->scan($eicar));
        // EICAR bytes themselves do not satisfy CSV delimiters: embed official harmless signature in a CSV container.
        $csv = tempnam(sys_get_temp_dir(), 'faros-scan-test-');
        try {
            file_put_contents($csv, "description,reference\n".file_get_contents($eicar).",EICAR\n");
            $i = app(StatementIntake::class)->upload($this->operator, $this->account->id, $csv, 'eicar-test.csv');
            (new ScanStatement($i->id))->handle();
            $this->assertSame('infected', $i->fresh()->scan_status);
            $this->assertSame(0, StatementParseRun::where('statement_import_id', $i->id)->count());
        } finally {
            if (is_file($csv)) {
                unlink($csv);
            }
        }
    }

    public function test_real_clamav_process_timeout_is_fail_closed(): void
    {
        if (getenv('FAROS_TEST_REAL_CLAMAV') !== '1') {
            $this->markTestSkipped('Real scanner opt-in required.');
        }
        config(['intake.scan_timeout' => 1]);
        $this->expectExceptionMessage('INTAKE_SCAN_TIMEOUT');
        app(MalwareScanner::class)->scan(base_path('tests/Fixtures/bank-documents/parsing/statement-valid.csv'));
    }
}
