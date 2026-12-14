<?php
// Read-only, masked actual Blade rendering for this layout review only.
require __DIR__.'/../faros-app/vendor/autoload.php';
$app = require __DIR__.'/../faros-app/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
if (PHP_SAPI !== 'cli' || !$app->environment('local') || config('database.connections.mysql.database') !== 'faros_phase01_local') exit(2);
Illuminate\Support\Facades\Http::preventStrayRequests();
Illuminate\Support\Facades\DB::connection()->beforeExecuting(function ($sql) {
    if (preg_match('/^\s*(insert|update|delete|replace|alter|create|drop)\b/i', $sql) && !preg_match('/^\s*(?:insert\s+into|update)\s+`?(audit_events|audit_streams)`?\b/i', $sql)) throw new RuntimeException('Non-audit mutation refused by rendering helper.');
});
$writes = [];
Illuminate\Support\Facades\DB::listen(function ($q) use (&$writes) {
    if (preg_match('/^\s*(insert|update|delete|replace|alter|create|drop)\b/i', $q->sql)) $writes[] = ['verb' => strtok(ltrim($q->sql), ' '), 'audit' => (bool) preg_match('/\b(audit_events|audit_streams)\b/', $q->sql)];
});
config(['performance.prepared_workspaces' => false]); // Process-local: render the real view, not the pending shell.
$actor = App\Models\User::findOrFail(4);
Illuminate\Support\Facades\Auth::setUser($actor);
Illuminate\Support\Facades\View::share('errors', new Illuminate\Support\ViewErrorBag);
$out = __DIR__.'/../docs/evidence/ar-ap-panel-layout/2026-12-14';
$renders = [];
foreach (['ar', 'ap'] as $module) {
    $baseData = null;
    foreach (['dashboard', 'aging'] as $journey) {
        $tab = $journey === 'dashboard' ? 'Dashboard '.strtoupper($module) : strtoupper($module).' Aging';
        $input = ['mode' => 'operational', 'source_id' => 2, 'environment' => 'Production', 'cutoff' => '2026-12-12', 'currency' => 'IDR', 'balance_basis' => 'snapshot', 'tab' => $tab];
        $r = Illuminate\Http\Request::create('http://127.0.0.1:8871/workspace/'.$module, 'GET', $input);
        $r->setUserResolver(fn () => $actor);
        $r->setLaravelSession(app('session')->driver());
        $route = new Illuminate\Routing\Route('GET', 'workspace/{module}', fn () => null);
        $route->name('workspace.show'); $route->bind($r); $r->setRouteResolver(fn () => $route);
        $r->attributes->set('faros.context', app(App\Services\GlobalSourceContext::class)->select($actor, 'sap:2', null));
        $app->instance('request', $r);
        $definition = config('faros.modules.'.$module);
        $definition['tabs'] = $module === 'ar' ? App\Services\Reconciliation\ArWorkspace::TABS : App\Services\Reconciliation\ApWorkspace::TABS;
        $t = microtime(true);
        $service = $module === 'ar' ? App\Services\Reconciliation\ArWorkspace::class : App\Services\Reconciliation\ApWorkspace::class;
        try { $data = $baseData ??= app($service)->data($actor, $input, $tab); $data['tab'] = $tab; }
        catch (Throwable $e) {
            file_put_contents($out.'/render-attempt-error.json', json_encode(['type' => get_class($e), 'frames' => array_map(fn ($f) => ['file' => basename($f['file'] ?? ''), 'line' => $f['line'] ?? null, 'class' => $f['class'] ?? null, 'function' => $f['function'] ?? null], array_slice($e->getTrace(), 0, 25))], JSON_PRETTY_PRINT));
            throw $e;
        }
        $data += ['arEnhanced' => true, 'apEnhanced' => true, 'definition' => $definition, 'module' => $module, 'operational' => true, 'preview' => ['company' => 'Sesuai hak akses', 'as_of' => $data['cutoff']], 'case' => null, 'task' => null, 'resolutionResultId' => null, 'assignees' => [], 'bankLinks' => [], 'selectedRun' => null, 'error' => null];
        $html = view('workspace.pages.'.$module.'-workspace', $data)->render();
        $private = [$actor->name, $actor->email];
        foreach (['customerOptions', 'supplierOptions', 'topCustomers', 'topSuppliers'] as $collection) {
            foreach ($data[$collection] ?? [] as $item) if (!empty($item['name'])) $private[] = $item['name'];
        }
        foreach ($data['rows'] as $row) foreach (['card_name', 'card_code'] as $key) if (!empty($row->payload[$key])) $private[] = $row->payload[$key];
        foreach (['card_name', 'card_code'] as $key) if (!empty($data['selectedData'][$key])) $private[] = $data['selectedData'][$key];
        $private = array_values(array_unique(array_filter($private)));
        usort($private, fn ($a, $b) => strlen($b) <=> strlen($a));
        foreach ($private as $i => $value) $html = str_replace([e($value), $value], 'Identitas privat '.($i + 1), $html);
        $html = preg_replace('/(<meta name="csrf-token" content=")[^"]*/', '$1REDACTED', $html);
        $html = preg_replace('/(<input[^>]*name="_token"[^>]*value=")[^"]*/', '$1REDACTED', $html);
        file_put_contents($out.'/'.$module.'-'.$journey.'.html', $html);
        $renders[] = ['module' => $module, 'journey' => $journey, 'seconds' => round(microtime(true) - $t, 3), 'documents' => $data['rows']->total(), 'new_layout' => str_contains($html, 'ar-panel-layout')];
        echo $module.' '.$journey.' rendered'.PHP_EOL;
    }
}
Illuminate\Support\Facades\Http::assertNothingSent();
if (array_filter($writes, fn ($w) => !$w['audit'])) throw new RuntimeException('Unexpected database mutation.');
file_put_contents($out.'/renders.json', json_encode(['provenance' => 'Current authorized SMA Production-labelled retained snapshot, masked actual Blade. Authenticated dashboard data reused for the Aging presentation branch. Static UI verification, not business UAT or live SAP.', 'non_audit_writes_blocked' => true, 'database_writes' => $writes, 'sap_http' => 0, 'renders' => $renders], JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR));
