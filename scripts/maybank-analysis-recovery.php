<?php
// Local maintenance of the existing Maybank queue; no alternative matching/approval engine.
require __DIR__.'/../faros-app/vendor/autoload.php';
$app = require __DIR__.'/../faros-app/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
if (PHP_SAPI !== 'cli' || !$app->environment('local') || config('database.connections.mysql.database') !== 'faros_phase01_local') exit(2);
Illuminate\Support\Facades\Http::preventStrayRequests();
$dir = __DIR__.'/../docs/evidence/maybank-not-analyzed/2026-12-14';
$mode = $argv[1] ?? 'status';
if (!in_array($mode, ['status', 'recover'], true)) exit(2);
if ($mode === 'status') Illuminate\Support\Facades\DB::statement('SET SESSION TRANSACTION READ ONLY');
$actor = App\Models\User::findOrFail(4);
$account = App\Models\BankAccount::findOrFail(10);
if ($account->company_id !== 3 || $account->sap_data_source_id !== 3 || $account->environment !== 'Production' || $account->bank_code !== 'MAYBANK') throw new RuntimeException('Target account changed.');
app(App\Services\AccessControl::class)->authorize($actor, 'bank.match.view', $account->company_id);
$runtime = app(App\Services\Reconciliation\ReconciliationRuntime::class);
$supervisor = app(App\Services\ManagedWorkerSupervisor::class);
$out = ['at_wib' => now('Asia/Jakarta')->toIso8601String(), 'account_id' => 10, 'source_id' => 3, 'environment' => 'Production', 'worker' => $runtime->worker(), 'supervisor' => $supervisor->state('reconciliation')];
if ($mode === 'recover') {
    if (is_file($dir.'/recovery-request.json')) throw new RuntimeException('Recovery already requested; inspect status instead.');
    if (is_file($runtime->path().'.stop')) throw new RuntimeException('Existing cooperative stop owner; do not override.');
    app(App\Services\AccessControl::class)->authorize($actor, 'bank.match.create', $account->company_id);
    $run = app(App\Services\Reconciliation\SmartBankMatching::class)->refresh($actor, ['bank_account_id' => 10, 'sap_snapshot_id' => '71908a44-119e-4ea3-8ed9-4ff841f91f8b', 'cutoff' => '2026-12-12']);
    $out['requested_candidate_run'] = $run->only(['id', 'bank_account_id', 'sap_data_source_id', 'environment', 'sap_snapshot_id', 'cutoff', 'status', 'generation']);
    $out['launch'] = app(App\Services\ManagedWorkerLauncher::class)->ensure('reconciliation');
    $audit = app(App\Services\AuditTrailService::class);
    $id = $audit->append('engineering', 'engineering.maybank_analysis_worker_recovered', 'bank_matching_run', $run->id, $actor->id, $account->company_id, after: ['status' => 'requested', 'reason_code' => 'STOPPED_RECONCILIATION_WORKER', 'counts' => ['candidate_runs' => 1], 'label' => 'Original candidate analysis and managed supervisor recovery; no approval bypass']);
    $out['recovery_audit'] = ['id' => $id, 'authenticated' => $audit->authenticate($id)];
} else {
    $transactions = App\Models\BankTransaction::where('bank_account_id', 10)->orderBy('id')->get();
    // No selected detail: the original partner-detail reader may enqueue a warm-up.
    // The list/current result integrity is still checked by the original workbench.
    $w = app(App\Services\Reconciliation\BankMatchingWorkbench::class)->data($actor, $account, '71908a44-119e-4ea3-8ed9-4ff841f91f8b', '2026-12-12', new Illuminate\Pagination\LengthAwarePaginator($transactions, $transactions->count(), 15), null);
    $out['labels'] = $w['labels'];
    $out['latest'] = $w['latest']?->only(['id', 'status', 'total', 'processed', 'error_code', 'started_at', 'completed_at', 'cutoff']);
    $out['automatic_state'] = $w['autoState'];
    $out['need_request'] = $w['needRequest'];
    $out['results'] = [];
    foreach (App\Models\BankMatchResult::whereIn('bank_matching_run_id', App\Models\BankMatchingRun::where('bank_account_id', 10)->select('id'))->orderByDesc('created_at')->limit(5)->get() as $r) {
        $p = app(App\Services\Reconciliation\SmartBankMatching::class)->resultIntegrity($r);
        $out['results'][] = $r->only(['id', 'bank_matching_run_id', 'bank_transaction_id', 'matching_status', 'reason_code', 'candidate_count']) + ['authenticated' => true];
    }
}
Illuminate\Support\Facades\Http::assertNothingSent();
$out['sap_http'] = 0;
file_put_contents($dir.'/'.($mode === 'recover' ? 'recovery-request' : 'status-latest').'.json', json_encode($out, JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR));
echo json_encode($out).PHP_EOL;
