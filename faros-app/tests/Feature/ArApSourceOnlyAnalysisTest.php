<?php

namespace Tests\Feature;

use App\Models\ApDocumentResult;
use App\Models\ArDocumentResult;
use App\Services\EvidencePayloadCodec;
use App\Services\Reconciliation\ApAnalysis;
use App\Services\Reconciliation\ApRecommendations;
use App\Services\Reconciliation\ApReconciliation;
use App\Services\Reconciliation\ArAnalysis;
use App\Services\Reconciliation\ArRecommendations;
use App\Services\Reconciliation\ArReconciliation;
use App\Services\Reconciliation\DocumentCandidateVisibility;
use App\Services\Reconciliation\SnapshotEvidence;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\ApParityFixture;
use Tests\Support\ReconciliationFixture;
use Tests\TestCase;

class ArApSourceOnlyAnalysisTest extends TestCase
{
    use ApParityFixture, DatabaseTransactions, ReconciliationFixture;

    public static function modules(): array
    {
        return [['ar'], ['ap']];
    }

    #[DataProvider('modules')]
    public function test_analysis_keeps_native_links_and_amounts_without_generating_candidates(string $module): void
    {
        $this->financeFixture();
        $ar = $module === 'ar';
        $this->mock($ar ? ArRecommendations::class : ApRecommendations::class)->shouldNotReceive('candidates');
        $objects = $ar ? $this->arObjects() : $this->apParityObjects();
        $snapshot = $this->snapshot($objects);
        $analysis = app($ar ? ArAnalysis::class : ApAnalysis::class);
        $source = app($ar ? ArReconciliation::class : ApReconciliation::class);
        $evidence = app(SnapshotEvidence::class)->readFinancial($snapshot->id, $source->requiredObjects(), '2026-11-02');
        $result = $analysis->calculate($evidence, '2026-11-02', 'IDR');
        $invoice = collect($result['documents'])->firstWhere('family', $ar ? 'Invoices' : 'PurchaseInvoices');
        $this->assertSame([], $invoice['recommendations']);
        $this->assertNull($invoice['score']);
        $this->assertSame('MATCHED', $invoice['matching_status']);
        $this->assertSame('0.0000', $invoice['open_amount']);
        $this->assertSame('200000.0000', $invoice['applied_amount']);
        $this->assertContains($ar ? 'IncomingPayments' : 'VendorPayments', array_column($invoice['source_links'], 'family'));
        $this->assertContains('JournalEntries', array_column($invoice['source_links'], 'family'));
        $this->assertSame(['payment'], array_column($invoice['applications'], 'kind'));
        $run = $analysis->request($this->maker, ['sap_snapshot_id' => $snapshot->id, 'cutoff' => '2026-11-02', 'currency' => 'IDR', 'request_key' => (string) Str::uuid()], false);
        $analysis->execute($run->id);
        $analysis->verify($this->maker, $run->fresh());
        $model = $ar ? ArDocumentResult::class : ApDocumentResult::class;
        $stored = $model::where($module.'_analysis_run_id', $run->id)->where('family', $ar ? 'Invoices' : 'PurchaseInvoices')->sole();
        $this->assertSame([], $stored->payload['recommendations']);
        $this->assertNull($stored->score);
    }

    #[DataProvider('modules')]
    public function test_missing_settlement_is_not_invented_when_candidate_generation_is_removed(string $module): void
    {
        $this->financeFixture();
        $ar = $module === 'ar';
        $objects = $ar ? $this->unresolvedAr($this->arObjects()) : $this->apParityUnresolved($this->apParityObjects());
        $snapshot = $this->snapshot($objects);
        $source = app($ar ? ArReconciliation::class : ApReconciliation::class);
        $evidence = app(SnapshotEvidence::class)->readFinancial($snapshot->id, $source->requiredObjects(), '2026-11-02');
        $result = app($ar ? ArAnalysis::class : ApAnalysis::class)->calculate($evidence, '2026-11-02', 'IDR');
        $invoice = collect($result['documents'])->firstWhere('family', $ar ? 'Invoices' : 'PurchaseInvoices');
        $this->assertSame([], $invoice['recommendations']);
        $this->assertSame('100000.0000', $invoice['applied_amount']);
        $this->assertCount(1, $invoice['applications']);
        $this->assertNotSame('MATCHED', $invoice['matching_status']);
        $this->assertNull($invoice['open_amount']);
    }

    #[DataProvider('modules')]
    public function test_historical_recommendations_are_authenticated_but_never_exposed_by_active_readers(string $module): void
    {
        $ar = $module === 'ar';
        $model = $ar ? ArDocumentResult::class : ApDocumentResult::class;
        $analysis = app($ar ? ArAnalysis::class : ApAnalysis::class);
        $payload = ['applications' => [['kind' => 'payment', 'amount' => '100.0000']],
            'source_links' => [['family' => 'JournalEntries', 'source_key' => '10']],
            'open_amount' => '0.0000', 'matching_status' => 'MATCHED',
            'recommendations' => [['type' => 'legacy speculative candidate']], 'score' => 90];
        $row = new $model;
        $row->setRawAttributes(['payload' => app(EvidencePayloadCodec::class)->encode(json_encode($payload, JSON_THROW_ON_ERROR)),
            'payload_hash' => $analysis->hash($payload), 'score' => 90]);
        $row->setRawAttributes([...$row->getAttributes(), 'index_hash' => $analysis->hash($row->only($analysis::INDEX))]);
        $before = $row->getAttributes();
        $read = app(DocumentCandidateVisibility::class)->document($analysis, $row);
        $this->assertSame([], $read['recommendations']);
        $this->assertNull($read['score']);
        $this->assertSame($payload['applications'], $read['applications']);
        $this->assertSame($payload['source_links'], $read['source_links']);
        $this->assertSame('0.0000', $read['open_amount']);
        $this->assertSame('MATCHED', $read['matching_status']);
        $this->assertSame($before, $row->getAttributes());
        $this->assertCount(1, $row->payload['recommendations']);
        $row->setRawAttributes([...$before, 'payload_hash' => str_repeat('0', 64)]);
        $this->expectException(\DomainException::class);
        $this->expectExceptionMessage(strtoupper($module).'_RESULT_INTEGRITY');
        app(DocumentCandidateVisibility::class)->document($analysis, $row);
    }
}
