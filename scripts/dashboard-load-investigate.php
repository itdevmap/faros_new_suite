<?php
require __DIR__.'/../faros-app/vendor/autoload.php';
$app = require __DIR__.'/../faros-app/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
if (PHP_SAPI !== 'cli' || !$app->environment('local') || config('database.connections.mysql.database') !== 'faros_phase01_local') exit(2);
Illuminate\Support\Facades\Http::preventStrayRequests();
$mode = $argv[1] ?? 'd1'; $source = (int) ($argv[2] ?? 3); $label = preg_replace('/[^a-z0-9_-]/i', '', $argv[3] ?? 'before');
if (!in_array($mode, ['d1', 'monitoring', 'd2'], true) || !in_array($source, [0,2,3,4], true)) exit(2);
$actor = App\Models\User::findOrFail(4); Illuminate\Support\Facades\Auth::setUser($actor);
$context = app(App\Services\GlobalSourceContext::class)->select($actor, $source ? 'sap:'.$source : 'faros:Production', null);
$input = ['mode' => 'operational', 'environment' => 'Production'];
if ($source) $input += ['source_id' => $source, 'company_id' => $context['company_id']];
if ($mode === 'd1') $input['monitoring'] = '0';
$uri = $mode === 'd2' ? '/dashboard/konsolidasi-saldo-bank' : '/dashboard';
$r = Illuminate\Http\Request::create('http://127.0.0.1:8871'.$uri, 'GET', $input);
$r->setUserResolver(fn () => $actor); $r->setLaravelSession(app('session')->driver());
$r->attributes->set('faros.context', $context); $r->attributes->set('faros.scope_financial', true);
$route = new Illuminate\Routing\Route('GET', ltrim($uri, '/'), fn () => null); $route->name($mode === 'd2' ? 'dashboard.bank-consolidation' : 'dashboard'); $route->bind($r); $r->setRouteResolver(fn () => $route);
$app->instance('request', $r); app('url')->setRequest($r); app('view')->share('errors', new Illuminate\Support\ViewErrorBag());
$groups = []; $queries = 0; $sqlMs = 0;
Illuminate\Support\Facades\DB::listen(function ($q) use (&$groups, &$queries, &$sqlMs) {
    $queries++; $sqlMs += $q->time; $caller = 'other';
    foreach (debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS, 45) as $f) {
        $class = $f['class'] ?? '';
        if (str_starts_with($class, 'App\\Services\\') && !str_contains($class, 'ManagedJobLease') && !str_contains($class, 'OperationalTelemetry')) { $caller = $class.'::'.$f['function']; break; }
    }
    preg_match('/(?:from|into|update) [`]?([a-z_]+)/i', $q->sql, $m); $table = $m[1] ?? 'other';
    $key = $caller.'|'.$table; $groups[$key]['queries'] = ($groups[$key]['queries'] ?? 0) + 1; $groups[$key]['sql_ms'] = round(($groups[$key]['sql_ms'] ?? 0) + $q->time, 3);
});
$out = ['at_wib' => now('Asia/Jakarta')->toIso8601String(), 'mode' => $mode, 'source_id' => $source ?: null, 'input' => $input]; $t = microtime(true);
try {
    $response = $mode === 'd2' ? app(App\Http\Controllers\BankConsolidationController::class)->index($r)
        : app(App\Http\Controllers\WorkspaceController::class)->dashboard($r, app(App\Support\PremiumPreview::class));
    $out['controller_seconds'] = round(microtime(true) - $t, 4);
    if ($response instanceof Illuminate\View\View) {
        $data = $response->getData(); $render = microtime(true); $html = $response->render(); $out['render_seconds'] = round(microtime(true) - $render, 4);
        $out['dashboard_display'] = array_intersect_key($data['dashboardDisplay'] ?? [], array_flip(['status','prepared_at','bank_pending']));
        $out['period'] = array_intersect_key($data['input'] ?? $data['portfolioInput'] ?? [], array_flip(['period_start','cutoff','source_id','company_ids']));
        $out['html_bytes'] = strlen($html);
        $out['pending_marker'] = str_contains($html, 'data-dashboard-display-pending');
        $out['native_enabled'] = array_map(fn ($p) => array_intersect_key($p, array_flip(['enabled','status','outstanding','overdue','issues','display_status'])), $data['dashboardPage']['document_portfolio'] ?? $data['dashboardPortfolios'] ?? []);
    } else {
        $html = $response->getContent(); $out['http_status'] = $response->getStatusCode(); $out['html_bytes'] = strlen($html);
        if ($response->getOriginalContent() instanceof Illuminate\View\View) {
            $viewData = $response->getOriginalContent()->getData();
            $out['display'] = array_intersect_key($viewData['display'] ?? [], array_flip(['status','prepared_at','pending_documents']));
            $out['period'] = $viewData['input'] ?? [];
            $out['model_available'] = !empty($viewData['model']);
            $out['model'] = array_intersect_key($viewData['model'] ?? [], array_flip(['account_count','pending','groups','company_count']));
            $out['company_rows'] = array_map(fn ($c) => ['id' => $c['id'], 'accounts' => $c['accounts'], 'groups' => $c['groups']], $viewData['model']['companies'] ?? []);
        }
        $out['pending_marker'] = str_contains($html, 'data-dashboard-display-pending') || str_contains($html, 'class="d2-pending"');
        $out['has_monetary_text'] = str_contains($html, 'Rp ');
    }
} catch (Throwable $e) {
    $out['failed'] = ['class' => get_class($e), 'file' => basename($e->getFile()), 'line' => $e->getLine(), 'reason' => $e instanceof DomainException && preg_match('/^[A-Z0-9_]+$/D', $e->getMessage()) ? $e->getMessage() : null];
}
$out['total_seconds'] = round(microtime(true) - $t, 4); $out['queries'] = $queries; $out['sql_ms'] = round($sqlMs, 3); $out['peak_bytes'] = memory_get_peak_usage(true);
uasort($groups, fn ($a,$b) => $b['sql_ms'] <=> $a['sql_ms']); $out['query_groups'] = $groups;
Illuminate\Support\Facades\Http::assertNothingSent();
$dir = __DIR__.'/../docs/evidence/dashboard-load-investigation/2026-12-14';
file_put_contents($dir.'/'.$label.'-'.$mode.'-'.($source ?: 'all').'.json', json_encode($out, JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR));
if (str_starts_with($label, 'render-') && isset($html)) {
    $html = preg_replace('/(<input[^>]*name="(?:_token|_source_revision)"[^>]*value=")[^"]*/', '$1REDACTED', $html);
    $html = preg_replace('/(<meta[^>]*name="csrf-token"[^>]*content=")[^"]*/', '$1REDACTED', $html);
    $html = preg_replace('/data-source-revision="[^"]*"/', 'data-source-revision="REDACTED"', $html);
    foreach (Illuminate\Support\Facades\DB::table('users')->get(['name','email']) as $user) {
        foreach ([$user->name,$user->email] as $value) if (strlen($value)>2) $html = str_replace(e($value), 'Pengguna', $html);
    }
    $html = preg_replace('/<script\b[^>]*>.*?<\/script>/si', '', $html);
    file_put_contents($dir.'/'.$mode.'-masked.html', $html);
}
echo json_encode(array_diff_key($out, array_flip(['query_groups']))).PHP_EOL;
if (isset($out['failed'])) exit(1);
