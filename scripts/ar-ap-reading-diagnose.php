<?php
require __DIR__.'/../faros-app/vendor/autoload.php';
$app=require __DIR__.'/../faros-app/bootstrap/app.php';$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
if(PHP_SAPI!=='cli'||!$app->environment('local')||config('database.connections.mysql.database')!=='faros_phase01_local')exit(2);
Illuminate\Support\Facades\Http::preventStrayRequests();
$actor=App\Models\User::findOrFail(4);$out=[];
foreach([2,3] as $sourceId){
 $source=App\Models\SapDataSource::findOrFail($sourceId);
 $scope=['source_id'=>$sourceId,'company_id'=>$source->company_id,'environment'=>$source->environment,'source_version'=>$source->version,'local_currency'=>config('sap.local_currencies.'.$sourceId)];
 foreach(['ar','ap'] as $module){
  app(App\Services\AccessControl::class)->authorize($actor,$module.'.view',$source->company_id);
  $model=$module==='ar'?App\Models\ArAnalysisRun::class:App\Models\ApAnalysisRun::class;
  $analysis=app($module==='ar'?App\Services\Reconciliation\ArAnalysis::class:App\Services\Reconciliation\ApAnalysis::class);
  $run=$model::where('sap_data_source_id',$sourceId)->where('status','completed')->orderByDesc('created_at')->first();
  $report=['run'=>null];
  if($run){
   try{$analysis->verify($actor,$run,false);$valid=true;}catch(DomainException $e){$valid=$e->getMessage();}
   $report['run']=['id'=>$run->id,'cutoff'=>$run->cutoff,'currency'=>$run->currency_code,'snapshot_id'=>$run->sap_snapshot_id,'source_version'=>$run->source_version,'integrity'=>$valid];
   $rows=($module==='ar'?App\Models\ArDocumentResult::query():App\Models\ApDocumentResult::query())->where($module.'_analysis_run_id',$run->id)->get();
   foreach($rows as $row){$p=$analysis->document($row);$family=$p['family'];$r=&$report['rows'][$family];$r['total']=($r['total']??0)+1;foreach(['matching_status','sap_status','evidence_status'] as $field){$r[$field][$p[$field]]=($r[$field][$p[$field]]??0)+1;}foreach($p['reasons'] as $reason){$r['reasons'][$reason]=($r['reasons'][$reason]??0)+1;}foreach(['document_total','open_amount','due_date'] as $field){if($p[$field]===null)$r['null'][$field]=($r['null'][$field]??0)+1;}if(isset($p['portfolio'])){foreach($p['portfolio']['reasons'] as $reason){$r['portfolio_reasons'][$reason]=($r['portfolio_reasons'][$reason]??0)+1;}$state=$p['portfolio']['state'];$r['portfolio_states'][$state]=($r['portfolio_states'][$state]??0)+1;}unset($r);}
   unset($rows);
  }
  $snap=App\Models\SapSnapshot::where('sap_data_source_id',$sourceId)->orderByDesc('period_end')->orderByDesc('captured_at')->first();
  if($snap){try{
   $e=app(App\Services\Reconciliation\SnapshotEvidence::class)->readDocuments($snap->id,$module,$snap->period_end);
   $report['source']=['snapshot_id'=>$snap->id,'cutoff'=>$snap->period_end,'captured_at'=>(string)$snap->captured_at];
   $family=$module==='ar'?'Invoices':'PurchaseInvoices';
   foreach($e['objects'][$family] as $doc){
    $r=&$report['source'];$r['total']=($r['total']??0)+1;
    foreach(['DocCurrency','Cancelled','CancelStatus','DocumentStatus','NumberOfInstallments'] as $field){$value=(string)($doc[$field]??'<missing>');$r['values'][$field][$value]=($r['values'][$field][$value]??0)+1;}
    foreach(['DocTotal','DocTotalFc','PaidToDate','PaidToDateFC','DocDueDate','ControlAccount','UpdateDate','DocumentInstallments','DownPaymentsToDraw'] as $field){$value=!array_key_exists($field,$doc)?'missing':($doc[$field]===null?'null':((is_array($doc[$field])&&$doc[$field]===[])?'empty_array':'present'));$r['fields'][$field][$value]=($r['fields'][$field][$value]??0)+1;}unset($r);
   }
   unset($e);
  }catch(DomainException $e){$report['source_error']=$e->getMessage();}}
  $scope[$module]=$report;
 }
 $out[]=$scope;
}
Illuminate\Support\Facades\Http::assertNothingSent();
$dir=__DIR__.'/../docs/evidence/ar-ap-reading/2026-12-13';file_put_contents($dir.'/diagnosis-before.json',json_encode($out,JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR));
echo "Retained AR/AP aggregate diagnostics saved; no customer names or raw source payload emitted.\n";
