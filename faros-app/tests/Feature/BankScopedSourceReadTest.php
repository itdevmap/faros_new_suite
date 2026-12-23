<?php

namespace Tests\Feature;

use App\Models\SapSnapshotRow;
use App\Services\Reconciliation\{BankCandidateGraph, BankReconciliation, SnapshotEvidence};
use DomainException;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\Support\ReconciliationFixture;
use Tests\TestCase;

class BankScopedSourceReadTest extends TestCase
{
    use DatabaseTransactions, ReconciliationFixture;

    protected function setUp(): void
    {
        parent::setUp();
        // This suite exercises legacy full-digest tamper detection before sealed memberships.
        config(['sap.shared_document_versions' => false]);
        $this->financeFixture();
    }

    private function largeUnrelatedSource(): void
    {
        $objects = $this->objects;
        for ($i = 10; $i < 70; $i++) {
            $lines = [];
            for ($n = 0; $n < 1000; $n++) {
                $lines[] = ['Line_ID' => $n, 'AccountCode' => 'OTHER_GL', 'Debit' => '1', 'Credit' => '0'];
            }
            $objects['JournalEntries'][] = ['JdtNum' => $i, 'ReferenceDate' => '2026-11-01', 'JournalEntryLines' => $lines];
        }
        $this->sap = $this->snapshot($objects);
    }

    public function test_bank_projection_keeps_complete_related_journals_and_document_relationships(): void
    {
        $reader = app(SnapshotEvidence::class);
        $full = $reader->readFinancial($this->sap->id, ['JournalEntries', 'ChartOfAccounts'], '2026-11-02');
        $bank = $reader->readBank($this->sap->id, $this->account->id, '2026-11-02');
        $this->assertSame($full['objects'], $bank['objects']);
        $this->assertSame($this->account->id, $bank['bank_projection']['account_id']);
        $this->assertSame(app(BankCandidateGraph::class)->index($full, $this->account, '2026-11-02'), app(BankCandidateGraph::class)->index($bank, $this->account, '2026-11-02'));
    }

    public function test_unrelated_annual_journals_do_not_consume_retained_budget_or_bank_scan_limit(): void
    {
        $this->largeUnrelatedSource();
        config(['sap.snapshot_financial_max_bytes' => 32000]);
        try {
            app(SnapshotEvidence::class)->readFinancial($this->sap->id, ['JournalEntries', 'ChartOfAccounts'], '2026-11-02');
            $this->fail('The unfiltered projection must still enforce its original budget.');
        } catch (DomainException $e) {
            $this->assertSame('RECON_SNAPSHOT_MEMORY_BUDGET', $e->getMessage());
        }
        $e = app(SnapshotEvidence::class)->readBank($this->sap->id, $this->account->id, '2026-11-02');
        $this->assertCount(3, $e['objects']['JournalEntries']);
        $this->assertLessThan(32000, $e['bank_projection']['retained_bytes']);
        $this->assertCount(3, app(BankReconciliation::class)->lines($e, $this->account, '2026-11-02'));
    }

    public function test_tampered_unrelated_row_is_rejected_even_though_it_would_be_dropped(): void
    {
        $objects = $this->objects;
        $objects['JournalEntries'][] = ['JdtNum' => 90, 'ReferenceDate' => '2026-11-01', 'JournalEntryLines' => [['Line_ID' => 0, 'AccountCode' => 'OTHER_GL', 'Debit' => '1', 'Credit' => '0']]];
        $this->sap = $this->snapshot($objects);
        $row = SapSnapshotRow::where('sap_snapshot_id', $this->sap->id)->where('object_type', 'JournalEntries')->orderByDesc('id')->firstOrFail()->replicate();
        $payload = $row->payload;
        $row->source_key = 'TAMPERED_UNRELATED';
        $row->version_hash = str_repeat('0', 64);
        // Rebind encrypted payload to the clone's identity, then exercise the
        // intended invalid row hash rather than failing at the earlier pointer guard.
        $row->payload = $payload;
        $row->save();
        $this->expectExceptionMessage('RECON_SNAPSHOT_INTEGRITY');
        app(SnapshotEvidence::class)->readBank($this->sap->id, $this->account->id, '2026-11-02');
    }

    public function test_valid_extra_unrelated_row_still_invalidates_full_canonical_digest(): void
    {
        $row = SapSnapshotRow::where('sap_snapshot_id', $this->sap->id)->where('object_type', 'JournalEntries')->firstOrFail()->replicate();
        $p = $row->payload;
        $p['JdtNum'] = 90;
        foreach ($p['JournalEntryLines'] as &$line) { $line['AccountCode'] = 'OTHER_GL'; }
        unset($line);
        $row->source_key = 'EXTRA_UNRELATED';
        $row->payload = $p;
        $row->version_hash = app(SnapshotEvidence::class)->hash($p);
        $row->save();
        $this->expectExceptionMessage('RECON_SNAPSHOT_INTEGRITY');
        app(SnapshotEvidence::class)->readBank($this->sap->id, $this->account->id, '2026-11-02');
    }

    public function test_retained_projection_still_fails_closed_when_oversized(): void
    {
        config(['sap.snapshot_financial_max_bytes' => 1]);
        $this->expectExceptionMessage('RECON_SNAPSHOT_MEMORY_BUDGET');
        app(SnapshotEvidence::class)->readBank($this->sap->id, $this->account->id, '2026-11-02');
    }

    public function test_bank_projection_rejects_cross_source_mapping_before_reading(): void
    {
        $wrong = $this->account->replicate();
        $wrong->sap_data_source_id = null;
        $wrong->account_hash = hash('sha256', 'synthetic-other-account');
        $wrong->save();
        $this->expectExceptionMessage('BANK_ACCOUNT_MAPPING_REQUIRED');
        app(SnapshotEvidence::class)->readBank($this->sap->id, $wrong->id, '2026-11-02');
    }

    public function test_fixed_bank_currency_does_not_fill_global_registry_and_multicurrency_stays_unknown(): void
    {
        config(['sap.local_currencies.'.$this->source->id => null]);
        $e = app(SnapshotEvidence::class)->readBank($this->sap->id, $this->account->id, '2026-11-02');
        $this->assertNotEmpty(app(BankReconciliation::class)->lines($e, $this->account, '2026-11-02'));
        $this->assertNull(config('sap.local_currencies.'.$this->source->id));
        $e['objects']['ChartOfAccounts'][0]['Currency'] = '##';
        $this->expectExceptionMessage('BANK_GL_CURRENCY_UNPROVEN');
        app(BankReconciliation::class)->lines($e, $this->account, '2026-11-02');
    }
}
