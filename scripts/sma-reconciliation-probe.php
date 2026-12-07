<?php
// Read-only local SMA Testing readiness; no financial/SAP mutations.
if (PHP_SAPI !== 'cli') {exit(2);}
require dirname(__DIR__).'/faros-app/vendor/autoload.php';
$app=require dirname(__DIR__).'/faros-app/bootstrap/app.php';$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
if(Illuminate\Support\Facades\DB::connection()->getDatabaseName()!=='faros_phase01_local'){exit(2);}
use App\Services\Reconciliation\SnapshotEvidence;
$s=App\Models\SapSnapshot::where('sap_data_source_id',1)->where('company_id',1)->where('environment','Testing')->orderByDesc('period_end')->firstOrFail();
$mode=$argv[1]??'bank';$t=microtime(true);$out=['mode'=>$mode,'snapshot_id'=>$s->id,'period'=>[$s->period_start,$s->period_end],'cutoff'=>'2026-10-31','memory_limit'=>ini_get('memory_limit')];
try{
 if($mode==='bank'){
  $e=app(SnapshotEvidence::class)->readFinancial($s->id,['JournalEntries','ChartOfAccounts'],'2026-10-31');$engine=app(App\Services\Reconciliation\BankReconciliation::class);$a=$engine->account(1,$e);$lines=$engine->lines($e,$a,'2026-10-31');
  $out['gl_lines']=count($lines);$out['gl_october_lines']=count(array_filter($lines,fn($l)=>$l['date']>='2026-10-01'));$tx=App\Models\BankTransaction::where('bank_account_id',1)->orderBy('transaction_date')->firstOrFail();$engine->bank($tx,'2026-10-31');$out['statement_evidence']='valid';$out['bank_transactions']=App\Models\BankTransaction::where('bank_account_id',1)->count();$out['same_direction_candidates']=count(array_filter($lines,fn($l)=>App\Support\Decimal::cmp($l['signed'],'0')===App\Support\Decimal::cmp(App\Support\Decimal::sub($tx->credit_amount,$tx->debit_amount),'0')));
  $best=null;$score=-1;
  foreach($lines as $line){if(App\Support\Decimal::cmp($line['signed'],'0')===App\Support\Decimal::cmp(App\Support\Decimal::sub($tx->credit_amount,$tx->debit_amount),'0')){$sc=$engine->confidence($tx,$line)['score'];if($sc>$score){$best=$line;$score=$sc;}}}
  if($best){$amount=App\Support\Decimal::abs(App\Support\Decimal::sub($tx->credit_amount,$tx->debit_amount));if(App\Support\Decimal::cmp($amount,$best['amount'])>0){$amount=$best['amount'];}$key=$best['key'];unset($e,$lines,$best);$draft=$engine->prepare(1,$s->id,'2026-10-31',['allocations'=>[['bank_transaction_id'=>$tx->id,'gl_key'=>$key,'amount'=>$amount]]]);$out['draft_preparation']='valid_read_only';$out['candidate_confidence']=$score;unset($draft);}
 }else{
  $engine=app($mode==='ar'?App\Services\Reconciliation\ArReconciliation::class:App\Services\Reconciliation\ApReconciliation::class);$e=app(SnapshotEvidence::class)->readFinancial($s->id,$engine->requiredObjects(),'2026-10-31');$object=$mode==='ar'?'Invoices':'PurchaseInvoices';$controls=[];
  foreach($e['objects'][$object] as $d){if(!empty($d['ControlAccount'])&&($d['DocCurrency']??null)==='IDR'){$controls[$d['ControlAccount']]=true;}}
  $out['control_count']=count($controls);$out['snapshot_documents']=count($e['objects'][$object]);unset($e);$out['analyses']=[];
  foreach(array_keys($controls) as $control){try{$r=$engine->prepare($s->id,'2026-10-31','IDR',(string)$control);$reasons=[];foreach($r['rows'] as $row){foreach($row['reasons'] as $reason){$reasons[$reason]=($reasons[$reason]??0)+1;}}$out['analyses'][]=['documents'=>$r['summary']['documents'],'unknown'=>$r['summary']['unknown'],'settled_evidenced'=>$r['summary']['settled_evidenced'],'payments'=>count($r['payments']),'result'=>$r['result'],'reason_counts'=>$reasons,'history_complete'=>$r['gl']['history_complete']];unset($r);}catch(DomainException $e){$out['analyses'][]=['error_code'=>$e->getMessage()];}}
 }
 $out['status']='read_completed';
}catch(Throwable $e){$out['status']='blocked';$out['error_code']=$e instanceof DomainException?$e->getMessage():get_class($e);}
$out['peak_bytes']=memory_get_peak_usage(true);$out['elapsed_seconds']=round(microtime(true)-$t,3);echo json_encode($out,JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR).PHP_EOL;
