<?php

/** Actual authorized controller/managed display capture, not browser impersonation. */
require __DIR__.'/../faros-app/vendor/autoload.php';
$app = require __DIR__.'/../faros-app/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
if (PHP_SAPI !== 'cli' || ! $app->environment('local') || count($argv) !== 5 || ! preg_match('/^\d{4}-(?:0[1-9]|1[0-2])$/D', $argv[3]) || ! preg_match('/^[a-z0-9-]+$/D', $argv[4])) { exit(2); }
$actor = App\Models\User::findOrFail($argv[1]);
$source = App\Models\SapDataSource::findOrFail($argv[2]);
app(App\Services\Closing\ClosingAccess::class)->authorize($actor, 'cash-flow', [$source->company_id], true);
$file = __DIR__.'/../docs/evidence/closing/2026-12-18/balances-01/'.$argv[4].'.json';
if (is_file($file)) { exit(3); }
Illuminate\Support\Facades\Auth::setUser($actor);
Illuminate\Support\Facades\Http::preventStrayRequests();
view()->share('errors', new Illuminate\Support\ViewErrorBag);
$context = app(App\Services\GlobalSourceContext::class)->select($actor, 'sap:'.$source->id, null);
$make = function (string $path, array $query) use ($app, $actor, $context) {
    $r = Illuminate\Http\Request::create(rtrim(config('app.url'), '/').$path, 'GET', $query);
    $r->setUserResolver(fn () => $actor);
    $r->setLaravelSession(app('session.store'));
    $route = app('router')->getRoutes()->match($r); $route->bind($r); $r->setRouteResolver(fn () => $route);
    $r->attributes->set('faros.context', $context);
    $r->attributes->set('faros.scope_financial', true);
    $app->instance('request', $r);
    return $r;
};
$query = ['tab' => 'cash-flow', 'start_month' => $argv[3], 'end_month' => $argv[3], 'company_ids' => [$source->company_id], 'currency' => app(App\Services\Closing\ClosingFactStore::class)->currency($source)];
$began = microtime(true);
$codePaths = [app_path('Services/Closing/ClosingDisplay.php'), app_path('Services/Closing/ClosingSource.php'), app_path('Services/Closing/ClosingComposite.php'), app_path('Services/Closing/ClosingCashJournalIndex.php')];
$codeHashes = array_map(fn ($path) => hash_file('sha256', $path), $codePaths);
$response = app(App\Http\Controllers\ClosingController::class)->index($make('/closing', $query));
$state = $response->getOriginalContent()->getData();
$out = ['at' => gmdate('c'), 'source_id' => $source->id, 'source_version' => $source->version, 'environment' => $source->environment, 'period' => $argv[3],
    'provenance' => 'Actual actor-authorized local controller + existing managed worker; not browser-login/UAT or official SAP report matching.', 'sap_http' => 0,
    'initial_status' => $state['display']['status']];
$out['observation_deadline_seconds'] = 600;
$until = microtime(true) + 600;
while (microtime(true) < $until && $state['display']['status'] === 'PREPARING') {
    // Match ordinary user status polling; avoid turning the QA observer into
    // a tight metadata-query load while the managed reader authenticates history.
    usleep(5000000);
    if (array_map(fn ($path) => hash_file('sha256', $path), $codePaths) !== $codeHashes) { throw new DomainException('CLOSING_OBSERVER_CODE_CHANGED'); }
    $status = app(App\Http\Controllers\ClosingController::class)->status($make('/closing/status', $state['input']))->getData(true);
    if (($status['status'] ?? null) !== 'PREPARING') {
        $response = app(App\Http\Controllers\ClosingController::class)->index($make('/closing', $state['input']));
        $state = $response->getOriginalContent()->getData();
    }
}
$out['final_status'] = $state['display']['status'];
$out['elapsed_seconds'] = round(microtime(true) - $began, 3);
$out['report'] = array_intersect_key($state['report'], array_flip(['opening', 'netCash', 'closing', 'adjustment', 'cfReady', 'cashReconciled', 'issues', 'cfIssues']));
$html = preg_replace('/(<meta name="csrf-token" content=")[^"]*/', '$1REDACTED', $response->getContent());
$html = preg_replace('/(<input[^>]*name="(?:_token|_source_revision)"[^>]*value=")[^"]*/', '$1REDACTED', $html);
$path = 'closing-balances-qa/'.$argv[4].'/report.html';
if (Illuminate\Support\Facades\Storage::disk('local')->exists($path)) { throw new DomainException('CAPTURE_ALREADY_EXISTS'); }
Illuminate\Support\Facades\Storage::disk('local')->put($path, $html);
$out['private_html'] = $path;
$out['audit_id'] = app(App\Services\AuditTrailService::class)->append('closing', 'closing.actual_balance_display_checked', 'closing_report', null, $actor->id, $source->company_id,
    after: ['source_id' => $source->id, 'checksum' => hash('sha256', json_encode($out, JSON_THROW_ON_ERROR)), 'status' => $out['final_status']]);
file_put_contents($file, json_encode($out, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES), LOCK_EX);
echo json_encode($out, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES).PHP_EOL;
