<?php
/** Authorized local actual display proof. No login impersonation, SAP HTTP or finance action. */
require __DIR__.'/../faros-app/vendor/autoload.php';
$app = require __DIR__.'/../faros-app/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
if (PHP_SAPI !== 'cli' || ! $app->environment('local') || count($argv) !== 3) { exit(2); }
$actor = App\Models\User::findOrFail($argv[1]); $s = App\Models\SapDataSource::findOrFail($argv[2]);
app(App\Services\Closing\ClosingAccess::class)->authorize($actor, 'cash-flow', [$s->company_id], true);
Illuminate\Support\Facades\Http::preventStrayRequests();
Illuminate\Support\Facades\Auth::setUser($actor);
app(App\Services\Reconciliation\DisplayRuntime::class)->prepareCapacity();
view()->share('errors', new Illuminate\Support\ViewErrorBag);
$month = '2026-10';
$input = ['tab' => 'cash-flow', 'start_month' => $month, 'end_month' => $month, 'start' => $month.'-01', 'end' => $month.'-31',
    'company_ids' => [$s->company_id], 'currency' => app(App\Services\Closing\ClosingFactStore::class)->currency($s), 'coa' => [], 'trend_mode' => 'consolidated', 'interval' => 'monthly'];
$scope = ['ids' => [$s->company_id], 'environment' => $s->environment, 'source_id' => null];
$service = app(App\Services\Closing\ClosingDisplay::class); $started = microtime(true); $attempts = [];
for ($i = 0; $i < 2; $i++) {
    $version = $service->version($actor, $input, $scope, 'report', []);
    $result = $service->read($actor, $input, $scope, 'report', [], true, $version);
    $attempts[] = $result['status'];
    if ($result['status'] !== 'SUPERSEDED') { break; }
}
$out = ['at' => gmdate('c'), 'provenance' => 'Authorized CLI actual local read/display; not a browser login or official report match.',
    'source_id' => $s->id, 'company_db' => $s->company_db, 'environment' => $s->environment, 'month' => $month, 'attempts' => $attempts,
    'prepare_seconds' => microtime(true) - $started, 'display_status' => $result['status'], 'code' => $result['code'] ?? null, 'sap_http' => 0];
if ($result['status'] === 'READY') {
    $report = $result['value'];
    $out['report'] = array_intersect_key($report, array_flip(['cfReady', 'netCash', 'opening', 'closing', 'unallocated_journals', 'cfClassificationComplete']));
    $filter = ['target' => 'group:unallocated', 'period' => $month, 'page' => 1];
    $version = $service->version($actor, $input, $scope, 'detail', $filter);
    $detail = $service->read($actor, $input, $scope, 'detail', $filter, true, $version);
    $out['detail_status'] = $detail['status'];
    if ($detail['status'] === 'READY') {
        $out['detail'] = array_intersect_key($detail['value'], array_flip(['report_total', 'filtered_total', 'page_total', 'count', 'page', 'per_page']));
    }
    $request = Illuminate\Http\Request::create(rtrim(config('app.url'), '/').'/closing', 'GET', array_intersect_key($input, array_flip(['tab', 'start_month', 'end_month', 'company_ids', 'currency', 'coa', 'trend_mode', 'interval'])));
    $request->setUserResolver(fn () => $actor); $request->setLaravelSession(app('session.store'));
    $route = app('router')->getRoutes()->match($request); $route->bind($request); $request->setRouteResolver(fn () => $route);
    $request->attributes->set('faros.context', ['mode' => 'operational', 'company_id' => null, 'source_id' => null, 'environment' => $s->environment, 'revision' => 'CLI_CLOSING_READ_PROBE']);
    $request->attributes->set('faros.scope_financial', true); $app->instance('request', $request);
    $started = microtime(true); $response = app(App\Http\Controllers\ClosingController::class)->index($request);
    $state = $response->getOriginalContent()->getData(); $html = $response->getContent();
    $out['controller'] = ['http_status' => $response->status(), 'display_status' => $state['display']['status'], 'render_seconds' => microtime(true) - $started,
        'unallocated_present' => str_contains($html, 'Unallocated Cash Flow'), 'preparing_present' => str_contains($html, 'data-closing-preparing>')];
}
echo json_encode($out, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
