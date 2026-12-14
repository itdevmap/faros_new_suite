<?php
require __DIR__.'/../faros-app/vendor/autoload.php';$app=require __DIR__.'/../faros-app/bootstrap/app.php';$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
if(PHP_SAPI!=='cli'||!$app->environment('local')||config('database.connections.mysql.database')!=='faros_phase01_local')exit(2);
$out=[];$actor=App\Models\User::findOrFail(4);
foreach([2,3] as $sourceId){
 $run=App\Models\ApAnalysisRun::where('sap_data_source_id',$sourceId)->where('status','completed')->orderByDesc('created_at')->firstOrFail();app(App\Services\AccessControl::class)->authorize($actor,'ap.view',$run->company_id);
 $ctx=app(App\Services\Reconciliation\SnapshotEvidence::class)->publishedContext($run->sap_snapshot_id,app(App\Services\Reconciliation\ApReconciliation::class)->requiredObjects(),$run->cutoff);
 $ids=[];foreach(App\Models\ApDocumentResult::where('ap_analysis_run_id',$run->id)->where('family','PurchaseInvoices')->cursor() as $row){$p=$row->payload;if(($p['portfolio']['open']??null)===null)$ids[]=$p['source_key'];}
 foreach(App\Models\SapSnapshotRow::where('sap_snapshot_id',$run->sap_snapshot_id)->where('object_type','PurchaseInvoices')->whereIn('source_key',$ids)->get() as $row){
  $p=$row->payload;if(!hash_equals($row->version_hash,hash('sha256',json_encode($p,JSON_THROW_ON_ERROR)))||$row->sap_data_source_id!==$sourceId||$row->company_id!==$run->company_id||$row->environment!==$run->environment||$row->company_db!==$run->company_db)throw new RuntimeException('Source namespace/hash changed.');
  $fields=array_intersect_key($p,array_flip(['DocEntry','DocCurrency','DocTotal','PaidToDate','DocTotalFc','PaidToDateFC','DocDueDate','DocumentStatus','Cancelled','CancelStatus','NumberOfInstallments','DownPaymentAmount']));
  $fields['DocumentInstallments']=array_map(fn($l)=>array_intersect_key($l,array_flip(['InstallmentId','DueDate','Total','TotalFC','PaidToDate','PaidToDateFC'])),$p['DocumentInstallments']??[]);
  $out[]=['source_id'=>$sourceId,'fields'=>$fields];
 }
}
file_put_contents(__DIR__.'/../docs/evidence/ar-ap-reading/2026-12-13/native-unknown-probe.json',json_encode($out,JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR));echo json_encode($out).PHP_EOL;
