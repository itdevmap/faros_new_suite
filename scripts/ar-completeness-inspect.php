<?php
/** Aggregate-only authenticated source diagnostics. No business mutation or PII output. */
if (PHP_SAPI !== 'cli') exit(1);
$root=dirname(__DIR__);require $root.'/faros-app/vendor/autoload.php';$app=require $root.'/faros-app/bootstrap/app.php';$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
$dir=$root.'/docs/evidence/ar-completeness/2026-11-22';if(!is_dir($dir))mkdir($dir,0777,true);
try {
 $c=config('database.connections.mysql');if(!$app->environment('local')||$app->configurationIsCached()||$c['host']!=='127.0.0.1'||(int)$c['port']!==3307||$c['database']!=='faros_phase01_local')throw new DomainException('EXACT_LOCAL_REQUIRED');
 $actor=App\Models\User::findOrFail(4);$source=App\Models\SapDataSource::findOrFail(1);app(App\Services\AccessControl::class)->authorize($actor,'ar.view',1);
 $e=app(App\Services\Reconciliation\SnapshotEvidence::class)->readFinancial('fa3c6228-42d5-45a1-968b-478916f8c382',app(App\Services\Reconciliation\ArReconciliation::class)->requiredObjects(),'2026-11-18');
 $out=['at'=>gmdate('c'),'source_id'=>1,'coverage'=>$e['coverage'],'objects'=>array_map('count',$e['objects']),'payment_shapes'=>[],'missing_invoice_links'=>0,'target_types'=>[],'journal_keys'=>[],'finance_counts'=>[]];$invoices=array_fill_keys(array_map('strval',array_column($e['objects']['Invoices'],'DocEntry')),true);$journals=[];
 foreach($e['objects']['JournalEntries'] as $j)$journals[($j['OriginalJournal']??'missing').':'.($j['Original']??'missing')][]=$j;
 foreach($e['objects']['IncomingPayments'] as $p){$js=$journals['ttReceipt:'.$p['DocEntry']]??[];$shape='cancel:'.($p['Cancelled']??'missing').';journal:'.count($js).';accounts:'.(isset($p['PaymentAccounts'])?count($p['PaymentAccounts']):'missing').';storno:'.(count($js)===1?($js[0]['UseAutoStorno']??'missing'):'n/a');$out['payment_shapes'][$shape]=($out['payment_shapes'][$shape]??0)+1;
 foreach($p['PaymentInvoices']??[] as $l){$type=(string)($l['InvoiceType']??'missing');$out['target_types'][$type]=($out['target_types'][$type]??0)+1;if(in_array($type,['13','it_Invoice'],true)&&!isset($invoices[(string)($l['DocEntry']??'')]))$out['missing_invoice_links']++;}}
 foreach(['reconciliation_cases','reconciliation_snapshots','bank_allocations','ar_allocation_claims','ar_settlements','ar_exception_tasks','cash_plan_lines'] as $t)$out['finance_counts'][$t]=Illuminate\Support\Facades\DB::table($t)->count();
 $out['status']='PASS';file_put_contents($dir.'/source-diagnostics.json',json_encode($out,JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR));echo json_encode($out,JSON_THROW_ON_ERROR).PHP_EOL;
}catch(Throwable $ex){echo json_encode(['status'=>'BLOCKED','reason'=>$ex instanceof DomainException&&preg_match('/^[A-Z0-9_]+$/D',$ex->getMessage())?$ex->getMessage():'AR_INSPECTION_FAILED','line'=>$ex->getLine()]).PHP_EOL;exit(1);}
