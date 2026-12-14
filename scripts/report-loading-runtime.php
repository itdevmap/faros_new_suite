<?php
require __DIR__.'/../faros-app/vendor/autoload.php';$app=require __DIR__.'/../faros-app/bootstrap/app.php';$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
if(PHP_SAPI!=='cli'||!app()->environment('local')||config('database.connections.mysql.database')!=='faros_phase01_local')exit(2);
use Illuminate\Support\Facades\{DB,Http};
use App\Services\Reporting\{ReportCenter,ReportDisplayProjection,DashboardDisplayVersion};
Http::preventStrayRequests();$mode=$argv[1]??'status';$source=(int)($argv[2]??2);$company=match($source){2=>1,3=>3,default=>throw new DomainException('PROFILE_SOURCE')};$actor=App\Models\User::findOrFail(4);$kind='bank';
$input=['company_ids'=>[$company],'source_id'=>$source,'environment'=>'Production','currency'=>'IDR','cutoff'=>'2026-12-10','period_end'=>'2026-12-10','period_start'=>'2026-12-01','sla_hours'=>48,'ar_control'=>null,'ap_control'=>null,'bank_account_id'=>null,'card_code'=>null,'status'=>null];
$out=['mode'=>$mode,'source_id'=>$source,'at_utc'=>gmdate('c')];$start=microtime(true);
try{
 if($mode==='stop'){$path=app(App\Services\Reconciliation\ReconciliationRuntime::class)->path();file_put_contents($path.'.stop',gmdate('c'));$out['cooperative_stop_requested']=true;}
 elseif($mode==='ensure'){$out['worker']=app(App\Services\ManagedWorkerLauncher::class)->ensure('reconciliation');}
 elseif(in_array($mode,['prepare','status','compare','verify'],true)){
  $writes=[];DB::listen(function($q)use(&$writes){if(preg_match('/^\s*(INSERT\s+INTO|UPDATE|DELETE\s+FROM|REPLACE\s+INTO)\s+`?([a-z_]+)/i',$q->sql,$m))$writes[]=['operation'=>strtoupper($m[1]),'table'=>$m[2]];});
  $value=app(ReportDisplayProjection::class)->read($kind,$actor,$input,in_array($mode,['prepare','verify'],true));$out['status']=$value['status'];$out['scope']=$value['scope']??null;$out['prepared_at']=$value['prepared_at'];
  if(in_array($mode,['compare','verify'],true)){
   if($value['status']!=='READY')throw new DomainException('DISPLAY_NOT_READY');
   $probeCode=file_get_contents(__DIR__.'/../faros-app/app/Services/Reporting/DashboardDisplayVersion.php');$probeCode=str_replace(['<?php','class DashboardDisplayVersion',"private array \$columns = [];","return hash('sha256', json_encode(\$parts, JSON_THROW_ON_ERROR));"],['','class ReportVersionProbe',"public array \$parts = []; private array \$columns = [];","\$this->parts=\$parts;return hash('sha256', json_encode(\$parts, JSON_THROW_ON_ERROR));"],$probeCode);eval($probeCode);$probe=new App\Services\Reporting\ReportVersionProbe;$version=$probe->read('financial',$input);$partsBefore=$probe->parts;
   $clock=Carbon\CarbonImmutable::parse($value['data']['captured_at'],'UTC');Carbon\CarbonImmutable::setTestNow($clock);Carbon\Carbon::setTestNow($clock);
   $expected=app(ReportCenter::class)->calculate($actor,$kind,$input);$hash=fn($v)=>app(App\Services\Reconciliation\MatchingEvidence::class)->hash($v);
   $out['display_hash']=$hash($value['data']);$out['canonical_hash']=$hash($expected);$out['equal']=$out['display_hash']===$out['canonical_hash'];$out['version_stable']=$version===$probe->read('financial',$input);if(!$out['version_stable'])foreach(array_unique(array_merge(array_keys($partsBefore),array_keys($probe->parts))) as $key){if($hash([$partsBefore[$key]??null])!==$hash([$probe->parts[$key]??null]))$out['changed_dependency_groups'][]=$key;}
   $out['non_audit_writes']=array_values(array_filter($writes,fn($w)=>!in_array($w['table'],['audit_events','audit_streams'],true)));
  }
 }
}catch(Throwable $e){$out['failed']=['class'=>get_class($e),'file'=>basename($e->getFile()),'line'=>$e->getLine(),'reason'=>$e instanceof DomainException?$e->getMessage():null];}
finally{Carbon\CarbonImmutable::setTestNow();Carbon\Carbon::setTestNow();}
$out['seconds']=microtime(true)-$start;$out['peak_bytes']=memory_get_peak_usage(true);Http::assertNothingSent();file_put_contents(__DIR__.'/../docs/evidence/report-loading/2026-12-13/'.$mode.'-source'.$source.'.json',json_encode($out,JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR));echo json_encode($out).PHP_EOL;
if(isset($out['failed'])||in_array($mode,['compare','verify'],true)&&(!($out['equal']??false)||!($out['version_stable']??false)))exit(1);
