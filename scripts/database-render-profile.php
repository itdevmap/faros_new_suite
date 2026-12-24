<?php

// Explicit CLI profiling only. DB transactions are READ ONLY, external HTTP,
// audit appends and worker launches are suppressed in this process only.
if (PHP_SAPI !== 'cli') { exit(2); }
require __DIR__.'/../faros-app/vendor/autoload.php';
$app = require __DIR__.'/../faros-app/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

use Illuminate\Support\Facades\{Auth, Cache, DB, Http, Queue};

$stage = $argv[1] ?? 'before';
if (!in_array($stage, ['before', 'after', 'explain', 'explain-after'], true)) { exit(2); }
$temporary = sys_get_temp_dir().'/faros-render-profile-'.bin2hex(random_bytes(6));
foreach (['cache', 'views'] as $part) { mkdir($temporary.'/'.$part, 0700, true); }
config(['cache.default'=>'file', 'cache.stores.file.path'=>$temporary.'/cache',
    'view.compiled'=>$temporary.'/views', 'session.driver'=>'array', 'v2.automatic_matching'=>false]);
Http::preventStrayRequests();
Queue::fake();
$audit = Mockery::mock(App\Services\AuditTrailService::class)->makePartial();
$audit->shouldReceive('append')->andReturnUsing(fn () => (string) Illuminate\Support\Str::uuid());
$app->instance(App\Services\AuditTrailService::class, $audit);
$launcher = Mockery::mock(App\Services\ManagedWorkerLauncher::class)->makePartial();
$launcher->shouldReceive('ensure')->andReturn(['running'=>false, 'state'=>'diagnostic_no_start']);
$app->instance(App\Services\ManagedWorkerLauncher::class, $launcher);
$rights = ['reports.view', 'bank.match.view', 'bank.statement.view', 'ar.view', 'ap.view'];
$actor = $source = null;
foreach (App\Models\User::where('is_active', true)->orderBy('id')->get(['id', 'name', 'is_active']) as $candidate) {
    $scopes = app(App\Services\AccessControl::class)->companyScopes($candidate, $rights);
    $companies = array_values(array_intersect(...array_values($scopes)));
    if ($companies && ($source = App\Models\SapDataSource::whereIn('company_id', $companies)
        ->where('environment', config('faros.data_partition'))->where('is_active', true)->orderBy('id')->first())) {
        $actor = $candidate; break;
    }
}
if (!$actor || !$source) { throw new RuntimeException('NO_AUTHORIZED_PROFILE_SCOPE'); }
Auth::setUser($actor);
$account = App\Models\BankAccount::where('sap_data_source_id', $source->id)->where('is_active', true)->orderBy('id')->first();
$snapshot = App\Models\SapSnapshot::where('sap_data_source_id', $source->id)->inPublicationOrder()->firstOrFail();
$cutoff = $snapshot->period_end;
$from = Carbon\CarbonImmutable::parse($cutoff)->startOfMonth()->toDateString();
$stats = []; $slow = [];
DB::listen(function ($event) use (&$stats, &$slow) {
    if ($event->time >= 50 && preg_match('/^select /i', $event->sql)) { $key=hash('sha256',$event->sql); if(!isset($slow[$key]) || $slow[$key]['ms'] < $event->time) $slow[$key]=['sql'=>$event->sql,'bindings'=>$event->bindings,'ms'=>$event->time]; }
    preg_match('/\b(?:from|into|update)\s+[`"]?([a-z_]+)/i', $event->sql, $match);
    $table = $match[1] ?? 'other';
    $stats['queries'] = ($stats['queries'] ?? 0) + 1;
    $stats['query_ms'] = ($stats['query_ms'] ?? 0) + $event->time;
    $stats['tables'][$table]['queries'] = ($stats['tables'][$table]['queries'] ?? 0) + 1;
    $stats['tables'][$table]['ms'] = ($stats['tables'][$table]['ms'] ?? 0) + $event->time;
});
$pages = [['dashboard', null], ['statements', 'Email Inbox'], ['statements', 'Review & Approval'],
    ['bank', 'Matching'], ['bank', 'Bank-to-GL'], ['bank', 'Selisih & Issue'], ['ar', 'Dashboard AR'], ['ap', 'Dashboard AP']];
if (str_starts_with($stage, 'explain')) { $pages = [['dashboard', null], ['bank','Matching'], ['bank','Selisih & Issue']]; }
$result = ['stage'=>$stage, 'remote_database'=>!in_array(config('database.connections.mysql.host'), ['127.0.0.1','localhost','::1']),
    'provenance'=>'Existing authorized scope. DB READ ONLY. Audit append, queue and worker launch suppressed only in profiler. Isolated temporary presentation cache. No external HTTP.',
    'samples'=>[]];
