<?php

namespace Tests\Feature;

use App\Models\BankTransaction;
use App\Services\Reporting\ManagementReports;
use App\Services\WorkingCapital\CashEvidence;
use Carbon\CarbonImmutable;
use DomainException;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\Support\{ApFixture, ArFixture, ReconciliationFixture, WorkingCapitalFixture};
use Tests\TestCase;

class DashboardPeriodEvidenceTest extends TestCase
{
    use ApFixture, ArFixture, DatabaseTransactions, ReconciliationFixture, WorkingCapitalFixture;

    protected function setUp(): void
    {
        parent::setUp();
        CarbonImmutable::setTestNow('2026-11-09 10:00:00 Asia/Jakarta');
        app(\Illuminate\Testing\ParallelTesting::class)->resolveTokenUsing(fn () => 'dashboard-period-'.getmypid());
        $this->cashFixture();
        Http::swap(new \Illuminate\Http\Client\Factory);
        Http::preventStrayRequests();
    }

    protected function tearDown(): void
    {
        CarbonImmutable::setTestNow();
        parent::tearDown();
    }

    private function transactions()
    {
        return BankTransaction::where('bank_account_id', $this->account->id)->orderBy('id')->get();
    }

    private function assertParity($rows, string $cutoff): array
    {
        $service = app(CashEvidence::class);
        $batch = $service->matchedBatch($rows, $cutoff);
        foreach ($rows as $row) {
            try { $expected = ['match' => $service->matched($row, $cutoff), 'reason' => null]; }
            catch (DomainException $e) { $expected = ['match' => null, 'reason' => $e->getMessage()]; }
            $this->assertSame($expected, $batch[$row->id]);
        }
        Http::assertNothingSent();
        return $batch;
    }

    public function test_batch_matches_original_strict_evidence_and_reduces_repeated_database_reads(): void
    {
        $rows = $this->transactions(); $count = 0;
        DB::listen(function () use (&$count) { $count++; });
        $service = app(CashEvidence::class);
        foreach ($rows as $row) { $service->matched($row, $this->cashCutoff); }
        $singleQueries = $count; $count = 0;
        $batch = $service->matchedBatch($rows, $this->cashCutoff);
        $this->assertLessThan($singleQueries, $count);
        $this->assertCount(2, $batch);
        foreach ($batch as $result) { $this->assertNotNull($result['match']); }
        $this->assertParity($rows, $this->cashCutoff);
    }

    public function test_historical_cutoff_does_not_count_later_approved_allocations(): void
    {
        $batch = $this->assertParity($this->transactions(), '2026-11-02');
        foreach ($batch as $result) {
            $this->assertNull($result['match']);
            $this->assertSame('CASH_MATCH_AFTER_ASOF', $result['reason']);
        }
    }

    public function test_one_corrupt_canonical_row_does_not_hide_other_valid_matches(): void
    {
        $rows = $this->transactions();
        $rows[0]->setAttribute('credit_amount', '999999.0000');
        $batch = $this->assertParity($rows, $this->cashCutoff);
        $this->assertNull($batch[$rows[0]->id]['match']);
        $this->assertNotNull($batch[$rows[1]->id]['match']);
    }

    public function test_namespace_and_future_transactions_remain_rejected(): void
    {
        foreach (['company_id' => 999999, 'environment' => 'Production', 'currency_code' => 'USD', 'transaction_date' => '2026-11-09'] as $key => $value) {
            $rows = $this->transactions(); $rows[0]->setAttribute($key, $value);
            $batch = $this->assertParity($rows, $this->cashCutoff);
            $this->assertNull($batch[$rows[0]->id]['match']);
            $this->assertNotNull($batch[$rows[1]->id]['match']);
        }
    }

    public function test_call_local_proofs_cannot_survive_source_version_change(): void
    {
        $service = app(CashEvidence::class); $rows = $this->transactions();
        foreach ($service->matchedBatch($rows, $this->cashCutoff) as $result) { $this->assertNotNull($result['match']); }
        $this->source->increment('version');
        $batch = $this->assertParity($rows, $this->cashCutoff);
        foreach ($batch as $result) { $this->assertNull($result['match']); }
    }

    public function test_empty_period_has_no_transaction_proofs_and_native_filter_preserves_dates(): void
    {
        $this->assertSame([], app(CashEvidence::class)->matchedBatch([], $this->cashCutoff));
        $this->give($this->maker, 'finance_accounting_manager');
        $this->actingAs($this->maker)->post('/context/source', ['source_choice' => 'sap:'.$this->source->id, 'context_company_id' => $this->company->id])->assertRedirect();
        foreach ([['2026-11-01', '2026-11-08', 2], ['2026-11-03', '2026-11-08', 0]] as [$start, $end, $count]) {
            $response = $this->get('/dashboard?'.http_build_query(['mode' => 'operational', 'monitoring' => 0, 'period_start' => $start, 'cutoff' => $end]))->assertOk();
            $this->assertSame($start, $response->viewData('input')['period_start']);
            $this->assertSame($end, $response->viewData('input')['cutoff']);
            $this->assertSame($count, $response->viewData('analysis')['banks'][0]['transactions']);
        }
        Http::assertNothingSent();
    }
}
