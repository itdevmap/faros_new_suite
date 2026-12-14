<?php
require __DIR__.'/../faros-app/vendor/autoload.php';$app=require __DIR__.'/../faros-app/bootstrap/app.php';$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
if(PHP_SAPI!=='cli'||!app()->environment('local')||config('database.connections.mysql.database')!=='faros_phase01_local')exit(2);
Illuminate\Support\Facades\Http::preventStrayRequests();$actor=App\Models\User::findOrFail(4);
$writes=[];Illuminate\Support\Facades\DB::listen(function($q)use(&$writes){if(preg_match('/^\s*(INSERT\s+INTO|UPDATE|DELETE\s+FROM|REPLACE\s+INTO)\s+`?([a-z_]+)/i',$q->sql,$m))$writes[]=['operation'=>strtoupper($m[1]),'table'=>$m[2]];});
$input=app(App\Services\Reporting\ManagementReports::class)->parameters($actor,['company_ids'=>[1],'environment'=>'Production','currency'=>'IDR','cutoff'=>'2026-12-12','period_start'=>'2026-12-01','sla_hours'=>48,'ar_control'=>null,'ap_control'=>null]);$input['source_id']=2;
$t=microtime(true);$out=['at_utc'=>gmdate('c'),'scope'=>'Current retained local company1/source2/Production-labelled cutoff2026-12-12; canonical engines versus prepared display'];
try{
 $service=app(App\Services\Reporting\DashboardDisplayProjection::class);$cache=$service->read('financial',$actor,$input);
 if($cache['status']!=='READY')throw new DomainException('DISPLAY_NOT_READY');
 $version=app(App\Services\Reporting\DashboardDisplayVersion::class)->read('financial',$input);
 $clock=Carbon\CarbonImmutable::parse($cache['data']['analysis']['captured_at'],'UTC');Carbon\CarbonImmutable::setTestNow($clock);Carbon\Carbon::setTestNow($clock);
 $analysis=app(App\Services\Reporting\ManagementReports::class)->calculate($actor,$input);
 $expected=['analysis'=>$analysis,'dashboard'=>app(App\Support\OperationalDashboard::class)->build($actor,$analysis,$input,true)];
 $after=app(App\Services\Reporting\DashboardDisplayVersion::class)->read('financial',$input);
 $hash=fn($value)=>app(App\Services\Reconciliation\MatchingEvidence::class)->hash($value);
 $out+=['canonical_seconds'=>microtime(true)-$t,'version_stable'=>hash_equals($version,$after),'display_hash'=>$hash($cache['data']),'canonical_hash'=>$hash($expected),'equal'=>$hash($cache['data'])===$hash($expected),'peak_bytes'=>memory_get_peak_usage(true),'writes'=>$writes,'non_audit_writes'=>array_values(array_filter($writes,fn($w)=>!in_array($w['table'],['audit_events','audit_streams'],true)))];
 if(!$out['equal'])foreach(['analysis','dashboard'] as $part){$out['differences'][$part]=[];foreach(array_unique(array_merge(array_keys($cache['data'][$part]),array_keys($expected[$part]))) as $key)if($hash([$cache['data'][$part][$key]??null])!==$hash([$expected[$part][$key]??null]))$out['differences'][$part][]=$key;}
}catch(Throwable $e){$out['failed']=['class'=>get_class($e),'reason'=>$e instanceof DomainException?$e->getMessage():null];}
finally{Carbon\CarbonImmutable::setTestNow();Carbon\Carbon::setTestNow();}
Illuminate\Support\Facades\Http::assertNothingSent();file_put_contents(__DIR__.'/../docs/evidence/dashboard-performance/2026-12-13/canonical-comparison.json',json_encode($out,JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR));echo json_encode($out).PHP_EOL;if(isset($out['failed'])||!($out['equal']??false)||!($out['version_stable']??false))exit(1);
