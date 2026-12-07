<?php
/** Authorized SELECT-only actual Testing display check; no HTTP authentication bypass. */
if (PHP_SAPI !== 'cli') exit(1);
$root = dirname(__DIR__);
require $root.'/faros-app/vendor/autoload.php';
$app = require $root.'/faros-app/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
try {
    $c = config('database.connections.mysql');
    if (!$app->environment('local') || $app->configurationIsCached() || $c['host'] !== '127.0.0.1'
        || (int)$c['port'] !== 3307 || $c['database'] !== 'faros_phase01_local') throw new DomainException('EXACT_LOCAL_REQUIRED');
    Illuminate\Support\Facades\Http::preventStrayRequests();
    $actor = App\Models\User::findOrFail(4);
    $snapshot = App\Models\SapSnapshot::where('sap_data_source_id', 1)->where('company_id', 1)
        ->where('environment', 'Testing')->orderByDesc('period_end')->orderByDesc('captured_at')->firstOrFail();
    $t = microtime(true);
    $result = app(App\Services\Reconciliation\BankBalanceOverview::class)->read($actor, $snapshot->id, $snapshot->period_end, '2026-10-31');
    $group = $result['groups'][0];
    if ($group['account_count'] !== 2 || $group['bank_known'] !== 1 || $group['bank_total'] !== null
        || $group['bank_subtotal'] !== '64154337.3800' || $group['gl_total'] !== null) throw new DomainException('ACTUAL_EXPECTATION_MISMATCH');
    $out = $root.'/docs/evidence/bank-balances/2026-11-22/available-saldo';
    file_put_contents($out.'/actual.json', json_encode(['status' => 'PASS', 'at' => gmdate('c'),
        'seconds' => round(microtime(true)-$t, 3), 'snapshot_id' => $snapshot->id, 'overview' => $result,
        'scope' => 'Local actual retained Testing evidence; read model, not browser authentication or live SAP'], JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR));
    // A component-only preview, explicitly identified; no session or financial JavaScript exported.
    $html = view('workspace.pages.bank-balance-overview', ['bankBalanceOverview' => $result])->render();
    $html = preg_replace('/<link[^>]+>/', '', $html);
    $css = file_get_contents($root.'/faros-app/public/css/bank-balance-overview.css');
    file_put_contents($out.'/actual-component.html', '<!doctype html><html lang="id"><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Actual SMA — component preview</title><style>body{font:14px Arial;background:#eff9f4;margin:20px}.control-scroll{overflow:auto}table{border-collapse:collapse}th,td{padding:12px;text-align:left;border-bottom:1px solid #d5e9df}thead{background:#e9f6ef}.control-caption{font-size:12px;line-height:1.6;color:#537266}'.$css.'</style><p>Pratinjau komponen dengan data tersimpan SMA Testing · bukan screenshot sesi login</p>'.$html.'</html>');
    echo json_encode(['status' => 'PASS', 'seconds' => round(microtime(true)-$t, 3), 'accounts' => $group['account_count'], 'bank_known' => $group['bank_known'], 'subtotal' => $group['bank_subtotal']]).PHP_EOL;
} catch (Throwable $e) {
    echo json_encode(['status' => 'BLOCKED', 'class' => get_class($e), 'file' => basename($e->getFile()), 'line' => $e->getLine()]).PHP_EOL;
    exit(1);
}
