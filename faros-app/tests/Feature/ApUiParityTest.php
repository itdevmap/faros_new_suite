<?php

namespace Tests\Feature;

use App\Services\Reconciliation\{ApAnalysis,ApWorkspace};
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Str;
use Tests\Support\{ApParityFixture,ReconciliationFixture};
use Tests\TestCase;

class ApUiParityTest extends TestCase
{
    use DatabaseTransactions,ApParityFixture,ReconciliationFixture;

    protected function setUp(): void
    {
        parent::setUp();
        config(['v2.ap_workspace'=>true]);
        $this->financeFixture();
    }

    public function test_new_page_sizes_are_server_validated_and_configuration_admin_stays_forbidden(): void
    {
        $this->actingAs($this->maker)->getJson('/workspace/ap?mode=operational&per_page=7')->assertUnprocessable()->assertJsonValidationErrors('per_page');
        $this->actingAs($this->admin)->get('/workspace/ap?mode=operational')->assertForbidden();
    }

    public function test_dashboard_pagination_does_not_change_source_totals_or_other_journey_page_size(): void
    {
        $objects=$this->apParityUnresolved($this->apParityObjects());
        $base=$objects['PurchaseInvoices'][0];
        $objects['PurchaseInvoices']=[];
        for($i=0;$i<12;$i++){
            $invoice=$base;$invoice['DocEntry']=100+$i;$invoice['DocNum']=1000+$i;$invoice['TransNum']=10000+$i;
            $objects['PurchaseInvoices'][]=$invoice;
        }
        $snapshot=$this->snapshot($objects);
        $run=app(ApAnalysis::class)->request($this->maker,['sap_snapshot_id'=>$snapshot->id,'cutoff'=>'2026-11-02','currency'=>'IDR','request_key'=>(string)Str::uuid()],false);
        app(ApAnalysis::class)->execute($run->id);
        $input=['source_id'=>$this->source->id,'cutoff'=>'2026-11-02','currency'=>'IDR'];
        $service=app(ApWorkspace::class);
        $dashboard=$service->data($this->maker,$input,'Dashboard AP');
        $list=$service->data($this->maker,$input,'Daftar Invoice');
        $ten=$service->data($this->maker,$input+['per_page'=>10],'Dashboard AP');
        $this->assertCount(8,$dashboard['rows']);
        $this->assertCount(12,$list['rows']);
        $this->assertSame(15,$list['rows']->perPage());
        $this->assertCount(10,$ten['rows']);
        $this->assertSame(12,$dashboard['rows']->total());
        $this->assertSame($dashboard['summary'],$list['summary']);
        $this->assertSame($dashboard['summary'],$ten['summary']);
        $this->assertNull($dashboard['summary']['open']);
        $this->assertSame(12,$dashboard['summary']['unknown_open']);
    }
}