foreach ($pages as [$module, $tab]) {
    for ($pass = 0; $pass < 2; $pass++) {
        $app->forgetScopedInstances();
        $url = $module === 'dashboard' ? '/dashboard' : '/workspace/'.$module;
        $parameters = ['mode'=>'operational', 'company_id'=>$source->company_id, 'source_id'=>$source->id,
            'cutoff'=>$cutoff, 'period_start'=>$from, 'period_end'=>$cutoff,
            'date_from'=>$from, 'date_to'=>$cutoff, 'currency'=>'IDR'];
        if ($tab) { $parameters['tab'] = $tab; }
        if ($module === 'bank' && $account) { $parameters['account_id'] = $account->id; $parameters['snapshot_id'] = $snapshot->id; }
        $request = Illuminate\Http\Request::create($url, 'GET', $parameters);
        $request->setUserResolver(fn () => $actor);
        $request->setLaravelSession(app('session')->driver());
        $request->session()->put(App\Services\GlobalSourceContext::KEY,
            app(App\Services\GlobalSourceContext::class)->select($actor, 'sap:'.$source->id, $source->company_id));
        $route = app('router')->getRoutes()->match($request);
        $request->setRouteResolver(fn () => $route);
        $app->instance('request', $request); app('url')->setRequest($request);
        app('view')->share('errors', new Illuminate\Support\ViewErrorBag());
        $stats = []; $begin = microtime(true); $controllerMs = $renderMs = null;
        DB::statement('SET TRANSACTION READ ONLY'); DB::beginTransaction();
        try {
            $response = app(App\Http\Middleware\ApplyGlobalSource::class)->handle($request, function () use ($request, $module, $tab, &$controllerMs, &$renderMs) {
                $t = microtime(true);
                $controller = app(App\Http\Controllers\WorkspaceController::class);
                $view = $module === 'dashboard' ? $controller->dashboard($request) : $controller->show($request, $module);
                $controllerMs = (microtime(true)-$t)*1000; $t = microtime(true);
                $html = $view instanceof Illuminate\View\View ? $view->render() : $view->getContent();
                $renderMs = (microtime(true)-$t)*1000;
                return response($html, $view instanceof Illuminate\View\View ? 200 : $view->getStatusCode(), ['Content-Type'=>'text/html; charset=UTF-8']);
            });
            $sample = ['module'=>$module, 'tab'=>$tab, 'pass'=>$pass, 'status'=>$response->getStatusCode(),
                'controller_ms'=>round($controllerMs ?? 0, 2), 'render_ms'=>round($renderMs ?? 0, 2),
                'wall_ms'=>round((microtime(true)-$begin)*1000, 2), 'html_bytes'=>strlen($response->getContent()),
                'phase'=>App\Support\ViewLoadBudget::phase($response), 'stats'=>$stats];
        } catch (Throwable $error) {
            $sample = ['module'=>$module, 'tab'=>$tab, 'pass'=>$pass, 'wall_ms'=>round((microtime(true)-$begin)*1000,2),
                'error'=>['class'=>get_class($error),'file'=>basename($error->getFile()),'line'=>$error->getLine()], 'stats'=>$stats];
        } finally { while (DB::transactionLevel() > 0) { DB::rollBack(); } }
        $result['samples'][] = $sample;
        echo json_encode(array_diff_key($sample, ['stats'=>true]), JSON_THROW_ON_ERROR).PHP_EOL;
    }
}
if (str_starts_with($stage, 'explain')) {
    uasort($slow, fn($a,$b)=>$b['ms']<=>$a['ms']);
    $plans=[];
    foreach(array_slice($slow,0,12) as $id=>$query){
        try {
            $plan=DB::select('EXPLAIN '.$query['sql'],$query['bindings']);
            $safe=[];foreach($plan as $row)$safe[]=array_intersect_key((array)$row,array_flip(['id','select_type','table','type','possible_keys','key','key_len','ref','rows','Extra']));
            $shape=preg_replace('/\\x27[^\\x27]*\\x27/', "'?'", $query['sql']);
            $plans[]=['id'=>$id,'ms'=>$query['ms'],'sql_shape'=>$shape,'plan'=>$safe];
        } catch(Throwable $error) { $plans[]=['id'=>$id,'ms'=>$query['ms'],'error'=>get_class($error)]; }
    }
    $result['plans']=$plans;
}
Http::assertNothingSent();
$result['peak_bytes'] = memory_get_peak_usage(true);
$directory = __DIR__.'/../docs/evidence/db-server-performance/2026-12-24';
file_put_contents($directory.'/'.$stage.'.json', json_encode($result, JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR));
