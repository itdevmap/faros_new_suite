<?php

namespace Tests\Feature;

use App\Models\BankMatchCurrent;
use App\Models\BankMatchingRun;
use App\Services\Reconciliation\SmartBankMatching;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Str;
use Tests\Support\ReconciliationFixture;
use Tests\TestCase;

class BankMatchingPeriodDefaultTest extends TestCase
{
    use DatabaseTransactions, ReconciliationFixture;

    protected function setUp(): void
    {
        parent::setUp();
        // Exercise legacy independent snapshots; cumulative ingestion has its
        // own fresh-read and monthly-selection coverage in SapCumulativePeriodTest.
        config(['sap.cumulative_period_enabled' => false]);
        config(['v2.matching'=>true,'v2.matching_workbench'=>true,'v2.command_center'=>true,'v2.automatic_approval'=>false]);
        $this->financeFixture();
    }

    private function url(array $filters = []): string
    {
        return '/workspace/bank?'.http_build_query($filters+['mode'=>'operational','tab'=>'Matching','account_id'=>$this->account->id]);
    }

    public function test_new_sap_month_does_not_hide_existing_bank_rows_by_default(): void
    {
        $this->snapshot(array_replace(array_fill_keys(array_keys($this->objects), []), ['ChartOfAccounts'=>$this->objects['ChartOfAccounts']]), '2026-11-03', '2026-11-23');
        $r=$this->actingAs($this->maker)->get($this->url())->assertOk();
        $this->assertSame($this->sap->id,$r->viewData('snapshot')->id);
        $this->assertSame(2,$r->viewData('transactions')->total());
        $this->assertSame(2,$r->viewData('bankSummary')['counts']['total']);
        $r->assertSee('Periode awal mengikuti mutasi bank yang tersedia');
    }

    public function test_explicit_empty_snapshot_stays_exact_and_offers_recovery(): void
    {
        $new=$this->snapshot(array_replace(array_fill_keys(array_keys($this->objects), []), ['ChartOfAccounts'=>$this->objects['ChartOfAccounts']]), '2026-11-03', '2026-11-23');
        $r=$this->actingAs($this->maker)->get($this->url(['snapshot_id'=>$new->id,'cutoff'=>'2026-11-23']))->assertOk();
        $this->assertSame($new->id,$r->viewData('snapshot')->id);
        $this->assertSame(0,$r->viewData('transactions')->total());
        $r->assertSee('Tampilkan periode mutasi tersedia');
        $recovered=$this->get($this->url(['snapshot_id'=>$this->sap->id,'cutoff'=>$this->sap->period_end]))->assertOk();
        $this->assertSame(2,$recovered->viewData('transactions')->total());
    }

    public function test_explicit_cutoff_does_not_silently_switch_snapshot(): void
    {
        $new=$this->snapshot(array_replace(array_fill_keys(array_keys($this->objects), []), ['ChartOfAccounts'=>$this->objects['ChartOfAccounts']]), '2026-11-03', '2026-11-23');
        $r=$this->actingAs($this->maker)->get($this->url(['cutoff'=>'2026-11-23']))->assertOk();
        $this->assertSame($new->id,$r->viewData('snapshot')->id);
        $this->assertSame(0,$r->viewData('transactions')->total());
    }

    public function test_foreign_account_is_not_replaced_with_accessible_data(): void
    {
        $this->actingAs($this->maker)->get($this->url(['account_id'=>999999999]))->assertNotFound();
    }

    public function test_search_is_not_cleared_to_invent_matches(): void
    {
        $this->snapshot(array_replace(array_fill_keys(array_keys($this->objects), []), ['ChartOfAccounts'=>$this->objects['ChartOfAccounts']]), '2026-11-03', '2026-11-23');
        $r=$this->actingAs($this->maker)->get($this->url(['q'=>'no-such-transaction']))->assertOk();
        $this->assertSame(0,$r->viewData('transactions')->total());
        $this->assertSame(2,$r->viewData('bankSummary')['counts']['total']);
    }

    public function test_returning_from_issues_restores_the_matching_snapshot_and_saved_results(): void
    {
        $matching = app(SmartBankMatching::class);
        $run = $matching->request($this->maker, ['bank_account_id' => $this->account->id,
            'sap_snapshot_id' => $this->sap->id, 'cutoff' => '2026-11-02', 'request_key' => (string) Str::uuid()]);
        $matching->execute($run->id);
        $current = BankMatchCurrent::whereIn('bank_transaction_id', collect($this->tx)->pluck('id'));
        $results = (clone $current)->pluck('bank_match_result_id', 'bank_transaction_id')->all();
        $this->assertCount(2, array_filter($results));

        $this->actingAs($this->maker)->post('/context/source', ['source_choice' => 'sap:'.$this->source->id])->assertRedirect();
        $this->withSession(['faros.workspace_period' => ['mode' => 'range', 'pinned' => true, 'from' => '2026-11-01', 'to' => '2026-11-05']]);
        $initial = $this->get($this->url())->assertOk()->assertViewHas('cutoff', '2026-11-02');
        $this->assertSame($this->sap->id, $initial->viewData('snapshot')->id);

        $issues = $this->get($this->url(['tab' => 'Selisih & Issue', 'period_start' => '2026-11-05', 'period_end' => '2026-11-05']))->assertOk();
        $document = new \DOMDocument;
        @$document->loadHTML($issues->getContent());
        $tabs = new \DOMXPath($document);
        $back = $tabs->evaluate('string(//nav[@data-bank-workspace-tabs]/a[span="Matching"]/@href)');
        $this->assertNotEmpty($back);
        $this->get($back)->assertOk()->assertViewHas('error', null)->assertViewHas('cutoff', '2026-11-02')
            ->assertViewHas('snapshot', fn ($snapshot) => $snapshot->id === $this->sap->id)
            ->assertViewHas('bankSummary', fn ($summary) => $summary['counts'] === $initial->viewData('bankSummary')['counts']);

        $this->assertSame($results, $current->pluck('bank_match_result_id', 'bank_transaction_id')->all());
        $this->assertSame(1, BankMatchingRun::where('bank_account_id', $this->account->id)->count());
    }

    public function test_opening_issue_evidence_keeps_the_link_period_even_when_matching_is_pinned(): void
    {
        $this->actingAs($this->maker)->withSession([
            'faros.workspace_period' => ['mode' => 'range', 'pinned' => true, 'from' => '2026-11-02', 'to' => '2026-11-05'],
        ]);

        $this->get($this->url(['issue_evidence' => 1, 'snapshot_id' => $this->sap->id, 'period_start' => '2026-11-01',
            'period_end' => '2026-11-01', 'bank_transaction_id' => $this->tx[0]->id]))
            ->assertOk()->assertViewHas('error', null)->assertViewHas('cutoff', '2026-11-01')
            ->assertViewHas('selected', fn ($transaction) => $transaction->id === $this->tx[0]->id)
            ->assertSee('data-candidate-enabled="0"', false)->assertSee('data-auto-enabled="0"', false)
            ->assertSessionHas('faros.workspace_period.to', '2026-11-05');
    }
}
