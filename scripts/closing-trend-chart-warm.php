<?php
/** Authorize and queue only the existing managed Closing report preparation. */
require __DIR__.'/../faros-app/vendor/autoload.php';
$app = require __DIR__.'/../faros-app/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
if (PHP_SAPI !== 'cli' || ! $app->environment('local') || count($argv) !== 4 || ! in_array($argv[2], ['global', 'sap', 'available', 'all'], true) || ! preg_match('/^[a-z0-9-]+$/D', $argv[3])) { exit(2); }
$actor = App\Models\User::findOrFail($argv[1]);
Illuminate\Support\Facades\Http::preventStrayRequests();
$file = __DIR__.'/../docs/evidence/closing/2026-12-23/trend-chart-01/'.$argv[3].'.json'; if (is_file($file)) { exit(3); }
$tasks = []; $missing = []; $ids = []; $currencies = [];
foreach (App\Models\Company::where('is_active', true)->orderBy('id')->get() as $c) {
    $sources = App\Models\SapDataSource::where('company_id', $c->id)->where('environment', 'Production')->where('is_active', true)->get();
    if ($sources->count() !== 1) { $missing[] = ['company' => $c->company_code, 'code' => $sources->isEmpty() ? 'SOURCE_MISSING' : 'SOURCE_AMBIGUOUS']; continue; }
    $s = $sources->first(); $currency = app(App\Services\Closing\ClosingFactStore::class)->currency($s); $ids[] = $c->id; $currencies[] = $currency;
    $tasks[] = ['company' => $c->company_code, 'input' => ['tab' => 'coa-trend', 'start_month' => '2026-06', 'end_month' => '2026-11', 'start' => '2026-06-01', 'end' => '2026-11-30',
        'company_ids' => [$c->id], 'currency' => $currency, 'coa' => [], 'trend_mode' => 'consolidated', 'interval' => 'monthly'],
        'scope' => ['ids' => [$c->id], 'environment' => 'Production', 'source_id' => $argv[2] === 'sap' ? $s->id : null]];
}
if (in_array($argv[2], ['available','all'], true)) {
    if (! $ids || count(array_unique($currencies)) !== 1) { throw new DomainException('AVAILABLE_CURRENCIES_DIFFER'); }
    $t = $tasks[0]; $t['company'] = 'EXPLICIT_AVAILABLE_SELECTION_ONLY'; $selectedIds = $argv[2] === 'all' ? App\Models\Company::where('is_active',true)->orderBy('id')->pluck('id')->all() : $ids; $t['scope']['ids'] = $selectedIds; $t['input']['company_ids'] = $selectedIds; $tasks = [$t];
}
foreach ($tasks as &$t) {
    $at = microtime(true); $d = app(App\Services\Closing\ClosingDisplay::class)->read($actor, $t['input'], $t['scope']);
    $t['elapsed_seconds'] = round(microtime(true) - $at, 3); $t['status'] = $d['status']; $t['code'] = $d['code'] ?? null; $t['progress'] = $d['progress'] ?? null;
    $t['report'] = isset($d['value']) ? array_intersect_key($d['value'], array_flip(['periods', 'catalog', 'series', 'matrix', 'issues'])) : null;
}
unset($t);
$out = ['at' => gmdate('c'), 'tasks' => $tasks, 'missing' => $missing, 'mode' => $argv[2], 'sap_http_requests' => 0];
file_put_contents($file, json_encode($out, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES)); echo json_encode(['at'=>$out['at'],'tasks'=>array_map(fn($t)=>array_intersect_key($t,array_flip(['company','status','elapsed_seconds','progress','code'])),$tasks),'missing'=>$missing]).PHP_EOL;
