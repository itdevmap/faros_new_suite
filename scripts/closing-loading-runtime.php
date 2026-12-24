<?php

/** Authorized local display reproduction; no SAP reads or browser impersonation. */
require __DIR__.'/../faros-app/vendor/autoload.php';
$app = require __DIR__.'/../faros-app/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
if (PHP_SAPI !== 'cli' || ! $app->environment('local') || count($argv) < 2 || ! preg_match('/^[a-z0-9-]+$/D', $argv[1])) { exit(2); }
$label = $argv[1];
$choice = $argv[3] ?? 'sap:4';
if (! preg_match('/^(?:sap:[1-9][0-9]*|faros:(?:Testing|Production))$/D', $choice)) { exit(2); }
$query = [];
if (isset($argv[2])) {
    if (! preg_match('/^\d{4}-(?:0[1-9]|1[0-2])$/D', $argv[2])) { exit(2); }
    $query = ['start_month' => $argv[2], 'end_month' => $argv[2]];
}
$dir = __DIR__.'/../docs/evidence/closing/2026-12-18/loading-01';
if (is_file($dir.'/'.$label.'.json')) { exit(3); }
$actor = App\Models\User::findOrFail(4);
Illuminate\Support\Facades\Auth::setUser($actor);
Illuminate\Support\Facades\Http::preventStrayRequests();
view()->share('errors', new Illuminate\Support\ViewErrorBag);
$private = 'closing-loading-qa/'.$label;
$context = app(App\Services\GlobalSourceContext::class)->select($actor, $choice, null);
$makeRequest = function (string $path, array $query = []) use ($app, $actor, &$context) {
    $request = Illuminate\Http\Request::create(rtrim(config('app.url'), '/').$path, 'GET', $query);
    $request->setUserResolver(fn () => $actor);
    $request->setLaravelSession(app('session.store'));
    $route = app('router')->getRoutes()->match($request); $route->bind($request); $request->setRouteResolver(fn () => $route);
    $request->attributes->set('faros.context', $context);
    $request->attributes->set('faros.scope_financial', true);
    $app->instance('request', $request);
    return $request;
};
$capture = function ($response, string $name) use ($private) {
    $html = preg_replace('/(<meta name="csrf-token" content=")[^"]*/', '$1REDACTED', $response->getContent());
    $html = preg_replace('/(<input[^>]*name="(?:_token|_source_revision)"[^>]*value=")[^"]*/', '$1REDACTED', $html);
    Illuminate\Support\Facades\Storage::disk('local')->put($private.'/'.$name.'.html', $html);
};
$out = ['at' => gmdate('c'), 'provenance' => 'Actual local actor-authorized controller + existing managed worker; no HTTP browser SLA or official report match.', 'sap_http' => 0, 'steps' => []];
$started = microtime(true);
$response = app(App\Http\Controllers\ClosingController::class)->index($makeRequest('/closing', $query));
$state = $response->getOriginalContent()->getData();
$input = $state['input'];
$out['input'] = $input;
$out['steps'][] = ['stage' => 'initial', 'status' => $state['display']['status'], 'seconds' => microtime(true)-$started];
$capture($response, 'initial');
echo json_encode(end($out['steps'])).PHP_EOL;
for ($n = 0; $n < 80 && $state['display']['status'] === 'PREPARING'; $n++) {
    usleep(500000);
    $poll = app(App\Http\Controllers\ClosingController::class)->status($makeRequest('/closing/status', $input));
    $body = $poll->getData(true);
    if (($body['status'] ?? null) !== 'PREPARING') {
        $out['steps'][] = ['stage' => 'status', 'status' => $body['status'], 'seconds' => microtime(true)-$started];
        echo json_encode(end($out['steps'])).PHP_EOL;
        $response = app(App\Http\Controllers\ClosingController::class)->index($makeRequest('/closing', $input));
        $state = $response->getOriginalContent()->getData();
        break;
    }
}
$out['steps'][] = ['stage' => 'reload', 'status' => $state['display']['status'], 'seconds' => microtime(true)-$started];
$capture($response, 'reload');
$out['report'] = array_intersect_key($state['report'], array_flip(['cfReady','netCash','opening','closing','issues']));
$context = app(App\Services\GlobalSourceContext::class)->select($actor, $choice, null);
$start = microtime(true);
$again = app(App\Http\Controllers\ClosingController::class)->index($makeRequest('/closing'));
$againState = $again->getOriginalContent()->getData();
$out['steps'][] = ['stage' => 'same_source_new_revision', 'status' => $againState['display']['status'], 'seconds' => microtime(true)-$start];
$capture($again, 'global-applied');
$out['private_html'] = $private;
file_put_contents($dir.'/'.$label.'.json', json_encode($out, JSON_PRETTY_PRINT));
echo json_encode($out, JSON_PRETTY_PRINT).PHP_EOL;
