<?php
namespace Tests\Feature;

use App\Jobs\WarmReportDisplay;
use App\Models\{Company, Permission, Role, User};
use App\Services\{AuditTrailService, SecurityCatalog};
use App\Services\Reporting\{ReportCenter, ReportDisplayProjection, ReportRegistry};
use Carbon\CarbonImmutable as C;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\{Cache, Crypt, DB, Http, Queue};
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class ReportDisplayPerformanceTest extends TestCase
{
    use DatabaseTransactions;
    private Company $company;
    private User $reader;
    protected function setUp(): void
    {
        parent::setUp(); Http::preventStrayRequests(); Queue::fake();
        app(SecurityCatalog::class)->install();
        config(['v2.report_async_display'=>true,'queue.default'=>'database']);
        $this->company=Company::create(['company_code'=>'RDP_'.Str::upper(Str::random(8)),'company_name'=>'Isolated report display Testing']);
        $this->reader=User::factory()->create();
        $role=Role::create(['code'=>'rdp_'.Str::lower(Str::random(12)),'label'=>'Report display Testing']);
        $codes=['reports.capture'];foreach(array_keys(ReportRegistry::KINDS) as $kind){$codes=array_merge($codes,app(ReportRegistry::class)->rights($kind));}
        $role->permissions()->sync(Permission::whereIn('code',$codes)->pluck('id'));$this->reader->roles()->attach($role);
        DB::table('user_company_access')->insert(['user_id'=>$this->reader->id,'company_id'=>$this->company->id,'can_view'=>true,'can_approve'=>false]);
    }
    private function input(array $extra=[]):array
    {
        return array_replace(['company_ids'=>[$this->company->id],'environment'=>'Testing','currency'=>'IDR','period_start'=>'2026-11-01','period_end'=>'2026-11-08','source_id'=>null,'bank_account_id'=>null,'card_code'=>null,'status'=>null,'ar_control'=>null,'ap_control'=>null,'cutoff'=>'2026-11-08','as_of'=>'2026-11-08','weeks'=>4,'sla_hours'=>48],$extra);
    }
    public static function kinds():array {return array_map(fn($kind)=>[$kind],array_keys(ReportRegistry::KINDS));}
    #[DataProvider('kinds')]
    public function test_all_report_kinds_defer_cold_calculation_and_preserve_unknowns(string $kind):void
    {
        $this->partialMock(ReportCenter::class)->shouldNotReceive('calculate');
        $before=$this->counts();
        $r=$this->actingAs($this->reader)->get(route('reports.index',['kind'=>$kind]+$this->input()))->assertOk()->assertSee('Menyiapkan laporan terverifikasi')->assertSee('data-report-display-pending',false)->assertDontSee('data-pending-label="Menyimpan snapshot',false);
        $this->assertNull($r->viewData('analysis'));$this->assertSame($before,$this->counts());
        Queue::assertPushed(WarmReportDisplay::class,fn($j)=>$j->kind===$kind&&$j->actorId===$this->reader->id&&$j->queue===config('v2.batch_queue'));
        Http::assertNothingSent();
    }
    #[DataProvider('kinds')]
    public function test_prepared_payload_matches_full_canonical_calculation(string $kind):void
    {
        C::setTestNow('2026-12-13 10:00:00');
        try{
            $expected=app(ReportCenter::class)->calculate($this->reader,$kind,$this->input());
            $value=app(ReportDisplayProjection::class)->read($kind,$this->reader,$this->input(),true);
            $this->assertSame('READY',$value['status']);$this->assertSame(app(\App\Services\Reconciliation\MatchingEvidence::class)->hash($expected),app(\App\Services\Reconciliation\MatchingEvidence::class)->hash($value['data']));
            $this->partialMock(ReportCenter::class)->shouldNotReceive('calculate');
            $again=app(ReportDisplayProjection::class)->read($kind,$this->reader,$this->input());$this->assertSame($value,$again);
            $r=$this->actingAs($this->reader)->get(route('reports.index',['kind'=>$kind,'page'=>2,'history_page'=>2]+$this->input()))->assertOk()->assertDontSee('data-report-display-pending',false)->assertSee('Simpan Snapshot');
            $this->assertSame(app(\App\Services\Reconciliation\MatchingEvidence::class)->hash($expected),app(\App\Services\Reconciliation\MatchingEvidence::class)->hash($r->viewData('analysis')));
        }finally{C::setTestNow();}
    }
    public function test_current_company_permission_is_required_for_cached_read_and_delayed_job():void
    {
        $old=app(ReportDisplayProjection::class)->read('bank',$this->reader,$this->input(),true);
        $job=new WarmReportDisplay($this->reader->id,'bank',$this->input(),$old['scope']);
        DB::table('user_company_access')->where('user_id',$this->reader->id)->update(['can_view'=>false]);
        $this->actingAs($this->reader)->get(route('reports.index',['kind'=>'bank']+$this->input()))->assertForbidden();
        try{$job->handle();$this->fail('Revoked delayed job must fail');}catch(\RuntimeException $e){$this->assertSame('REPORT_DISPLAY_PREPARATION_FAILED',$e->getMessage());}
    }
    public function test_bank_only_rights_can_prepare_without_unrelated_module_rights():void
    {
        $role=$this->reader->roles()->sole();$role->permissions()->sync(Permission::whereIn('code',app(ReportRegistry::class)->rights('bank'))->pluck('id'));
        $this->assertSame('READY',app(ReportDisplayProjection::class)->read('bank',$this->reader,$this->input(),true)['status']);
        $this->actingAs($this->reader)->get(route('reports.index',['kind'=>'ar']+$this->input()))->assertForbidden();
    }
    public function test_cached_related_members_are_reauthorized():void
    {
        $service=app(ReportDisplayProjection::class);$old=$service->read('bank',$this->reader,$this->input(),true);
        $other=Company::create(['company_code'=>'PEER_'.Str::upper(Str::random(8)),'company_name'=>'Foreign peer']);
        $old['data']['access_company_ids'][]=$other->id;
        Cache::store('file')->put('faros:report:display:'.$old['scope'],Crypt::encryptString(json_encode($old)),900);
        $this->expectException(AuthorizationException::class);$service->read('bank',$this->reader,$this->input());
    }
    public function test_sync_queue_never_runs_heavy_work_in_a_get():void
    {
        config(['queue.default'=>'sync']);$this->partialMock(ReportCenter::class)->shouldNotReceive('calculate');
        $r=$this->actingAs($this->reader)->get(route('reports.index',['kind'=>'bank']+$this->input()))->assertOk()->assertSee('Worker laporan perlu diaktifkan')->assertDontSee('data-report-display-pending',false);
        $this->assertNull($r->viewData('analysis'));Queue::assertNothingPushed();
    }
    public function test_filter_changes_and_current_company_data_invalidate_the_old_result():void
    {
        $service=app(ReportDisplayProjection::class);$old=$service->read('bank',$this->reader,$this->input(),true);
        foreach([['environment'=>'Production'],['currency'=>'USD'],['cutoff'=>'2026-11-09'],['period_start'=>'2026-11-02'],['status'=>'incomplete']] as $filter){$this->assertSame('PREPARING',$service->read('bank',$this->reader,$this->input($filter+['period_end'=>$filter['cutoff']??'2026-11-08']))['status']);}
        $this->company->update(['company_name'=>'Revised identity']);$this->assertSame('PREPARING',$service->read('bank',$this->reader,$this->input())['status']);
    }
    public function test_equivalent_parameter_order_and_numeric_types_share_display():void
    {
        $service=app(ReportDisplayProjection::class);$old=$service->read('bank',$this->reader,$this->input(),true);
        $input=array_reverse($this->input(),true);$input['company_ids']=[(string)$this->company->id];$input['sla_hours']='48';
        $this->assertSame($old,$service->read('bank',$this->reader,$input));
    }
    public function test_corruption_and_expiration_never_return_old_totals():void
    {
        $service=app(ReportDisplayProjection::class);$old=$service->read('bank',$this->reader,$this->input(),true);$key='faros:report:display:'.$old['scope'];
        foreach(['corrupt',Crypt::encryptString(json_encode(array_replace($old,['verified_at'=>time()-901]))),Crypt::encryptString(json_encode(array_replace($old,['verified_at'=>time()+60])))] as $raw){
            Cache::store('file')->put($key,$raw,900);$value=$service->read('bank',$this->reader,$this->input());$this->assertSame('PREPARING',$value['status']);$this->assertNull($value['data']);
        }
    }
    public function test_oversized_result_is_failed_and_never_truncated():void
    {
        $this->partialMock(ReportCenter::class)->shouldReceive('calculate')->once()->andReturn(['version'=>'MGMTCR1','access_company_ids'=>[$this->company->id],'padding'=>str_repeat('x',8*1024*1024)]);
        $service=app(ReportDisplayProjection::class);
        try{$service->read('bank',$this->reader,$this->input(),true);$this->fail('Oversized display must fail');}catch(\DomainException $e){$this->assertSame('REPORT_DISPLAY_SIZE',$e->getMessage());}
        $next=$service->read('bank',$this->reader,$this->input());$this->assertSame('FAILED',$next['status']);$this->assertNull($next['data']);$this->assertSame('REPORT_DISPLAY_SIZE',$next['reason_code']);
    }
    public function test_invalid_period_rejected_before_dispatch():void
    {
        $this->actingAs($this->reader)->getJson(route('reports.index',['kind'=>'bank']+$this->input(['period_end'=>'2026-11-09'])))->assertUnprocessable();Queue::assertNothingPushed();
    }
    public function test_foreign_source_is_rejected_before_dispatch():void
    {
        $this->actingAs($this->reader)->get(route('reports.index',['kind'=>'bank']+$this->input(['source_id'=>999999999])))->assertNotFound();Queue::assertNothingPushed();
    }
    public function test_saved_snapshot_open_and_capture_do_not_use_display_cache():void
    {
        $center=app(ReportCenter::class);$r=$center->capture($this->reader,'bank',$this->input(),(string)Str::uuid());
        $this->mock(ReportDisplayProjection::class)->shouldNotReceive('read');
        $this->actingAs($this->reader)->get(route('reports.show',$r->id))->assertOk()->assertSee('Snapshot tersimpan');
        $this->assertSame('bank',$center->open($this->reader,$r->id)['report_kind']);$this->assertTrue(app(AuditTrailService::class)->verify());
    }
    public function test_cooperative_worker_budget_applies_to_report_jobs():void
    {
        $queue='report_budget_'.bin2hex(random_bytes(8));$now=time();
        $payload=json_encode(['uuid'=>(string)Str::uuid(),'displayName'=>WarmReportDisplay::class]);
        $id=DB::table('jobs')->insertGetId(['queue'=>$queue,'payload'=>$payload,'attempts'=>1,'reserved_at'=>$now,'available_at'=>$now,'created_at'=>$now]);
        $record=new \Illuminate\Queue\Jobs\DatabaseJobRecord((object)['id'=>$id,'queue'=>$queue,'payload'=>$payload,'attempts'=>1,'reserved_at'=>$now,'available_at'=>$now,'created_at'=>$now]);
        $driver=new \Illuminate\Queue\DatabaseQueue(DB::connection(),'jobs',$queue,1200,false);$driver->setContainer($this->app);
        $job=new \Illuminate\Queue\Jobs\DatabaseJob($this->app,$driver,$record,'database',$queue);
        $lease=new class extends \App\Services\ManagedJobLease{public int $clock;protected function now():int{return $this->clock;}};
        $lease->clock=$now;$lease->begin($job);$lease->clock=$now+481;
        try{$lease->pulse();$this->fail('Report job must respect its 480s budget');}catch(\DomainException $e){$this->assertSame('BANK_DISPLAY_PREPARATION_TIMEOUT',$e->getMessage());}finally{$lease->finish(true);}
    }
    public function test_one_users_ready_display_is_never_served_to_another_actor():void
    {
        $service=app(ReportDisplayProjection::class);$service->read('bank',$this->reader,$this->input(),true);
        $other=User::factory()->create();$other->roles()->attach($this->reader->roles()->sole());
        DB::table('user_company_access')->insert(['user_id'=>$other->id,'company_id'=>$this->company->id,'can_view'=>true,'can_approve'=>false]);
        $next=$service->read('bank',$other,$this->input());$this->assertSame('PREPARING',$next['status']);$this->assertNull($next['data']);
    }
    public function test_worker_failure_contains_no_exception_payload_and_leaves_no_partial_display():void
    {
        $this->partialMock(ReportCenter::class)->shouldReceive('calculate')->once()->andThrow(new \RuntimeException('synthetic-private-value'));
        try{(new WarmReportDisplay($this->reader->id,'bank',$this->input(),'testing-version'))->handle();$this->fail('The worker must fail');}
        catch(\RuntimeException $e){$this->assertSame('REPORT_DISPLAY_PREPARATION_FAILED',$e->getMessage());}
        $next=app(ReportDisplayProjection::class)->read('bank',$this->reader,$this->input());$this->assertSame('FAILED',$next['status']);$this->assertNull($next['data']);
    }
    private function counts():array
    {
        $counts=[];foreach(['management_reports','bank_allocations','reconciliation_cases','reconciliation_snapshots','ar_settlements','ap_settlements','cash_plan_lines'] as $t)$counts[$t]=DB::table($t)->count();return $counts;
    }
}
