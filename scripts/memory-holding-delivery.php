<?php
// Exact local target only. No financial mutation or SAP requests.
if (PHP_SAPI !== 'cli') exit(1);
require __DIR__.'/../faros-app/vendor/autoload.php';
$app=require __DIR__.'/../faros-app/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
use Illuminate\Support\Facades\{DB, Schema};
use App\Services\{AccessControl, AuditTrailService};
use App\Services\Sap\SapRuntime;

$c=config('database.connections.mysql');
if (!app()->environment('local') || $app->configurationIsCached() || $c['host']!=='127.0.0.1' || (int)$c['port']!==3307 || $c['database']!=='faros_phase01_local' || $c['username']!=='faros_p01_local' || !empty($c['url'])) throw new DomainException('EXACT_LOCAL_REQUIRED');
$out=__DIR__.'/../docs/evidence/memory-holding/2026-12-12/';
$mode=$argv[1]??'status';
if ($mode==='record') {
    $manifest=file_get_contents($out.'owned-files.json');
    $actor=App\Models\User::findOrFail(1);
    app(AccessControl::class)->authorize($actor,'admin.companies');
    $id=app(AuditTrailService::class)->append('maintenance','maintenance.memory_holding_delivered','delivery','2026-12-12-memory-holding',actorId:$actor->id,
        after:['checksum'=>hash('sha256',$manifest),'changed_fields'=>['managed_sap_worker_memory','explicit_holding_configuration'],'reason_code'=>'USER_REQUESTED_MAINTENANCE']);
    $result=['audit_id'=>$id,'authenticated'=>app(AuditTrailService::class)->authenticate($id),'manifest_sha256'=>hash('sha256',$manifest)];
    file_put_contents($out.'delivery-audit.json',json_encode($result,JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR));
    echo json_encode($result,JSON_THROW_ON_ERROR).PHP_EOL;exit;
}
$holdingSchema=Schema::hasColumn('companies','is_holding');
$state=['timestamp'=>now('UTC')->toIso8601String(),'holding_schema'=>$holdingSchema,
    'company_ids'=>DB::table('companies')->orderBy('id')->pluck('id')->all(),
    'financial_counts'=>[], 'worker'=>app(SapRuntime::class)->worker(),
    'sap_queued'=>DB::table('jobs')->where('queue','sap')->count(),
    'pmi_last_run'=>DB::table('sap_sync_runs')->where('sap_data_source_id',3)->orderByDesc('created_at')->first(['id','status','error_code','completed_at'])];
foreach (['sap_snapshots','cash_workflows','cash_snapshots','reconciliation_cases','bank_transactions'] as $table) $state['financial_counts'][$table]=DB::table($table)->count();
if ($holdingSchema) {
    $state['explicit_designations']=DB::table('companies')->whereNotNull('is_holding')->count();
    $state['effective_holding_ids']=app(App\Services\WorkingCapital\HoldingConfiguration::class)->ids();
}
if (in_array($mode,['before','after'],true)) file_put_contents($out.$mode.'.json',json_encode($state,JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR));
elseif ($mode!=='status') throw new DomainException('MODE_INVALID');
echo json_encode($state,JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR).PHP_EOL;
