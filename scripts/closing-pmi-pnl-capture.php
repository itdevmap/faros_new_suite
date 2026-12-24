<?php
/** Actual prepared controller read, using existing worker. No SAP HTTP or financial action. */
require __DIR__.'/../faros-app/vendor/autoload.php';
$app = require __DIR__.'/../faros-app/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
if (PHP_SAPI !== 'cli' || ! $app->environment('local') || ! in_array(count($argv), [2, 3], true)
    || isset($argv[2]) && $argv[2] !== 'ready') { exit(2); }
$label = isset($argv[2]) ? '-ready' : '';
Illuminate\Support\Facades\Http::preventStrayRequests();
$actor = App\Models\User::findOrFail($argv[1]);
$company = App\Models\Company::where('company_code', 'PMI')->where('is_active', true)->sole();
$source = App\Models\SapDataSource::where('company_id', $company->id)->where('environment', 'Production')->where('is_active', true)->sole();
app(App\Services\Closing\ClosingAccess::class)->authorize($actor, 'profit-loss', [$company->id]);
Illuminate\Support\Facades\Auth::setUser($actor);
view()->share('errors', new Illuminate\Support\ViewErrorBag);
$context = app(App\Services\GlobalSourceContext::class)->select($actor, 'sap:'.$source->id, null);
$r = Illuminate\Http\Request::create('http://127.0.0.1:8871/closing', 'GET', ['tab' => 'profit-loss', 'end_month' => '2026-11', 'company_ids' => [$company->id], 'currency' => 'IDR']);
$r->setUserResolver(fn () => $actor);
$r->setLaravelSession(app('session.store'));
$route = app('router')->getRoutes()->match($r); $route->bind($r); $r->setRouteResolver(fn () => $route);
$r->attributes->set('faros.context', $context); $r->attributes->set('faros.scope_financial', true); $app->instance('request', $r);
$dir = __DIR__.'/../docs/evidence/closing/2026-12-23/pmi-pnl-01';
if (file_exists($dir.'/controller'.$label.'.json')) { exit(3); }
$start = microtime(true); $observations = [];
do {
    $response = app(App\Http\Controllers\ClosingController::class)->index($r);
    $state = $response->getOriginalContent()->getData();
    $observations[] = ['seconds' => round(microtime(true)-$start, 3), 'status' => $state['display']['status'], 'code' => $state['display']['code'] ?? null];
    echo json_encode(end($observations)).PHP_EOL;
    if ($state['display']['status'] !== 'PREPARING' || microtime(true)-$start > 240) { break; }
    sleep(10);
} while (true);
$html = preg_replace('/(<meta name="csrf-token" content=")[^"]*/', '$1REDACTED', $response->getContent());
$html = preg_replace('/(<input[^>]*name="(?:_token|_source_revision)"[^>]*value=")[^"]*/', '$1REDACTED', $html);
$private = 'closing-pmi-pnl-20261223/report'.$label.'.html';
Illuminate\Support\Facades\Storage::disk('local')->put($private, $html);
$out = ['at' => gmdate('c'), 'observations' => $observations, 'status' => $state['display']['status'],
    'pl_ready' => $state['report']['plReady'], 'activity_accounts' => count($state['report']['plActivity'] ?? []),
    'private_html' => $private, 'html_sha256' => hash('sha256', $html), 'scope' => ['company_id' => $company->id, 'source_id' => $source->id, 'environment' => $source->environment],
    'financial_writes' => 0, 'sap_http_requests_from_observer' => 0, 'authenticated_http_browser' => false];
file_put_contents($dir.'/controller'.$label.'.json', json_encode($out, JSON_PRETTY_PRINT|JSON_UNESCAPED_SLASHES), LOCK_EX);
echo json_encode($out, JSON_PRETTY_PRINT|JSON_UNESCAPED_SLASHES).PHP_EOL;
