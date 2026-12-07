<?php
/** Final local preservation and read-only audit-prefix verification; optional signed delivery event. */
if(PHP_SAPI!=='cli')exit(1);
$root=dirname(__DIR__);require $root.'/faros-app/vendor/autoload.php';$app=require $root.'/faros-app/bootstrap/app.php';$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
try{
    $c=config('database.connections.mysql');if(!$app->environment('local')||$app->configurationIsCached()||$c['host']!=='127.0.0.1'||(int)$c['port']!==3307||$c['database']!=='faros_phase01_local')throw new DomainException('EXACT_LOCAL_REQUIRED');
    $out=$root.'/docs/evidence/wc-consolidation/2026-11-22';$before=json_decode(file_get_contents($out.'/actual.json'),true,flags:JSON_THROW_ON_ERROR)['finance_before'];$after=[];
    foreach($before as $table=>$count)$after[$table]=Illuminate\Support\Facades\DB::table($table)->count();
    if($before!==$after)throw new DomainException('FINANCE_PRESERVATION_MISMATCH');
    $audit=app(App\Services\AuditTrailService::class);$head=Illuminate\Support\Facades\DB::table('audit_streams')->where('id',1)->first();$sequence=0;$previous=str_repeat('0',64);
    foreach(Illuminate\Support\Facades\DB::table('audit_events')->where('sequence','<=',$head->sequence)->orderBy('sequence')->lazyById(1000,'sequence') as $event){if($event->sequence!==++$sequence||$event->prev_hash!==$previous||!$audit->authenticateRecord($event))throw new DomainException('AUDIT_PREFIX_INVALID');$previous=$event->event_hash;}
    if($sequence!==$head->sequence||!hash_equals($previous,$head->head_hash))throw new DomainException('AUDIT_HEAD_INVALID');
    $result=['status'=>'PASS','at'=>gmdate('c'),'finance_before'=>$before,'finance_after'=>$after,'migrations'=>Illuminate\Support\Facades\DB::table('migrations')->count(),'audit_authenticated_prefix'=>$sequence,'audit_method'=>'Read-only captured immutable prefix; no stream lock or unlock of other sessions.'];
    file_put_contents($out.'/preservation.json',json_encode($result,JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR));
    if(in_array('--sign',$argv,true)){
        $tests=json_decode(file_get_contents($out.'/test-results.json'),true,flags:JSON_THROW_ON_ERROR);$browser=json_decode(file_get_contents($out.'/browser/checks.json'),true,flags:JSON_THROW_ON_ERROR);$protected=json_decode(file_get_contents($out.'/protected-after.json'),true,flags:JSON_THROW_ON_ERROR);
        if($tests['status']!=='PASS'||$browser['status']!=='PASS'||$protected['status']!=='PASS')throw new DomainException('DELIVERY_NOT_VERIFIED');
        $hash=hash_file('sha256',$out.'/manifest.json');$id=$audit->append('engineering','engineering.wc_consolidation_delivered','implementation',after:['checksum'=>$hash,'label'=>'User-authorized WC Ringkasan consolidation, local delivery','counts'=>['tests'=>$tests['unique_tests'],'assertions'=>$tests['assertions'],'browser_checks'=>count($browser['checks']),'financial_mutations'=>0,'sap_calls'=>0,'migrations'=>0]]);
        if(!$audit->authenticate($id))throw new DomainException('DELIVERY_SIGNATURE_INVALID');
        $result+=['manifest_sha256'=>$hash,'delivery_audit_id'=>$id,'tests'=>$tests['unique_tests'],'assertions'=>$tests['assertions'],'browser_checks'=>count($browser['checks'])];file_put_contents($out.'/completion.json',json_encode($result,JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR));
    }
    echo json_encode(['status'=>'PASS','migrations'=>$result['migrations'],'audit_prefix'=>$sequence,'delivery_audit_id'=>$result['delivery_audit_id']??null]).PHP_EOL;
}catch(Throwable $e){echo json_encode(['status'=>'BLOCKED','class'=>get_class($e),'file'=>basename($e->getFile()),'line'=>$e->getLine(),'reason'=>$e instanceof DomainException&&preg_match('/^[A-Z0-9_]+$/D',$e->getMessage())?$e->getMessage():'REDACTED']).PHP_EOL;exit(1);}
