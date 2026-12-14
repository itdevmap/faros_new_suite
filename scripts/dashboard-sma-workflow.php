<?php
// User-authorized local analysis of already captured SMA evidence. Never SAP I/O or approval.
if (PHP_SAPI !== 'cli') { exit(2); }
require __DIR__.'/../faros-app/vendor/autoload.php';$app=require __DIR__.'/../faros-app/bootstrap/app.php';$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
use Illuminate\Support\Facades\DB;
try {
    if(!app()->environment('local')||DB::connection()->getDatabaseName()!=='faros_phase01_local'||app()->configurationIsCached()) { throw new DomainException('EXACT_LOCAL_REQUIRED'); }
    $source=App\Models\SapDataSource::findOrFail(2);if($source->company_id!==1||$source->environment!=='Production'||$source->company_db!=='SMA'||!$source->is_active||config('sap.local_currencies.2')!=='IDR') { throw new DomainException('EXACT_SOURCE_REQUIRED'); }
    $policy=app(App\Services\Reconciliation\BankMatchingAutomation::class)->policy();$actor=App\Models\User::findOrFail($policy['definition']['executor_id']);
    foreach(['reports.view','ar.view','ap.view','bank.match.view'] as $right) { app(App\Services\AccessControl::class)->authorize($actor,$right,1); }
    $s=App\Models\SapSnapshot::findOrFail('3841020c-a775-4abe-8b85-5a780a12f9fe');app(App\Services\Reconciliation\SnapshotEvidence::class)->publishedContext($s->id,['Invoices','PurchaseInvoices','JournalEntries','ChartOfAccounts'],'2026-12-12');
    $mode=$argv[1]??'status';$out=['mode'=>$mode,'at'=>gmdate('c'),'source_id'=>2,'cutoff'=>'2026-12-12'];
    if($mode==='request') {
        foreach(['ar'=>App\Services\Reconciliation\ArAutomation::class,'ap'=>App\Services\Reconciliation\ApAutomation::class] as $m=>$class) {
            app(App\Services\AccessControl::class)->authorize($actor,$m.'.reconcile',1);$r=app($class)->ensure($actor,$s,'2026-12-12','IDR');if(!$r) { throw new DomainException('ANALYSIS_NOT_AUTHORIZED'); }$out['requested'][$m]=['id'=>$r->id,'status'=>$r->status];
        }
    } elseif(in_array($mode,['board','verify'],true)) {
        $input=['company_ids'=>[1],'source_id'=>2,'environment'=>'Production','currency'=>'IDR','period_start'=>'2026-12-01','cutoff'=>'2026-12-12','sla_hours'=>48];
        $a=app(App\Services\Reporting\ManagementReports::class)->calculate($actor,$input);$d=app(App\Support\OperationalDashboard::class)->build($actor,$a,$input);
        $out['dashboard']=array_intersect_key($d,array_flip(['bank_difference','bank_difference_evidence','ar','ap','projected','cash_balance','progress','document_portfolio','cash_status']));
        $out['page_meta']=app(App\Support\DashboardPage::class)->operational($d,$input)['meta'];
        if($mode==='verify') {
            foreach(['ar'=>App\Services\Reconciliation\ArWorkspace::class,'ap'=>App\Services\Reconciliation\ApWorkspace::class] as $m=>$class) {
                $w=app($class)->data($actor,['source_id'=>2,'company_id'=>1,'environment'=>'Production','cutoff'=>'2026-12-12','currency'=>'IDR','balance_basis'=>'snapshot'],'Dashboard '.strtoupper($m));
                $p=$d['document_portfolio'][$m];$sum=$w['summary'];$out['matches_modules'][$m]=['known_open'=>$p['known_amount']===$sum['known_open'],'documents'=>$p['documents']===$sum['documents'],'aging'=>$p['aging']===$sum['aging'],'matching'=>$p['done']===$sum['counts']['MATCHED']];
            }
        }
    } elseif($mode!=='status') { throw new DomainException('UNKNOWN_MODE'); }
    foreach(['ar'=>App\Models\ArAnalysisRun::class,'ap'=>App\Models\ApAnalysisRun::class] as $m=>$class) { $out['runs'][$m]=$class::where('sap_data_source_id',2)->where('sap_snapshot_id',$s->id)->where('cutoff','2026-12-12')->get(['id','status','reason_code','currency_code']); }
    foreach(['ar'=>App\Models\ArAnalysisRun::class,'ap'=>App\Models\ApAnalysisRun::class] as $m=>$class) { $r=$class::where('sap_data_source_id',2)->where('sap_snapshot_id',$s->id)->where('cutoff','2026-12-12')->where('status','completed')->first();if($r) { $p=$r->payload;$out['analysis_coverage'][$m]=['object_counts'=>$p['coverage']['source_object_counts'],'control_problem_counts'=>array_count_values($p['summary']['control_problems']),'readiness'=>$p['coverage']['readiness']]; } }
    $out['worker']=app(App\Services\Reconciliation\ReconciliationRuntime::class)->worker();$out['queues']=DB::table('jobs')->selectRaw('queue,COUNT(*) AS pending')->groupBy('queue')->get();
    echo json_encode($out,JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR).PHP_EOL;
} catch(Throwable $e) { echo json_encode(['failed'=>true,'class'=>get_class($e),'reason'=>$e instanceof DomainException?$e->getMessage():null],JSON_THROW_ON_ERROR).PHP_EOL;exit(1); }
