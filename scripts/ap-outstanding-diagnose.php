<?php
if(PHP_SAPI!=='cli')exit(1);$root=dirname(__DIR__);require $root.'/faros-app/vendor/autoload.php';$app=require $root.'/faros-app/bootstrap/app.php';$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
$dir=$root.'/docs/evidence/ap-outstanding/2026-11-22';
try{
 $c=config('database.connections.mysql');if(!$app->environment('local')||$c['host']!=='127.0.0.1'||(int)$c['port']!==3307||$c['database']!=='faros_phase01_local')throw new DomainException('EXACT_LOCAL_REQUIRED');
 $actor=App\Models\User::findOrFail(4);app(App\Services\AccessControl::class)->authorize($actor,'ap.view',1);
 $s=App\Models\SapSnapshot::findOrFail('a34a0cf2-8453-4c0a-b5e9-405a15e29026');$e=app(App\Services\Reconciliation\SnapshotEvidence::class)->readFinancial($s->id,['PurchaseInvoices'],'2026-11-18');
 $out=['at'=>gmdate('c'),'snapshot_id'=>$s->id,'captured_at'=>(string)$s->captured_at,'migrations'=>Illuminate\Support\Facades\DB::table('migrations')->count(),'jobs'=>Illuminate\Support\Facades\DB::table('jobs')->selectRaw('queue,count(*) as count,sum(reserved_at is not null) as reserved')->groupBy('queue')->get()->all(),'groups'=>[],'dp_rows'=>[]];
 foreach(['reconciliation_cases','reconciliation_snapshots','bank_allocations','ar_allocation_claims','ar_settlements','ar_exception_tasks','cash_plan_lines','ap_settlements','ap_allocation_claims','ap_exception_tasks'] as $t)$out['finance'][$t]=Illuminate\Support\Facades\DB::table($t)->count();
 foreach(['user_company_access','user_roles','role_permissions'] as $t)$out['security'][$t]=hash('sha256',json_encode(Illuminate\Support\Facades\DB::table($t)->orderByRaw('1,2')->get()->all()));
 foreach(App\Models\SapSnapshotRow::where('sap_snapshot_id',$s->id)->where('object_type','PurchaseInvoices')->lazyById(20) as $row){
  $p=$row->payload;if(!hash_equals($row->version_hash,hash('sha256',json_encode($p,JSON_THROW_ON_ERROR))))throw new DomainException('RAW_ROW_INTEGRITY');
  if(($p['DocCurrency']??null)!=='IDR')continue;$dp=app(App\Services\Reconciliation\DocumentExposure::class)->hasDrawnAdvance($p);$g=$dp?'drawn_dp':'no_dp';$out['groups'][$g]=($out['groups'][$g]??0)+1;
  if(!$dp)continue;$safe=['key_hash'=>substr(hash('sha256',(string)$p['DocEntry']),0,12)];
  foreach($p as $k=>$v){if(preg_match('/^(DocTotal|Paid|DownPayment|TotalDiscount|VatSum|WTApplied|DocumentStatus|CancelStatus|Cancelled|DocCurrency|NumberOfInstallments|DocDueDate)/',$k)&&!is_array($v))$safe[$k]=$v;}
  $safe['draws']=array_map(fn($d)=>array_intersect_key($d,array_flip(['AmountToDraw','AmountToDrawFC','AmountToDrawSC','GrossAmountToDraw','GrossAmountToDrawFC','GrossAmountToDrawSC','Tax','TaxFC','TaxSC','DownPaymentType'])), $p['DownPaymentsToDraw']??[]);
  $safe['installments']=array_map(fn($d)=>array_intersect_key($d,array_flip(['InstallmentId','DueDate','Total','TotalFC','PaidToDate','PaidToDateFC'])), $p['DocumentInstallments']??[]);
  $safe['additional_amount_field_names']=array_values(array_filter(array_keys($p),fn($k)=>preg_match('/Balance|Down|Paid|Gross|Net|Vat|Tax|Withhold/i',$k)));
  $out['dp_rows'][]=$safe;
 }
 file_put_contents($dir.'/diagnosis.json',json_encode($out,JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR));echo json_encode(['status'=>'PASS','groups'=>$out['groups'],'dp_rows'=>count($out['dp_rows']),'jobs'=>$out['jobs'],'migrations'=>$out['migrations'],'first_rows'=>array_slice($out['dp_rows'],0,3)],JSON_THROW_ON_ERROR).PHP_EOL;
}catch(Throwable $e){echo json_encode(['status'=>'BLOCKED','class'=>get_class($e),'line'=>$e->getLine(),'code'=>$e instanceof DomainException?$e->getMessage():'REDACTED']).PHP_EOL;exit(1);}
