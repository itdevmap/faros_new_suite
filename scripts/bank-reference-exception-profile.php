<?php
/** Local actual view profiling. No HTTP authentication/session bypass or finance/provider mutation. */
if (PHP_SAPI !== 'cli') { exit(1); }
require __DIR__.'/faros-v2-vpn-runtime.php';
$actor=App\Models\User::findOrFail(4);app(App\Services\AccessControl::class)->authorize($actor,'bank.match.view',1);
Illuminate\Support\Facades\Auth::setUser($actor);
$controller=App\Http\Controllers\BankReconciliationController::class;
$txs=App\Models\BankTransaction::where('bank_account_id',1)->orderBy('transaction_date')->orderBy('id')->limit(6)->pluck('id');
$snapshot=App\Models\SapSnapshot::where('sap_data_source_id',1)->orderByDesc('period_end')->orderByDesc('captured_at')->firstOrFail();
$out=['captured_at_utc'=>gmdate('c'),'scope'=>'Local actual SMA Testing, complete controller plus Blade rendering under existing authorized CLI actor. Not an HTTP/browser latency claim. View audit only, no finance/provider mutation.','snapshot_id'=>$snapshot->id,'cutoff'=>$snapshot->period_end,'samples'=>[]];
$queries=0;$ms=0;$payloadReads=0;Illuminate\Support\Facades\DB::listen(function($q)use(&$queries,&$ms,&$payloadReads){$queries++;$ms+=$q->time;if(str_contains($q->sql,'sap_snapshot_rows')&&(str_contains($q->sql,'payload')||str_contains($q->sql,'select *'))){$payloadReads++;}});
foreach($txs as $position=>$id){
 $r=Illuminate\Http\Request::create('/workspace/bank','GET',['mode'=>'operational','tab'=>'Matching','legacy'=>1,'account_id'=>1,'snapshot_id'=>$snapshot->id,'cutoff'=>$snapshot->period_end,'bank_transaction_id'=>$id]);$r->setUserResolver(fn()=>$actor);$r->setLaravelSession(app('session')->driver());app()->instance('request',$r);app('url')->setRequest($r);app('view')->share('errors',new Illuminate\Support\ViewErrorBag());
 $queries=0;$ms=0;$payloadReads=0;$start=microtime(true);$view=app($controller)->page($r,config('faros.modules.bank'),'Matching');$data=$view->getData();$html=$view->render();$out['samples'][]=['kind'=>$position===0?'first_sample':'repeat','seconds'=>round(microtime(true)-$start,3),'queries'=>$queries,'sql_ms'=>round($ms,2),'raw_snapshot_query_count'=>$payloadReads,'candidates'=>$data['workbench']['candidates']->total(),'selected_expected'=>$data['selected']?->id===$id,'error_present'=>(bool)$data['error'],'workbench_visible'=>str_contains($html,'data-bank-workbench'),'score_breakdown_visible'=>str_contains($html,'data-score-breakdown'),'reference_exception_visible'=>str_contains($html,'Pengecualian referensi sementara aktif'),'bytes'=>strlen($html)];unset($view,$html,$data);
}
$out['peak_bytes']=memory_get_peak_usage(true);file_put_contents(dirname(__DIR__).'/docs/evidence/bank-reference-exception/2026-11-19/actual-render.json',json_encode($out,JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR));echo json_encode($out,JSON_THROW_ON_ERROR)."\n";
