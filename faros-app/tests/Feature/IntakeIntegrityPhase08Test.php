<?php

namespace Tests\Feature;

use App\Models\AuditEvent;
use App\Services\AuditTrailService;
use App\Services\Intake\StatementIntake;
use App\Services\Parsing\StatementParsing;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Support\ReconciliationFixture;
use Tests\TestCase;

class IntakeIntegrityPhase08Test extends TestCase
{
    use DatabaseTransactions,ReconciliationFixture;

    protected function setUp(): void
    {
        parent::setUp();
        $this->financeFixture();
    }

    public function test_raw_clean_flags_without_authenticated_scanner_evidence_cannot_download_or_parse(): void
    {
        $path = tempnam(sys_get_temp_dir(), 'faros-forged-scan-');
        file_put_contents($path, str_replace('REF01', 'REF_NEW', file_get_contents(base_path('tests/Fixtures/bank-documents/parsing/statement-valid.csv'))));
        try {
            $i = app(StatementIntake::class)->upload($this->maker, $this->account->id, $path, 'synthetic.csv');
        } finally {
            unlink($path);
        }
        DB::table('statement_imports')->where('id', $i->id)->update(['status' => 'ready', 'scan_status' => 'clean', 'scan_checksum' => $i->checksum, 'scanned_at' => now('UTC'), 'version' => 2]);
        $this->actingAs($this->maker)->get('/intake/imports/'.$i->id.'/download')->assertStatus(409);
        $this->expectExceptionMessage('INTAKE_SCAN_EVIDENCE_MISSING');
        app(StatementParsing::class)->request($this->maker, $i->id, ['request_key' => (string) Str::uuid()]);
    }

    public function test_scanner_event_authentication_accepts_actual_service_event_and_rejects_forged_hmac(): void
    {
        $scan = AuditEvent::where('action', 'import.scanned')->where('entity_id', $this->statement->statement_import_id)->sole();
        $this->assertTrue(app(AuditTrailService::class)->authenticate($scan->id));
        $fake = (array) DB::table('audit_events')->where('id', $scan->id)->first();
        $fake['id'] = (string) Str::uuid();
        $fake['sequence'] = DB::table('audit_events')->max('sequence') + 1;
        $fake['event_hash'] = str_repeat('a', 64);
        DB::table('audit_events')->insert($fake);
        $this->assertFalse(app(AuditTrailService::class)->authenticate($fake['id']));
    }
}
