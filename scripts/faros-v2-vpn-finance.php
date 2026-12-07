<?php
/** Diagnostics only: authenticated snapshot analysis and source history counts, no finance mutation. */
if(PHP_SAPI!=='cli'){exit(1);}$root=dirname(__DIR__);require $root.'/faros-app/vendor/autoload.php';$app=require $root.'/faros-app/bootstrap/app.php';$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
$out=['captured_at_utc'=>gmdate('c'),'business_http_writes'=>0,'financial_approvals'=>0,'controls'=>[],'history'=>[]];$start=microtime(true);
try{
 if(!$app->environment('local')||config('database.connections.mysql.database')!=='faros_phase01_local'||config('database.connections.mysql.host')!=='127.0.0.1'){throw new DomainException('EXACT_LOCAL_TARGET_REQUIRED');}
 $actor=App\Models\User::findOrFail(4);$s=App\Models\SapDataSource::findOrFail(1);if($s->environment!=='Testing'){throw new DomainException('EXACT_TESTING_SOURCE_REQUIRED');}
 app(App\Services\AccessControl::class)->authorize($actor,'sap.sync.execute',$s->company_id);
 $capture=json_decode(file_get_contents($root.'/docs/faros-v2/evidence/vpn-continuation/live-sync.json'),true,flags:JSON_THROW_ON_ERROR);
 $e=app(App\Services\Reconciliation\SnapshotEvidence::class)->readFinancial($capture['snapshot_id'],['Invoices','PurchaseInvoices','JournalEntries','ChartOfAccounts'],'2026-10-31');
 $out['snapshot_id']=$e['snapshot']->id;$out['period']=[$e['snapshot']->period_start,$e['snapshot']->period_end];
 foreach(['ar'=>'Invoices','ap'=>'PurchaseInvoices'] as $module=>$object){
  $controls=[];foreach($e['objects'][$object] as $doc){if(($doc['DocCurrency']??null)==='IDR'&&isset($doc['ControlAccount'])){$controls[$doc['ControlAccount']]=true;}}
  foreach(array_keys($controls) as $control){
   try{
    $a=app(App\Services\Reconciliation\ReconciliationWorkflow::class)->documentEngine($module)->previewVerified($e,'2026-10-31','IDR',$control);$reasons=[];foreach($a['rows'] as $row){foreach(array_unique($row['reasons']) as $reason){$reasons[$reason]=($reasons[$reason]??0)+1;}}ksort($reasons);
    $out['controls'][]=['module'=>$module,'control_account'=>$control,'documents'=>$a['summary']['documents'],'unknown'=>$a['summary']['unknown'],'settled_evidenced'=>$a['summary']['settled_evidenced'],'history_complete'=>$a['gl']['history_complete'],'result'=>$a['result'],'reason_counts'=>$reasons,'drawn_downpayment_quarantined'=>count(array_filter($a['rows'],fn($r)=>($r['exposure_basis']??null)==='UNVERIFIED_DRAWN_DOWNPAYMENT'))];
   }catch(DomainException $x){$out['controls'][]=['module'=>$module,'control_account'=>$control,'result'=>'BLOCKED','reason_code'=>preg_match('/^[A-Z0-9_]+$/D',$x->getMessage())?$x->getMessage():'FINANCIAL_EVIDENCE_REFUSED'];}
  }
 }unset($e,$a);
 app(App\Services\Sap\SapClient::class)->session($s,function($client)use($s,&$out){
  foreach(config('sap.objects') as $object=>$map){if(!$map['date']||$object==='InternalReconciliations'){continue;}
   try{
    $q=['$select'=>$map['key'].','.$map['date'],'$top'=>1,'$count'=>'true','$orderby'=>$map['date'].' asc,'.$map['key'].' asc','$filter'=>$map['date']." le '2026-10-31'"];
    $d=App\Support\DecimalJson::decode($client->send($s,'GET',$object,$q)->body());$count=$d['@odata.count']??$d['odata.count']??null;
    $out['history'][$object]=['source_reported_count_asof_2026_10_31'=>is_int($count)?$count:null,'count_proven'=>false,'count_scope'=>'Unverified provider aggregate; not a completeness proof. Journal count conflicts with October extraction, requires independent investigation.','earliest_document_date'=>isset($d['value'][0][$map['date']])?substr($d['value'][0][$map['date']],0,10):null,'history_imported'=>false];
   }catch(DomainException $x){$out['history'][$object]=['reason_code'=>preg_match('/^[A-Z0-9_]+$/D',$x->getMessage())?$x->getMessage():'SOURCE_HISTORY_REFUSED'];}
  }
 });
 app(App\Services\AuditTrailService::class)->append('sap','source.history_inspected','sap_data_source',$s->id,$actor->id,$s->company_id,after:['source_id'=>$s->id,'version'=>$s->version,'counts'=>['controls'=>count($out['controls']),'objects'=>count($out['history'])]]);
}catch(Throwable $x){$out['failure']=['class'=>get_class($x),'reason_code'=>$x instanceof DomainException&&preg_match('/^[A-Z0-9_]+$/D',$x->getMessage())?$x->getMessage():'FINANCIAL_DIAGNOSTIC_REFUSED','file'=>basename($x->getFile()),'line'=>$x->getLine()];}
$out['seconds']=round(microtime(true)-$start,3);$out['peak_bytes']=memory_get_peak_usage(true);file_put_contents($root.'/docs/faros-v2/evidence/vpn-continuation/finance-readiness.json',json_encode($out,JSON_PRETTY_PRINT|JSON_UNESCAPED_SLASHES|JSON_THROW_ON_ERROR)."\n");echo json_encode(['controls'=>count($out['controls']),'history'=>$out['history'],'failure'=>$out['failure']??null,'seconds'=>$out['seconds'],'peak_bytes'=>$out['peak_bytes']],JSON_THROW_ON_ERROR)."\n";
