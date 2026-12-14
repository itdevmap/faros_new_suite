<?php
// Aggregate local diagnosis only. No source credentials, partner data or SAP requests.
if (PHP_SAPI !== 'cli') { exit(2); }
require __DIR__.'/../faros-app/vendor/autoload.php';
$app = require __DIR__.'/../faros-app/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
use Illuminate\Support\Facades\DB;
try {
    if (!app()->environment('local') || DB::connection()->getDatabaseName() !== 'faros_phase01_local' || app()->configurationIsCached()) { throw new DomainException('EXACT_LOCAL_REQUIRED'); }
    $source = App\Models\SapDataSource::findOrFail(2);
    if ($source->company_id !== 1 || $source->environment !== 'Production' || $source->company_db !== 'SMA') { throw new DomainException('EXACT_SOURCE_REQUIRED'); }
    $out = ['at'=>gmdate('c'),'source_id'=>2,'environment'=>'Production','company_db'=>'SMA','local_currency'=>config('sap.local_currencies.2')];
    foreach (['ar','ap'] as $m) {
        $out[$m.'_runs'] = DB::table($m.'_analysis_runs')->where('sap_data_source_id',2)->get(['id','sap_snapshot_id','cutoff','currency_code','status','reason_code']);
    }
    $snap = App\Models\SapSnapshot::where('sap_data_source_id',2)->orderByDesc('captured_at')->firstOrFail();
    $out['snapshot'] = $snap->only(['id','period_start','period_end','captured_at']);
    if (($argv[1]??null)==='profile') {
        $scopes=['ar'=>new App\Services\Reconciliation\DocumentEvidenceScope('ar'),'ap'=>new App\Services\Reconciliation\DocumentEvidenceScope('ap')];
        $query=App\Models\SapSnapshotRow::where('sap_snapshot_id',$snap->id)->forceIndex('sap_rows_snapshot_object_id');
        foreach(App\Models\SapSyncRun::findOrFail($snap->sap_sync_run_id)->object_types as $family) { if($family==='JournalEntries') { continue; } foreach((clone $query)->where('object_type',$family)->lazyById(100) as $row) { foreach($scopes as $scope) { if(in_array($row->object_type,$scope->families(),true)) { $scope->identify($row->payload,$family); } } } }
        foreach(App\Models\SapSyncRun::findOrFail($snap->sap_sync_run_id)->object_types as $family) { foreach((clone $query)->where('object_type',$family)->lazyById(100) as $row) { $p=$row->payload;$v=app(App\Services\Reconciliation\FinancialEvidenceProjection::class)->row($row->object_type,$p);$bytes=strlen(json_encode($v,JSON_THROW_ON_ERROR));
            foreach($scopes as $m=>$scope) { if(in_array($row->object_type,$scope->families(),true)&&($row->object_type!=='JournalEntries'||$scope->keepJournal($p))) { $out['profile'][$m][$row->object_type]['bytes']=($out['profile'][$m][$row->object_type]['bytes']??0)+$bytes;$out['profile'][$m][$row->object_type]['records']=($out['profile'][$m][$row->object_type]['records']??0)+1; } }
        }
        }
        echo json_encode($out,JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR).PHP_EOL;exit;
    }
    $out['source_objects'] = DB::table('sap_snapshot_rows')->where('sap_snapshot_id',$snap->id)->selectRaw('object_type,COUNT(*) AS record_count')->groupBy('object_type')->get();
    $out['statements'] = DB::table('approved_statement_snapshots')->whereIn('bank_account_id',App\Models\BankAccount::where('sap_data_source_id',2)->select('id'))->get(['bank_account_id','period_start','period_end']);
    $out['bank_states'] = DB::table('bank_match_current')->where('sap_data_source_id',2)->selectRaw('matching_status,workflow_status,COUNT(*) AS transactions')->groupBy('matching_status','workflow_status')->get();
    foreach (['reconciliation_cases','reconciliation_snapshots','bank_allocations','bank_transactions','sap_snapshots','sap_sync_runs','ar_analysis_runs','ap_analysis_runs','ar_allocation_claims','ap_allocation_claims','ar_settlements','ap_settlements','cash_plan_lines'] as $t) { $out['counts'][$t] = DB::table($t)->count(); }
    foreach (['user_company_access'=>['user_id','company_id'],'user_roles'=>['user_id','role_id'],'role_permissions'=>['role_id','permission_id'],'bank_allocations'=>['id'],'reconciliation_cases'=>['id'],'reconciliation_snapshots'=>['id'],'bank_transactions'=>['id'],'sap_snapshots'=>['id'],'sap_data_sources'=>['id'],'bank_accounts'=>['id']] as $t=>$columns) {
        $q=DB::table($t); foreach($columns as $c) { $q->orderBy($c); }
        $h=hash_init('sha256');foreach($q->cursor() as $r) { hash_update($h,json_encode($r,JSON_THROW_ON_ERROR)); }$out['fingerprints'][$t]=hash_final($h);
    }
    if (in_array($argv[1]??null,['financial','scoped'],true)) {
        foreach (['ar'=>App\Services\Reconciliation\ArReconciliation::class,'ap'=>App\Services\Reconciliation\ApReconciliation::class] as $m=>$class) {
            try { $e=($argv[1]==='scoped')?app(App\Services\Reconciliation\SnapshotEvidence::class)->readDocuments($snap->id,$m,$snap->period_end):app(App\Services\Reconciliation\SnapshotEvidence::class)->readFinancial($snap->id,app($class)->requiredObjects(),$snap->period_end); $out[$m.'_reader']=['success'=>true,'objects'=>array_map('count',$e['objects']),'projection'=>$e['document_projection']??null];unset($e); }
            catch (DomainException $e) { $out[$m.'_reader']=['success'=>false,'reason'=>$e->getMessage()]; }
        }
    }
    echo json_encode($out,JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR).PHP_EOL;
} catch (Throwable $e) {
    echo json_encode(['failed'=>true,'class'=>get_class($e),'line'=>$e->getLine(),'caller_line'=>$e->getTrace()[0]['line']??null,'sql_state'=>$e instanceof Illuminate\Database\QueryException?$e->errorInfo[0]:null,'driver_code'=>$e instanceof Illuminate\Database\QueryException?$e->errorInfo[1]:null,'reason'=>$e instanceof DomainException?$e->getMessage():null],JSON_THROW_ON_ERROR).PHP_EOL;exit(1);
}
