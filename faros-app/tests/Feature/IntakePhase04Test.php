<?php

namespace Tests\Feature;

use App\Models\BankAccount;
use App\Models\Role;
use App\Models\StatementImport;
use App\Models\User;
use App\Services\AuditTrailService;
use App\Services\Intake\FileValidator;
use App\Services\Intake\MalwareScanner;
use App\Services\Intake\ScannerHealth;
use App\Services\Intake\StatementIntake;
use App\Services\SecurityAdministration;
use App\Services\SecurityCatalog;
use App\Support\OperationMessage;
use DomainException;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;
use ZipArchive;

class IntakePhase04Test extends TestCase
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
        $company = app(SecurityAdministration::class)->company($this->admin, ['company_code' => 'INTAKE_QA', 'company_name' => 'Synthetic intake QA']);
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

    public function test_account_identity_encrypted_masked_and_namespace_duplicate_enforced(): void
    {
        $this->assertStringNotContainsString('987654321012', DB::table('bank_accounts')->where('id', $this->account->id)->value('account_number'));
        $this->assertSame('1012', $this->account->last_four);
        $this->assertArrayNotHasKey('account_number', $this->account->toArray());
        try {
            app(StatementIntake::class)->account($this->admin, ['company_id' => $this->account->company_id, 'environment' => 'Testing', 'bank_code' => 'QA_BANK', 'account_number' => '987654321012', 'currency_code' => 'IDR']);
            $this->fail();
        } catch (DomainException $e) {
            $this->assertSame('INTAKE_ACCOUNT_EXISTS', $e->getMessage());
        }
        $this->expectException(ValidationException::class);
        app(StatementIntake::class)->account($this->admin, ['company_id' => $this->account->company_id, 'environment' => 'Production', 'bank_code' => 'QA_BANK', 'account_number' => '987654321012', 'currency_code' => 'IDR']);
    }

    public function test_upload_private_checksum_provenance_and_duplicate_is_idempotent(): void
    {
        $i = $this->upload();
        $again = $this->upload();
        $this->assertSame($i->id, $again->id);
        $this->assertSame('quarantined', $i->status);
        Storage::disk('statements')->assertExists($i->private_path);
        $this->assertCount(1, Storage::disk('statements')->allFiles());
        $this->assertSame(1, DB::table('statement_origins')->where('statement_import_id', $i->id)->count());
        $this->assertStringNotContainsString('synthetic.csv', DB::table('statement_imports')->where('id', $i->id)->value('original_filename'));
        $this->assertSame(hash_file('sha256', base_path('tests/Fixtures/bank-documents/statements/statement-synthetic.csv')), $i->checksum);
        $this->assertTrue(app(AuditTrailService::class)->verify());
    }

    public function test_missing_original_remains_blocked_until_exact_file_is_restored(): void
    {
        $import = $this->upload();
        $attributes = $import->fresh()->getRawOriginal();
        $disk = Storage::disk('statements');
        $original = $disk->get($import->private_path);
        $auditCount = DB::table('audit_events')->count();
        $disk->delete($import->private_path);

        try {
            app(StatementIntake::class)->privatePath($import);
            $this->fail('Missing original must block source evidence.');
        } catch (DomainException $e) {
            $this->assertSame('INTAKE_SOURCE_MISSING', $e->getMessage());
            $this->assertStringContainsString('storage privat', OperationMessage::forCode($e->getMessage()));
        }

        $disk->put($import->private_path, 'different bytes');
        try {
            app(StatementIntake::class)->privatePath($import);
            $this->fail('A replacement with different contents must remain blocked.');
        } catch (DomainException $e) {
            $this->assertSame('INTAKE_CHECKSUM_CHANGED', $e->getMessage());
        }

        $disk->put($import->private_path, $original);
        $this->assertSame($disk->path($import->private_path), app(StatementIntake::class)->privatePath($import));
        $this->assertSame($attributes, $import->fresh()->getRawOriginal());
        $this->assertSame($auditCount, DB::table('audit_events')->count());
    }

    public function test_scanner_missing_remains_quarantined_then_retry_can_be_clean_once(): void
    {
        config(['intake.scanner_binary' => null]);
        $i = $this->upload();
        app(StatementIntake::class)->scan($i->id);
        $i->refresh();
        $this->assertSame('blocked', $i->scan_status);
        $this->assertSame('quarantined', $i->status);
        $this->assertSame('INTAKE_SCANNER_NOT_CONFIGURED', $i->error_code);
        $this->actingAs($this->operator)->get('/intake/imports/'.$i->id.'/download')->assertStatus(409);
        $this->mock(ScannerHealth::class)->shouldReceive('assertReady')->once()->andReturnNull();
        app(StatementIntake::class)->retry($this->operator, $i->id);
        $this->assertSame('pending', $i->fresh()->scan_status);
        $this->mock(MalwareScanner::class)->shouldReceive('scan')->once()->andReturn('clean');
        app(StatementIntake::class)->scan($i->id);
        app(StatementIntake::class)->scan($i->id);
        $this->assertSame('ready', $i->fresh()->status);
        $this->assertSame($i->checksum, $i->fresh()->scan_checksum);
        $this->get('/intake/imports/'.$i->id.'/download')->assertOk()->assertDownload();
        $this->assertDatabaseHas('audit_events', ['action' => 'import.downloaded', 'entity_id' => $i->id]);
    }

    public function test_infected_scan_and_failed_scan_never_make_document_eligible(): void
    {
        $i = $this->upload();
        $this->mock(MalwareScanner::class)->shouldReceive('scan')->once()->andReturn('infected');
        app(StatementIntake::class)->scan($i->id);
        $this->assertSame('rejected', $i->fresh()->status);
        $this->assertSame('INTAKE_MALWARE_DETECTED', $i->fresh()->error_code);
        try {
            app(StatementIntake::class)->retry($this->operator, $i->id);
            $this->fail();
        } catch (DomainException $e) {
            $this->assertSame('INTAKE_SCAN_NOT_RETRYABLE', $e->getMessage());
        }
        $this->actingAs($this->operator)->get('/intake/imports/'.$i->id.'/download')->assertStatus(409);
    }

    public function test_tampered_file_or_path_never_scanned_or_downloaded(): void
    {
        $i = $this->upload();
        Storage::disk('statements')->put($i->private_path, 'corrupted');
        app(StatementIntake::class)->scan($i->id);
        $this->assertSame('INTAKE_CHECKSUM_CHANGED', $i->fresh()->error_code);
        $i->private_path = '../../private-target.csv';
        try {
            app(StatementIntake::class)->privatePath($i);
            $this->fail();
        } catch (DomainException $e) {
            $this->assertSame('INTAKE_PATH_INVALID', $e->getMessage());
        }
        $i->private_path = 'statements/999/'.$i->id.'.csv';
        try {
            app(StatementIntake::class)->privatePath($i);
            $this->fail();
        } catch (DomainException) {
            $this->addToAssertionCount(1);
        }
    }

    public function test_file_validator_allows_real_supported_fixtures_and_rejects_active_content(): void
    {
        $validator = app(FileValidator::class);
        foreach (['csv', 'xlsx', 'pdf'] as $ext) {
            $this->assertSame($ext, $validator->inspect(base_path('tests/Fixtures/bank-documents/statements/statement-synthetic.'.$ext), 'file.'.$ext));
        }
        foreach ([['evil.exe', 'MZ,executable'], ['evil.csv', "\xff,\0bad"], ['evil.pdf', '%PDF-1.4 /JavaScript evil %%EOF'], ['evil.pdf', '%PDF-1.4 /Encrypt x %%EOF'], ['evil.xlsx', 'not-a-zip']] as [$name,$body]) {
            $f = UploadedFile::fake()->createWithContent($name, $body);
            try {
                $validator->inspect($f->getRealPath(), $name);
                $this->fail();
            } catch (DomainException) {
                $this->addToAssertionCount(1);
            }
        }
        $f = UploadedFile::fake()->createWithContent('large.csv', str_repeat('x', config('intake.max_bytes') + 1));
        try {
            $validator->inspect($f->getRealPath(), 'large.csv');
            $this->fail();
        } catch (DomainException) {
            $this->addToAssertionCount(1);
        }
    }

    public function test_xlsx_external_relationship_traversal_and_bomb_rejected(): void
    {
        foreach (['../escape.xml', 'xl/externalLinks/link.xml', 'xl/vbaProject.bin', 'bomb.xml'] as $bad) {
            $file = tempnam(sys_get_temp_dir(), 'faros-xlsx-');
            $zip = new ZipArchive;
            $zip->open($file, ZipArchive::OVERWRITE);
            $zip->addFromString('[Content_Types].xml', '<Types/>');
            $zip->addFromString('xl/workbook.xml', '<workbook/>');
            $zip->addFromString($bad, $bad === 'bomb.xml' ? str_repeat('A', 300000) : '<data/>');
            $zip->close();
            try {
                app(FileValidator::class)->inspect($file, 'test.xlsx');
                $this->fail();
            } catch (DomainException $e) {
                $this->assertSame('INTAKE_XLSX_UNSAFE', $e->getMessage());
            } finally {
                unlink($file);
            }
        }
    }

    public function test_wrong_company_admin_no_finance_and_revoked_actor_block_upload_and_read(): void
    {
        $i = $this->upload();
        $stranger = User::factory()->create();
        $this->give($stranger, 'finance_staff');
        $this->actingAs($stranger)->get('/intake/imports/'.$i->id.'/status')->assertForbidden();
        $this->post('/intake/imports', [])->assertForbidden();
        $this->actingAs($this->admin)->post('/intake/imports', [])->assertForbidden();
        app(SecurityAdministration::class)->grantCompany($this->admin, $this->operator->id, $this->account->company_id, false, false);
        app(StatementIntake::class)->scan($i->id);
        $this->assertSame('quarantined', $i->fresh()->status);
        $this->assertSame('blocked', $i->fresh()->scan_status);
        $this->assertDatabaseHas('audit_events', ['action' => 'access.denied', 'actor_id' => $this->operator->id]);
    }

    public function test_json_upload_status_and_admin_configuration_do_not_expose_private_fields(): void
    {
        $file = UploadedFile::fake()->createWithContent('statement.csv', file_get_contents(base_path('tests/Fixtures/bank-documents/statements/statement-synthetic.csv')));
        $response = $this->actingAs($this->operator)->postJson('/intake/imports', ['bank_account_id' => $this->account->id, 'file' => $file])->assertCreated()->assertJson(['status' => 'quarantined', 'scan_status' => 'pending', 'duplicate' => false]);
        $id = $response->json('id');
        $this->get('/intake/imports/'.$id.'/status')->assertOk()->assertJsonMissingPath('private_path')->assertJsonMissingPath('original_filename');
        $this->get('/workspace/statements?mode=operational&tab=Riwayat')->assertOk()->assertSee(substr($id, 0, 8))->assertDontSee('987654321012')->assertDontSee('synthetic_ui_preview_only');
        $this->actingAs($this->admin)->get('/workspace/statements?mode=operational&tab=Riwayat')->assertOk()->assertDontSee(substr($id, 0, 8));
    }

    public function test_operational_tabs_show_empty_data_without_preview_fallback(): void
    {
        $this->actingAs($this->operator);
        foreach (['Email Inbox', 'Upload Manual', 'PDF OCR Review', 'Spreadsheet Mapping', 'Review & Approval', 'Riwayat'] as $tab) {
            $this->get('/workspace/statements?'.http_build_query(['tab' => $tab, 'mode' => 'preview']))
                ->assertOk()->assertSee('DATA OPERASIONAL FAROS')->assertDontSee('SIMULASI LOKAL');
        }
        $this->get('/workspace/statements?environment=Production')->assertConflict();
    }

    public function test_raw_sql_cannot_rewrite_source_provenance_or_remove_history(): void
    {
        $i = $this->upload();
        foreach (['checksum' => str_repeat('1', 64), 'private_path' => 'bad.csv', 'environment' => 'Production', 'original_filename' => 'rewritten'] as $column => $value) {
            try {
                DB::table('statement_imports')->where('id', $i->id)->update([$column => $value]);
                $this->fail();
            } catch (QueryException $e) {
                $this->assertSame('45000', $e->errorInfo[0]);
            }
        }
        $origin = DB::table('statement_origins')->where('statement_import_id', $i->id)->first();
        foreach (['update', 'delete'] as $op) {
            try {
                $q = DB::table('statement_origins')->where('id', $origin->id);
                $op === 'delete' ? $q->delete() : $q->update(['source' => 'rewritten']);
                $this->fail();
            } catch (QueryException $e) {
                $this->assertSame('45000', $e->errorInfo[0]);
            }
        }
        try {
            DB::table('statement_imports')->where('id', $i->id)->delete();
            $this->fail();
        } catch (QueryException $e) {
            $this->assertSame('45000', $e->errorInfo[0]);
        }
        app(StatementIntake::class)->scanFailed($i->id);
        $this->assertSame('blocked', $i->fresh()->scan_status);
        $this->assertSame($i->checksum, $i->fresh()->checksum);
    }

    public function test_operational_list_ignores_retired_mode_and_refuses_another_partition(): void
    {
        $import = $this->upload();
        $this->actingAs($this->operator)->get('/workspace/statements?tab=Riwayat&mode=preview')->assertOk()
            ->assertSee(substr($import->id, 0, 8))->assertDontSee('SIMULASI LOKAL');
        $this->get('/workspace/statements?tab=Riwayat&environment=Production')->assertConflict();
    }

    public function test_audit_failure_rolls_back_import_and_removes_only_its_generated_private_file(): void
    {
        $real = app(AuditTrailService::class);
        $this->mock(AuditTrailService::class)->makePartial()->shouldReceive('append')->andThrow(new \RuntimeException('Audit unavailable'));
        $count = StatementImport::count();
        try {
            $this->upload();
            $this->fail();
        } catch (\RuntimeException) {
            $this->addToAssertionCount(1);
        }
        $this->assertSame($count, StatementImport::count());
        $this->assertCount(0, Storage::disk('statements')->allFiles());
        $this->app->instance(AuditTrailService::class, $real);
        $this->assertTrue($real->verify());
    }
}
