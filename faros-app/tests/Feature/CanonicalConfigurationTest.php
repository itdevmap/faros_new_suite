<?php

namespace Tests\Feature;

use App\Models\Role;
use App\Services\Reporting\ReportCenter;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\Client\Factory;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\Support\ReconciliationFixture;
use Tests\TestCase;

class CanonicalConfigurationTest extends TestCase
{
    use DatabaseTransactions, ReconciliationFixture;

    public function test_configuration_and_report_roots_are_source_independent_and_simulation_never_calculates(): void
    {
        $this->financeFixture();
        DB::table('user_roles')->insert(['user_id'=>$this->maker->id,'role_id'=>Role::where('code','system_admin')->value('id')]);
        $role=Role::create(['code'=>'canonical_report_qa','label'=>'Synthetic report viewer','is_active'=>true]);
        foreach(DB::table('permissions')->where('code','like','reports.%')->where('code','like','%.view')->pluck('id') as $id){DB::table('role_permissions')->insert(['role_id'=>$role->id,'permission_id'=>$id]);}
        DB::table('user_roles')->insert(['user_id'=>$this->maker->id,'role_id'=>$role->id]);
        Http::swap(new Factory);Http::preventStrayRequests();
        $this->actingAs($this->maker);
        $this->post('/context/source',['source_choice'=>'preview'])->assertRedirect();
        $center=$this->partialMock(ReportCenter::class);$center->shouldNotReceive('calculate');$center->shouldNotReceive('open');$center->shouldNotReceive('capture');
        foreach(['bank','ar','ap','working_capital','consolidated','audit_closing'] as $kind){
            $this->get('/reports?kind='.$kind)->assertOk()->assertViewIs('workspace.pages.report-center')->assertSee('data-canonical-page="reports"',false)->assertViewHas('analysis',null)->assertViewHas('canCapture',false)->assertViewHas('canExport',false);
        }
        $this->post('/reports',['kind'=>'bank'])->assertStatus(409);
        foreach(['preview','sap:'.$this->source->id] as $choice){
            $this->post('/context/source',['source_choice'=>$choice])->assertRedirect();
            foreach(['sap','administration'] as $module){foreach(config('faros.modules.'.$module.'.tabs') as $tab){
                $this->get('/workspace/'.$module.'?'.http_build_query(['tab'=>$tab]))->assertOk()->assertViewIs('workspace.pages.'.$module)->assertSee('data-canonical-page="'.$module.'"',false)->assertSee('data-control-v3',false)->assertDontSee('data-dashboard-module',false);
            }}
        }
        Http::assertNothingSent();
    }

    public function test_restricted_and_missing_pages_keep_premium_shell_and_safe_status_without_financial_payload(): void
    {
        $this->actingAs(\App\Models\User::factory()->create());
        $this->get('/workspace/administration')->assertForbidden()->assertSee('data-state-code="403"',false)->assertSee('data-control-v3',false)->assertDontSee('Rp 12.500.000');
        $this->get('/workspace/not-a-module')->assertNotFound()->assertSee('data-state-code="404"',false)->assertSee('Terapkan Global');
        $this->getJson('/workspace/administration')->assertForbidden()->assertDontSee('premium-shell');
    }
}
