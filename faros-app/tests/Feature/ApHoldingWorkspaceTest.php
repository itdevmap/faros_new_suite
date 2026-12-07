<?php
namespace Tests\Feature;

use App\Models\ApAnalysisRun;
use App\Services\Reconciliation\{ApAnalysis,ApWorkspace,ApHoldingWorkspace};
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Str;
use Tests\Support\{ApParityFixture,ReconciliationFixture};
use Tests\TestCase;

class ApHoldingWorkspaceTest extends TestCase
{
    use DatabaseTransactions,ApParityFixture,ReconciliationFixture;

    protected function setUp():void
    {
        parent::setUp();config(['v2.ap_workspace'=>true]);$this->financeFixture();$this->sap=$this->snapshot($this->apParityObjects());
        $r=app(ApAnalysis::class)->request($this->maker,['sap_snapshot_id'=>$this->sap->id,'cutoff'=>'2026-11-02','currency'=>'IDR','request_key'=>(string)Str::uuid()],false);app(ApAnalysis::class)->execute($r->id);
    }

    public function test_holding_uses_signed_cached_analysis_and_retains_original_protected_forms():void
    {
        $url='/workspace/ap?'.http_build_query(['mode'=>'operational','source_id'=>$this->source->id,'cutoff'=>'2026-11-02','tab'=>'Pembayaran Holding']);
        $this->actingAs($this->maker)->get($url)->assertOk()->assertSee('data-ap-workspace',false)->assertSee('Bukti Clearing Independen')->assertSee('holding/cases')->assertSee('Tidak ada Funding Holding');
        $workspace=app(ApWorkspace::class)->data($this->maker,['source_id'=>$this->source->id,'cutoff'=>'2026-11-02','currency'=>'IDR'],'Pembayaran Holding');
        \Illuminate\Support\Facades\DB::flushQueryLog();\Illuminate\Support\Facades\DB::enableQueryLog();
        try{$data=app(ApHoldingWorkspace::class)->data($this->maker,$workspace);$this->assertTrue($data['approvedApReviews']->isEmpty());$this->assertNull($data['analysis']);$reads=array_filter(\Illuminate\Support\Facades\DB::getQueryLog(),fn($q)=>str_contains($q['query'],'sap_snapshot_rows'));$this->assertCount(0,$reads);}finally{\Illuminate\Support\Facades\DB::disableQueryLog();}
        $this->assertSame(0,\App\Models\ReconciliationCase::where('company_id',$this->company->id)->count());
    }

    public function test_foreign_or_missing_holding_case_is_not_exposed():void
    {
        $this->actingAs($this->maker)->get('/workspace/ap?'.http_build_query(['mode'=>'operational','source_id'=>$this->source->id,'cutoff'=>'2026-11-02','holding_case_id'=>(string)Str::uuid()]))->assertNotFound();
        $this->assertSame(1,ApAnalysisRun::where('sap_snapshot_id',$this->sap->id)->count());
        $this->actingAs($this->admin)->get('/workspace/ap?mode=operational&tab=Pembayaran%20Holding')->assertForbidden();
    }
}
