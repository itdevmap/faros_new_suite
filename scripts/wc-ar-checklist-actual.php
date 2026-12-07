<?php
/** Local retained data read, outer transaction rolled back. Never submits a real proposal. */
if (PHP_SAPI !== 'cli') { exit(1); }
$root = dirname(__DIR__);
require $root.'/faros-app/vendor/autoload.php';
$app = require $root.'/faros-app/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
$db = config('database.connections.mysql');
if (! $app->environment('local') || $app->configurationIsCached() || $db['host'] !== '127.0.0.1' || (int) $db['port'] !== 3307 || $db['database'] !== 'faros_phase01_local') { throw new RuntimeException('EXACT_LOCAL_REQUIRED'); }
Illuminate\Support\Facades\Http::preventStrayRequests();
$tables = ['cash_workflows', 'cash_snapshots', 'cash_plan_lines', 'cash_reports', 'bank_allocations', 'reconciliation_cases', 'reconciliation_snapshots', 'ar_analysis_runs', 'ap_analysis_runs', 'sap_snapshots'];
$before = []; foreach ($tables as $t) { $before[$t] = Illuminate\Support\Facades\DB::table($t)->count(); }
Illuminate\Support\Facades\DB::beginTransaction();
try {
    $actor = App\Models\User::findOrFail(4);
    $start = microtime(true);
    $data = app(App\Services\WorkingCapital\ArReceiptPlanning::class)->read($actor, 1);
    $portfolio = App\Models\ArAnalysisRun::findOrFail($data['run_id'])->payload['portfolio'];
    $positive = array_filter($portfolio, fn ($p) => ($p['open'] ?? null) !== null && App\Support\Decimal::cmp($p['open'], '0') > 0 && $p['state'] !== 'CANCELED');
    $out = ['status' => 'PASS', 'at' => gmdate('c'), 'basis' => 'Current retained SMA Testing evidence; read only, no live SAP or actual financial submission',
        'seconds' => round(microtime(true) - $start, 3), 'run_id' => $data['run_id'], 'snapshot_id' => $data['snapshot_id'],
        'source_cutoff' => $data['source_cutoff'], 'week_start' => $data['week_start'], 'week_end' => $data['week_end'],
        'eligible_invoices' => $data['rows']->total(), 'first_page' => count($data['items']),
        'eligible_native_outstanding' => App\Support\Decimal::sum(array_column($positive, 'open')), 'can_submit_for_tested_actor' => $data['can_submit'],
        'selected' => count($data['selected']), 'existing_submissions_for_account' => $data['history']->total()];
} finally { Illuminate\Support\Facades\DB::rollBack(); }
$after = []; foreach ($tables as $t) { $after[$t] = Illuminate\Support\Facades\DB::table($t)->count(); }
if ($before !== $after) { throw new RuntimeException('FINANCE_COUNTS_CHANGED'); }
$out['finance_before'] = $before; $out['finance_after'] = $after;
$out['migrations'] = Illuminate\Support\Facades\DB::table('migrations')->count();
file_put_contents($root.'/docs/evidence/wc-ar-checklist/2026-11-22/actual.json', json_encode($out, JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR));
echo json_encode($out, JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR).PHP_EOL;
