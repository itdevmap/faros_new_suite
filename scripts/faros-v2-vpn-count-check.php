<?php
/** Bound read-only investigation of a contradictory provider count; no source rows persisted. */
if(PHP_SAPI!=='cli'){exit(1);}$root=dirname(__DIR__);require $root.'/faros-app/vendor/autoload.php';$app=require $root.'/faros-app/bootstrap/app.php';$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
$out=['captured_at_utc'=>gmdate('c'),'business_http_writes'=>0,'probes'=>[]];
try{
 if(!$app->environment('local')||config('database.connections.mysql.database')!=='faros_phase01_local'){throw new DomainException('EXACT_LOCAL_TARGET_REQUIRED');}
 $s=App\Models\SapDataSource::findOrFail(1);$actor=App\Models\User::findOrFail(4);app(App\Services\AccessControl::class)->authorize($actor,'sap.sync.execute',$s->company_id);if($s->environment!=='Testing'){throw new DomainException('EXACT_TESTING_SOURCE_REQUIRED');}
 app(App\Services\Sap\SapClient::class)->session($s,function($c)use($s,&$out){
  foreach(['history_selected'=>['$select'=>'JdtNum,ReferenceDate'],'history_full'=>[],'october_full'=>['$filter'=>"ReferenceDate ge '2026-10-01' and ReferenceDate le '2026-10-31'"],'history_inline'=>['$inlinecount'=>'allpages']] as $name=>$q){
   $query=$q+['$filter'=>"ReferenceDate le '2026-10-31'",'$orderby'=>'ReferenceDate asc,JdtNum asc','$top'=>1];if($name!=='history_inline'){$query['$count']='true';}
   try{$d=App\Support\DecimalJson::decode($c->send($s,'GET','JournalEntries',$query)->body());$out['probes'][$name]=['query'=>$query,'reported_count'=>$d['@odata.count']??$d['odata.count']??null,'returned_rows'=>count($d['value']??[]),'first_date'=>isset($d['value'][0]['ReferenceDate'])?substr($d['value'][0]['ReferenceDate'],0,10):null,'collection_keys'=>array_keys($d),'digest'=>hash('sha256',json_encode($d,JSON_THROW_ON_ERROR))];}catch(DomainException $e){$out['probes'][$name]=['reason_code'=>preg_match('/^[A-Z0-9_]+$/D',$e->getMessage())?$e->getMessage():'PROVIDER_COUNT_REFUSED'];}
  }
 });
}catch(Throwable $e){$out['failure']=['class'=>get_class($e),'file'=>basename($e->getFile()),'line'=>$e->getLine()];}
file_put_contents($root.'/docs/faros-v2/evidence/vpn-continuation/count-investigation.json',json_encode($out,JSON_PRETTY_PRINT|JSON_UNESCAPED_SLASHES|JSON_THROW_ON_ERROR));echo json_encode($out,JSON_THROW_ON_ERROR);
