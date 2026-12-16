<?php
require __DIR__.'/../faros-app/vendor/autoload.php';
$app = require __DIR__.'/../faros-app/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
if (PHP_SAPI !== 'cli' || !$app->environment('local') || config('database.connections.mysql.database') !== 'faros_phase01_local') exit(2);
Illuminate\Support\Facades\Http::preventStrayRequests();
Illuminate\Support\Facades\DB::statement('SET SESSION TRANSACTION READ ONLY');
$actor = App\Models\User::findOrFail(4);
Illuminate\Support\Facades\Auth::setUser($actor);
$request = Illuminate\Http\Request::create('http://127.0.0.1:8871/workspace/bank', 'GET', ['mode' => 'operational', 'tab' => 'Matching', 'account_id' => 10]);
$request->setLaravelSession(app('session')->driver()); $request->setUserResolver(fn () => $actor);
$request->attributes->set('faros.context', app(App\Services\GlobalSourceContext::class)->select($actor, 'sap:3', 3));
$app->instance('request', $request);
$account = App\Models\BankAccount::findOrFail(10);
$snapshot = App\Models\SapSnapshot::findOrFail('71908a44-119e-4ea3-8ed9-4ff841f91f8b');
$state = app(App\Services\Reconciliation\ReconciliationWorkerControl::class)->status($actor, 10);
$out = __DIR__.'/../docs/evidence/bank-worker-controls/2026-12-14';
file_put_contents($out.'/actual-status.json', json_encode($state, JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR));
$states = ['actual' => $state,
    'synthetic-stopped' => array_replace($state, ['state' => 'stopped', 'label' => 'Tidak aktif', 'message' => 'Proses rekonsiliasi tidak aktif. Jalankan kembali untuk melanjutkan antrean yang sudah tersimpan.', 'running' => false, 'can_manage' => true, 'can_start' => true]),
    'synthetic-readonly' => array_replace($state, ['state' => 'stopped', 'label' => 'Tidak aktif', 'running' => false, 'can_manage' => false, 'can_start' => false]),
    'synthetic-locked' => array_replace($state, ['state' => 'unresponsive', 'label' => 'Perlu pemeriksaan', 'message' => 'Proses masih terkunci tetapi statusnya tidak diperbarui. Pemulihan ditahan agar pekerjaan aktif tidak terganggu.', 'running' => false, 'can_manage' => true, 'can_start' => false]),
];
foreach ($states as $name => $bankWorker) {
    $html = view('workspace.pages.bank-worker', ['account' => $account, 'snapshot' => $snapshot, 'cutoff' => '2026-12-12', 'bankWorker' => $bankWorker])->render();
    $html = preg_replace('/(<input[^>]*name="_token"[^>]*value=")[^"]*/', '$1REDACTED', $html);
    $html = preg_replace('/(<input[^>]*name="_source_revision"[^>]*value=")[^"]*/', '$1QA-REVISION', $html);
    $html = preg_replace('/data-source-revision="[^"]*"/', 'data-source-revision="QA-REVISION"', $html);
    $styles = '';
    foreach (['faros', 'premium', 'dashboard-v3', 'control-v3', 'operations-v3', 'bank-workbench'] as $css) $styles .= '<link rel="stylesheet" href="http://127.0.0.1:8871/css/'.$css.'.css">';
    file_put_contents($out.'/'.$name.'.html', '<!doctype html><html lang="id"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">'.$styles.'</head><body><main style="padding:16px"><div class="wb-grid">'.$html.'</div></main></body></html>');
}
Illuminate\Support\Facades\Http::assertNothingSent();
echo json_encode(['actual_state' => $state['state'], 'actual_render' => 1, 'synthetic_presentation_renders' => 3, 'database_mutations' => 0, 'sap_http' => 0]).PHP_EOL;
