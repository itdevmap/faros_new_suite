<?php

// Authorized CLI read/render profiling. No business writes or external HTTP.
if (PHP_SAPI !== 'cli') { exit(2); }
require __DIR__.'/../faros-app/vendor/autoload.php';
$app = require __DIR__.'/../faros-app/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
if (realpath(base_path()) !== realpath(__DIR__.'/../faros-app')) { exit(2); }
Illuminate\Support\Facades\Http::preventStrayRequests();
$actor = App\Models\User::orderBy('id')->get()->first(fn ($user) => app(App\Services\AccessControl::class)->companyIds($user, 'bank.match.view'));
if (!$actor) { throw new RuntimeException('NO_AUTHORIZED_BANK_VIEWER'); }
Illuminate\Support\Facades\Auth::setUser($actor);
$account = App\Models\BankAccount::where('environment', config('faros.data_partition'))->where('is_active', true)
    ->whereIn('id', App\Models\BankTransaction::select('bank_account_id'))->orderBy('id')->first();
if (!$account) { $account = App\Models\BankAccount::findOrFail(1); }
app(App\Services\AccessControl::class)->authorize($actor, 'bank.match.view', $account->company_id);
$snapshot = App\Models\SapSnapshot::where('company_id', $account->company_id)
    ->where('sap_data_source_id', $account->sap_data_source_id)->where('environment', $account->environment)
    ->withRequiredObjects(['JournalEntries', 'ChartOfAccounts'])->inPublicationOrder()->firstOrFail();
$queries = $sqlMs = 0;
$byTable = [];
Illuminate\Support\Facades\DB::listen(function ($q) use (&$queries, &$sqlMs, &$byTable) {
    $queries++; $sqlMs += $q->time;
    preg_match('/\bfrom\s+[`"]?([a-z_]+)/i', $q->sql, $m);
    $table = $m[1] ?? 'other';
    $byTable[$table]['count'] = ($byTable[$table]['count'] ?? 0) + 1;
    $byTable[$table]['ms'] = ($byTable[$table]['ms'] ?? 0) + $q->time;
});
$stage = $argv[1] ?? 'before';
if (!preg_match('/^[a-z-]+$/D', $stage)) { exit(2); }
$output = ['provenance' => 'Authorized local CLI controller and Blade, existing actual publication. No network or financial write. View auditing/cache preparation may occur.', 'samples' => []];
foreach (['Bank-to-GL', 'Matching', 'Selisih & Issue'] as $tab) {
    $request = Illuminate\Http\Request::create('/workspace/bank', 'GET', [
        'tab' => $tab, 'mode' => 'operational', 'account_id' => $account->id,
        'snapshot_id' => $snapshot->id, 'cutoff' => $snapshot->period_end,
        'period_start' => $snapshot->period_start, 'period_end' => $snapshot->period_end,
    ]);
    $request->setUserResolver(fn () => $actor);
    $request->setLaravelSession(app('session')->driver());
    app()->instance('request', $request); app('url')->setRequest($request);
    app('view')->share('errors', new Illuminate\Support\ViewErrorBag());
    $queries = $sqlMs = 0; $byTable = []; $start = microtime(true);
    try {
        $view = app(App\Http\Controllers\BankReconciliationController::class)->page($request, config('faros.modules.bank'), $tab);
        $data = $view instanceof Illuminate\View\View ? $view->getData() : [];
        $controller = microtime(true) - $start; $controllerQueries = $queries;
        $html = $view instanceof Illuminate\View\View ? $view->render() : $view->getContent();
        $output['samples'][] = ['tab' => $tab, 'controller_s' => round($controller, 3), 'total_s' => round(microtime(true)-$start, 3),
            'queries' => $queries, 'render_queries' => $queries-$controllerQueries, 'sql_ms' => round($sqlMs,2),
            'tables' => $byTable, 'bytes' => strlen($html), 'ready' => !empty($data['bankGlAnalysis']),
            'error' => !empty($data['error']), 'trace_rows' => count($data['bankGlAnalysis']['trace']['rows'] ?? [])];
    } catch (Throwable $e) {
        $output['samples'][] = ['tab' => $tab, 'seconds' => round(microtime(true)-$start,3), 'exception' => get_class($e), 'file' => basename($e->getFile()), 'line' => $e->getLine(), 'safe_code' => $e instanceof DomainException ? $e->getMessage() : 'WITHHELD'];
    }
}
Illuminate\Support\Facades\Http::assertNothingSent();
$dir = __DIR__.'/../docs/evidence/bank-navigation-speed/2026-12-22';
if (!is_dir($dir)) { mkdir($dir, 0777, true); }
file_put_contents($dir.'/'.$stage.'.json', json_encode($output, JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR));
echo json_encode($output, JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR);

