<?php
/** SELECT-only policy/runtime snapshot; this UI task never configures finance or starts jobs. */
if (PHP_SAPI !== 'cli') { exit(1); }
require __DIR__.'/faros-v2-vpn-runtime.php';
$actor=App\Models\User::findOrFail(4);app(App\Services\AccessControl::class)->authorize($actor,'bank.match.view',1);
$auto=app(App\Services\Reconciliation\BankMatchingAutomation::class);$policy=$auto->policy();
$out=['captured_at_utc'=>gmdate('c'),'scope'=>'Existing local SMA Testing; SELECT-only policy/source/finance/queue/worker inspection',
    'policy'=>['event_id'=>$policy['event']->id,'authenticated'=>app(App\Services\AuditTrailService::class)->authenticate($policy['event']->id),'definition'=>$policy['definition']],
    'reference_exception'=>app(App\Services\Reconciliation\BankReferenceException::class)->current(),
    'states'=>App\Models\BankMatchCurrent::where('sap_data_source_id',1)->get()->groupBy('matching_status')->map->count()->all(),
    'financial_counts'=>['cases'=>App\Models\ReconciliationCase::where('sap_data_source_id',1)->count(),'allocations'=>App\Models\BankAllocation::where('sap_data_source_id',1)->count(),'approved_snapshots'=>App\Models\ReconciliationSnapshot::where('sap_data_source_id',1)->count()],
    'jobs'=>Illuminate\Support\Facades\DB::table('jobs')->whereIn('queue',['bank_matching','reconciliation_batches'])->selectRaw('queue,count(*) as total')->groupBy('queue')->get()->all(),
    'reconciliation_worker'=>app(App\Services\Reconciliation\ReconciliationRuntime::class)->worker(),
    'intake_worker'=>app(App\Services\Intake\IntakeRuntime::class)->worker()];
file_put_contents(dirname(__DIR__).'/docs/evidence/bank-summary/2026-11-19/runtime.json',json_encode($out,JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR));
echo json_encode($out,JSON_THROW_ON_ERROR)."\n";
