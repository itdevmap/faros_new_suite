<?php

/** Local authorized read diagnostics; no login/session reuse or finance command. */
require __DIR__.'/../faros-app/vendor/autoload.php';
$app = require __DIR__.'/../faros-app/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
if (PHP_SAPI !== 'cli' || ! $app->environment('local') || config('database.connections.mysql.database') !== 'faros_phase01_local') {
    exit(2);
}
use Illuminate\Support\Facades\DB;

Illuminate\Support\Facades\Http::preventStrayRequests();
$actor = App\Models\User::findOrFail(4);
Illuminate\Support\Facades\Auth::setUser($actor);
view()->share('errors', new Illuminate\Support\ViewErrorBag);
$ids = app(App\Services\Closing\ClosingAccess::class)->companies($actor, 'cash-flow');
$query = ['tab' => 'cash-flow', 'company_ids' => $ids, 'currency' => 'IDR', 'start_month' => '2026-06', 'end_month' => '2026-10'];
$request = Illuminate\Http\Request::create(rtrim(config('app.url'), '/').'/closing', 'GET', $query);
$request->setUserResolver(fn () => $actor);
$request->setLaravelSession(app('session.store'));
$route = app('router')->getRoutes()->match($request);
$route->bind($request);
$request->setRouteResolver(fn () => $route);
$request->attributes->set('faros.context', ['mode' => 'operational', 'company_id' => null, 'source_id' => null, 'environment' => 'Production', 'revision' => 'CLI_READ_DIAGNOSTIC']);
$request->attributes->set('faros.scope_financial', true);
$app->instance('request', $request);
$before = DB::table('jobs')->where('payload', 'like', '%WarmClosingDisplay%')->pluck('id')->all();
$started = microtime(true);
$response = app(App\Http\Controllers\ClosingController::class)->index($request);
$state = $response->getOriginalContent()->getData();
$html = $response->getContent();
$seconds = microtime(true) - $started;
$after = DB::table('jobs')->where('payload', 'like', '%WarmClosingDisplay%')->pluck('id')->all();
$private = storage_path('app/private/closing-readiness');
if (! is_dir($private)) {
    mkdir($private, 0700, true);
}
$html = preg_replace('/(<meta name="csrf-token" content=")[^"]*/', '$1REDACTED', $html);
$html = preg_replace('/(<input[^>]*name="(?:_token|_source_revision)"[^>]*value=")[^"]*/', '$1REDACTED', $html);
file_put_contents($private.'/cash-flow-october-actual.html', $html);
$report = ['at' => gmdate('c'), 'provenance' => 'Local authorized CLI actor4 real current source metadata and actual Blade; not a browser login or official SAP report.',
    'http_status' => $response->status(), 'display_status' => $state['display']['status'], 'prerequisites_incomplete' => $state['display']['prerequisites_incomplete'] ?? false,
    'seconds_with_render_and_view_audit' => $seconds, 'scope_companies' => $ids, 'environment' => 'Production', 'month' => '2026-10',
    'issues' => $state['report']['issues'], 'cf_ready' => $state['report']['cfReady'], 'net_cash' => $state['report']['netCash'],
    'new_closing_jobs' => array_values(array_diff($after, $before)), 'sap_http' => 0, 'finance_command' => false,
    'preparing_visible' => str_contains($html, 'data-closing-preparing>'), 'issue_list_expanded' => str_contains($html, '<details open><summary>Kebutuhan data per SBU'),
    'worker' => app(App\Services\ManagedWorkerSupervisor::class)->state('display')];
file_put_contents(__DIR__.'/../docs/evidence/closing/2026-12-17/readiness/actual-readiness.json', json_encode($report, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));
echo json_encode($report, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
exit($report['display_status'] === 'READY' && $report['prerequisites_incomplete'] && ! $report['new_closing_jobs'] ? 0 : 3);
