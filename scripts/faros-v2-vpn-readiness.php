<?php
/** Read-only SAP Testing diagnostics. Never persist or print provider rows/PII/secrets. */
if (PHP_SAPI !== 'cli') { exit(1); }
$root=dirname(__DIR__);require $root.'/faros-app/vendor/autoload.php';$app=require $root.'/faros-app/bootstrap/app.php';$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
$outDir=$root.'/docs/faros-v2/evidence/vpn-continuation';
$out=['captured_at_utc'=>gmdate('c'),'business_http_writes'=>0,'checks'=>[],'objects'=>[]];
function safeFailure(Throwable $e):array {return ['class'=>get_class($e),'reason_code'=>$e instanceof DomainException&&preg_match('/^[A-Z0-9_]+$/D',$e->getMessage())?$e->getMessage():'DIAGNOSTIC_REFUSED','file'=>basename($e->getFile()),'line'=>$e->getLine()];}
function checkStep(string $name,callable $f):void {global $out;try{$out['checks'][$name]=['status'=>'PASS','result'=>$f()];}catch(Throwable $e){$out['checks'][$name]=['status'=>'BLOCKED']+safeFailure($e);}}
try{
 if(!$app->environment('local')||config('database.connections.mysql.host')!=='127.0.0.1'||config('database.connections.mysql.database')!=='faros_phase01_local'){throw new DomainException('EXACT_LOCAL_TARGET_REQUIRED');}
 $actor=App\Models\User::findOrFail(4);$s=App\Models\SapDataSource::findOrFail(1);
 if($s->environment!=='Testing'||!$s->is_active){throw new DomainException('EXACT_TESTING_SOURCE_REQUIRED');}
 app(App\Services\AccessControl::class)->authorize($actor,'sap.sync.execute',$s->company_id);
 $out['namespace']=['company_id'=>$s->company_id,'source_id'=>$s->id,'environment'=>$s->environment,'source_version'=>$s->version];
 $out['migrations']=Illuminate\Support\Facades\DB::table('migrations')->count();
 checkStep('metadata_authenticated',function()use($s){$c=app(App\Services\Sap\SapMetadata::class)->current($s);if(!$c){throw new DomainException('SAP_METADATA_MISSING');}return ['id'=>$c->id,'entities'=>count($c->definitions)];});
 checkStep('connection_test',function()use($s,$actor){app(App\Services\Sap\SapRegistry::class)->test($actor,$s->id);return ['source_version'=>$s->fresh()->version];});
 checkStep('live_source_samples',function()use($s,&$out){
  return app(App\Services\Sap\SapClient::class)->session($s,function($client)use($s,&$out){
   $out['first_journal_date']=$client->firstJournalDate($s);
   foreach(config('sap.objects') as $object=>$map){
    if($object==='InternalReconciliations'){continue;}
    try{
     $q=['$top'=>3,'$orderby'=>$map['key'].' asc'];
     if($map['date']){$q['$filter']=$map['date']." ge '2026-10-01' and ".$map['date']." le '2026-10-31'";}
     $response=$client->send($s,'GET',$object,$q);
     $body=App\Support\DecimalJson::decode($response->body());unset($response);
     if(!isset($body['value'])||!is_array($body['value'])||count($body['value'])>3){throw new DomainException('SAP_SAMPLE_INVALID');}
     $rows=$body['value'];$fields=[];$children=[];
     foreach($rows as $row){foreach($row as $key=>$v){$fields[$key]=($fields[$key]??0)+1;if(is_array($v)&&array_is_list($v)){foreach($v as $child){if(is_array($child)){foreach(array_keys($child) as $k){$children[$key][$k]=($children[$key][$k]??0)+1;}}}}}}
     ksort($fields);foreach($children as &$c){ksort($c);}unset($c);
     $out['objects'][$object]=['status'=>'READ','sample_rows'=>count($rows),'period'=>$map['date']?['2026-10-01','2026-10-31']:null,'field_presence'=>$fields,'child_field_presence'=>$children,'sample_digest'=>hash('sha256',json_encode($rows,JSON_THROW_ON_ERROR)),'completeness_claim'=>false];
    }catch(Throwable $e){$out['objects'][$object]=['status'=>'BLOCKED']+safeFailure($e);}
   }
   $read=count(array_filter($out['objects'],fn($r)=>$r['status']==='READ'));
   if($read!==count($out['objects'])){throw new DomainException('SAP_SAMPLE_PARTIAL');}
   return ['sampled_objects'=>count($out['objects']),'read_objects'=>$read];
  });
 });
 checkStep('integration_configuration',function(){return ['mailboxes'=>App\Models\MailboxConnection::count(),'active_mailboxes'=>App\Models\MailboxConnection::where('is_active',true)->count(),'scanner'=>app(App\Services\Intake\ScannerHealth::class)->check(),'ocr_binary_available'=>is_file(config('parsing.powershell')??''),'ocr_script_available'=>is_file(config('parsing.ocr_script')??'')];});
 app(App\Services\AuditTrailService::class)->append('sap','source.readiness_inspected','sap_data_source',$s->id,$actor->id,$s->company_id,after:['source_id'=>$s->id,'version'=>$s->version,'counts'=>['sampled_objects'=>count($out['objects'])]]);
}catch(Throwable $e){$out['failure']=safeFailure($e);}
file_put_contents($outDir.'/live-readiness.json',json_encode($out,JSON_PRETTY_PRINT|JSON_UNESCAPED_SLASHES|JSON_THROW_ON_ERROR)."\n");
echo json_encode(['checks'=>$out['checks'],'objects'=>array_map(fn($v)=>['status'=>$v['status'],'sample_rows'=>$v['sample_rows']??null],$out['objects']),'failure'=>$out['failure']??null],JSON_THROW_ON_ERROR)."\n";
exit(isset($out['failure'])?1:0);
