<?php
// Read-only aggregate inspection; never prints native partner codes/names or bank descriptions.
if(PHP_SAPI!=='cli')exit(2);
require __DIR__.'/../faros-app/vendor/autoload.php';$app=require __DIR__.'/../faros-app/bootstrap/app.php';$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
use Illuminate\Support\Facades\DB;
try{
 if(!app()->environment('local')||DB::connection()->getDatabaseName()!=='faros_phase01_local')exit(2);
 DB::statement('SET SESSION TRANSACTION READ ONLY');
 $out=DB::transaction(function(){
  $out=['observed_at_wib'=>now('Asia/Jakarta')->toIso8601String(),'source_id'=>2,'candidate_summary'=>[]];
  $ids=App\Models\BankMatchCurrent::where('sap_data_source_id',2)->pluck('bank_match_result_id')->filter();
  foreach(App\Models\BankMatchCandidate::whereIn('bank_match_result_id',$ids)->lazyById(100) as $candidate){
   $p=$candidate->payload;$type=$p['document_type'];$s=&$out['candidate_summary'][$type];$s['total']=($s['total']??0)+1;$s['with_partner']=($s['with_partner']??0)+(!empty($p['business_partner'])?1:0);$s['relationship_proven']=($s['relationship_proven']??0)+(!empty($p['relationship_proven'])?1:0);
   foreach($p['hard_constraints']??[] as $reason=>$passes)if(!$passes)$s['failed_constraints'][$reason]=($s['failed_constraints'][$reason]??0)+1;
   unset($s);
  }
  if(($GLOBALS['argv'][1]??'')==='source'){
   $s=App\Models\SapSnapshot::where('sap_data_source_id',2)->orderByDesc('captured_at')->firstOrFail();$e=app(App\Services\Reconciliation\SnapshotEvidence::class)->readBank($s->id,3,'2026-12-10');
   foreach(['IncomingPayments','VendorPayments','Invoices','PurchaseInvoices'] as $family){
    $counts=['total'=>0,'with_code'=>0,'with_name'=>0,'doc_types'=>[]];
    foreach($e['objects'][$family]??[] as $d){$counts['total']++;$counts['with_code']+=!empty($d['CardCode'])?1:0;$counts['with_name']+=!empty($d['CardName'])?1:0;$type=$d['DocType']??'not_captured';$counts['doc_types'][$type]=($counts['doc_types'][$type]??0)+1;}
    $out['source_fields'][$family]=$counts;
   }
   $out['snapshot_id']=$s->id;
  }
  foreach(['bank_allocations','reconciliation_cases','reconciliation_snapshots','bank_allocation_reservations','bank_matching_runs','sap_snapshots','sap_sync_runs'] as $t)$out['counts'][$t]=DB::table($t)->count();
  return $out;
 });echo json_encode($out,JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR).PHP_EOL;
}catch(Throwable $e){echo json_encode(['error'=>get_class($e),'reason'=>$e instanceof DomainException?$e->getMessage():null]).PHP_EOL;exit(1);}
