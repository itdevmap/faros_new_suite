<?php
/** SELECT-only local retained evidence; absolutely no SAP transport or finance mutation. */
if (PHP_SAPI !== 'cli') exit(1);
$root=dirname(__DIR__);require $root.'/faros-app/vendor/autoload.php';$app=require $root.'/faros-app/bootstrap/app.php';$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
try {
    $db=config('database.connections.mysql');
    if (!$app->environment('local') || $app->configurationIsCached() || $db['host']!=='127.0.0.1' || (int)$db['port']!==3307 || $db['database']!=='faros_phase01_local') throw new DomainException('EXACT_LOCAL_REQUIRED');
    Illuminate\Support\Facades\Http::preventStrayRequests();
    $actor=App\Models\User::findOrFail(4);app(App\Services\AccessControl::class)->authorize($actor,'working_capital.view',1);
    $tables=['companies','bank_accounts','sap_data_sources','sap_snapshots','approved_statement_snapshots','bank_transactions','bank_allocations','reconciliation_cases','reconciliation_snapshots','ar_analysis_runs','ap_analysis_runs','cash_workflows','cash_snapshots','cash_reports','cash_plan_lines'];
    $before=[];foreach($tables as $table)$before[$table]=Illuminate\Support\Facades\DB::table($table)->count();
    $results=[];
    foreach(['2026-11-15','2026-10-31'] as $cutoff){$start=microtime(true);$r=app(App\Services\WorkingCapital\CashConsolidation::class)->read($actor,['cutoff'=>$cutoff,'environment'=>'Testing']);$results[]=['cutoff'=>$cutoff,'seconds'=>round(microtime(true)-$start,3),'result'=>$r];}
    $after=[];foreach($tables as $table)$after[$table]=Illuminate\Support\Facades\DB::table($table)->count();
    if($before!==$after)throw new DomainException('READ_FINANCE_CHANGED');
    $out=['status'=>'PASS','at'=>gmdate('c'),'basis'=>'Local retained Testing bank evidence, not SAP live or business UAT','finance_before'=>$before,'finance_after'=>$after,'results'=>$results];
    file_put_contents($root.'/docs/evidence/wc-consolidation/2026-11-22/actual.json',json_encode($out,JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR));
    echo json_encode(['status'=>'PASS','migrations'=>Illuminate\Support\Facades\DB::table('migrations')->count(),'results'=>array_map(fn($r)=>['cutoff'=>$r['cutoff'],'seconds'=>$r['seconds'],'companies'=>count($r['result']['companies']),'totals'=>$r['result']['totals']],$results)]).PHP_EOL;
}catch(Throwable $e){echo json_encode(['status'=>'BLOCKED','class'=>get_class($e),'file'=>basename($e->getFile()),'line'=>$e->getLine(),'reason'=>$e instanceof DomainException&&preg_match('/^[A-Z0-9_]+$/D',$e->getMessage())?$e->getMessage():'REDACTED']).PHP_EOL;exit(1);}
