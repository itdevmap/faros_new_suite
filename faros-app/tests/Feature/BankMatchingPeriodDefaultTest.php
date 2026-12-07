<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\Support\ReconciliationFixture;
use Tests\TestCase;

class BankMatchingPeriodDefaultTest extends TestCase
{
    use DatabaseTransactions, ReconciliationFixture;

    protected function setUp(): void
    {
        parent::setUp();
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
}
