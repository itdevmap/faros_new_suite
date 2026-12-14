<?php
namespace Tests\Feature;

use App\Services\Reporting\DashboardDisplayProjection;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Http;
use Tests\Support\ReconciliationFixture;
use Tests\TestCase;

class DashboardPendingRecoveryTest extends TestCase
{
    use DatabaseTransactions, ReconciliationFixture;
    protected function setUp():void
    {
        parent::setUp();$this->financeFixture();$this->give($this->maker,'finance_accounting_manager');
        config(['v2.dashboard_async_display'=>true,'v2.command_center'=>false]);
        Http::swap(new \Illuminate\Http\Client\Factory);Http::preventStrayRequests();
    }
    private function url(array $extra=[]):string
    {
        return '/dashboard?'.http_build_query(array_replace(['mode'=>'operational','monitoring'=>'0','company_ids'=>[$this->company->id],
            'source_id'=>$this->source->id,'environment'=>'Testing','cutoff'=>'2026-11-02','display_status'=>1],$extra));
    }
    public function test_pending_status_does_not_build_or_render_dashboard_and_keeps_the_source_scope():void
    {
        $this->mock(DashboardDisplayProjection::class)->shouldReceive('read')->once()->withArgs(fn($kind,$actor,$input)=>$kind==='financial'&&$actor->id===$this->maker->id&&$input['source_id']===$this->source->id&&$input['company_ids']===[$this->company->id])
            ->andReturn(['status'=>'PREPARING','data'=>null,'prepared_at'=>null]);
        $this->mock(\App\Support\OperationalDashboard::class)->shouldNotReceive('build');
        $this->actingAs($this->maker)->getJson($this->url())->assertOk()->assertJson(['status'=>'PREPARING','prepared_at'=>null])->assertJsonStructure(['bank_pending','bank_revision'])
            ->assertHeader('Cache-Control','no-store, private');
        Http::assertNothingSent();
    }
    public function test_ready_status_returns_only_readiness_and_cannot_bypass_global_source():void
    {
        $this->mock(DashboardDisplayProjection::class)->shouldReceive('read')->once()->andReturn(['status'=>'READY','data'=>['analysis'=>['confidential'=>'not returned']],'prepared_at'=>'2026-11-02T12:00:00Z']);
        $this->actingAs($this->maker)->post('/context/source',['source_choice'=>'sap:'.$this->source->id,'context_company_id'=>$this->company->id])->assertRedirect();
        $this->getJson($this->url())->assertOk()->assertJson(['status'=>'READY','prepared_at'=>'2026-11-02T12:00:00Z'])->assertJsonMissing(['confidential'=>'not returned']);
        $this->getJson($this->url(['source_id'=>999999999]))->assertStatus(409);
        Http::assertNothingSent();
    }
}
