<?php

namespace Tests\Feature;

use App\Services\Reconciliation\SnapshotEvidence;
use DomainException;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\Support\ReconciliationFixture;
use Tests\TestCase;

class SnapshotReadBudgetTest extends TestCase
{
    use DatabaseTransactions, ReconciliationFixture;

    protected function setUp(): void
    {
        parent::setUp();
        $this->financeFixture();
    }

    public function test_oversized_snapshot_fails_closed_before_loading_rows_and_keeps_canonical_ui(): void
    {
        config(['sap.snapshot_read_max_bytes' => 1, 'sap.snapshot_financial_max_bytes' => 1]);
        $this->actingAs($this->maker)->post('/context/source', ['source_choice' => 'sap:'.$this->source->id]);
        $this->get('/workspace/bank')->assertOk()->assertViewIs('workspace.pages.bank')
            ->assertSee('Snapshot terlalu besar')->assertViewHas('evidence', null);
        try {
            app(SnapshotEvidence::class)->read($this->sap->id, ['JournalEntries', 'ChartOfAccounts'], '2026-11-02');
            $this->fail('Oversized evidence must not return partial objects');
        } catch (DomainException $error) {
            $this->assertSame('RECON_SNAPSHOT_MEMORY_BUDGET', $error->getMessage());
        }
    }

    public function test_bounded_row_iteration_preserves_content_and_rejects_tampering(): void
    {
        $reader = app(SnapshotEvidence::class);
        $read = $reader->read($this->sap->id, ['JournalEntries', 'ChartOfAccounts'], '2026-11-02');
        $expected = [];
        foreach ($read['run']->object_types as $object) {
            $expected[$object] = $this->objects[$object];
        }
        $this->assertSame($expected, $read['objects']);
        $this->assertSame($this->sap->content_hash, $reader->hash($read['objects']));
        $forged = \App\Models\SapSnapshotRow::where('sap_snapshot_id', $this->sap->id)->firstOrFail()->replicate();
        $forged->source_key = 'FORGED_TEST';
        $forged->version_hash = str_repeat('0', 64);
        $forged->save();
        $this->expectException(DomainException::class);
        $this->expectExceptionMessage('RECON_SNAPSHOT_INTEGRITY');
        $reader->read($this->sap->id, ['JournalEntries', 'ChartOfAccounts'], '2026-11-02');
    }

    public function test_financial_projection_verifies_full_content_but_does_not_retain_unused_payload(): void
    {
        $objects = $this->objects;
        $objects['JournalEntries'][0]['UnusedPrivateField'] = str_repeat('PRIVATE_SYNTHETIC', 10000);
        $s = $this->snapshot($objects);
        config(['sap.snapshot_read_max_bytes' => 1]);
        $e = app(SnapshotEvidence::class)->readFinancial($s->id, ['JournalEntries', 'ChartOfAccounts'], '2026-11-02');
        $this->assertArrayNotHasKey('UnusedPrivateField', $e['objects']['JournalEntries'][0]);
        $this->assertSame($objects['JournalEntries'][0]['JournalEntryLines'], $e['objects']['JournalEntries'][0]['JournalEntryLines']);
        $this->assertSame($objects['IncomingPayments'][0]['PaymentInvoices'], $e['objects']['IncomingPayments'][0]['PaymentInvoices']);
        $this->assertSame($s->id, $e['snapshot']->id);
        $row = \App\Models\SapSnapshotRow::where('sap_snapshot_id', $s->id)->where('object_type', 'JournalEntries')->orderBy('id')->firstOrFail();
        $payload = $row->payload;
        $payload['UnusedPrivateField'] = 'TAMPERED';
        // Even a consistent per-row hash cannot replace the immutable whole-content hash.
        $forged = $row->replicate();
        $forged->source_key = 'FORGED_UNUSED_FIELD';
        $forged->payload = $payload;
        $forged->version_hash = app(SnapshotEvidence::class)->hash($payload);
        $forged->save();
        $this->expectExceptionMessage('RECON_SNAPSHOT_INTEGRITY');
        app(SnapshotEvidence::class)->readFinancial($s->id, ['JournalEntries', 'ChartOfAccounts'], '2026-11-02');
    }

    public function test_newer_capture_of_older_period_does_not_hide_current_bank_transactions(): void
    {
        $this->travelTo(\Carbon\CarbonImmutable::parse($this->sap->captured_at, 'UTC'));
        try {
            $newer = $this->snapshot($this->objects);
        } finally {
            $this->travelBack();
        }
        $this->assertSame($this->sap->captured_at, $newer->captured_at);
        $this->snapshot(['ChartOfAccounts' => $this->objects['ChartOfAccounts'], 'JournalEntries' => []], '2026-09-01', '2026-09-30');
        $this->actingAs($this->maker)->post('/context/source', ['source_choice' => 'sap:'.$this->source->id]);
        $this->get('/workspace/bank')->assertOk()->assertViewHas('snapshot', fn ($s) => $s->id === $newer->id)
            ->assertViewHas('transactions', fn ($rows) => $rows->total() === count($this->tx));
    }
}
