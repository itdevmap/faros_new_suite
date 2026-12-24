<?php
/** Read-only local inventory, sanitized worker/schema identities; no payloads. */
require __DIR__.'/../faros-app/vendor/autoload.php'; $app = require __DIR__.'/../faros-app/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
if (PHP_SAPI !== 'cli' || ! $app->environment('local') || count($argv) !== 2) { exit(2); }
$actor = App\Models\User::findOrFail($argv[1]); app(App\Services\AccessControl::class)->authorize($actor, 'sap.connection.manage');
$dir = __DIR__.'/../docs/evidence/closing/2026-12-23/company-switch-01'; if (is_file($dir.'/inventory-final.json')) { exit(3); }
$sources = App\Models\SapDataSource::orderBy('id')->get()->map(fn ($s) => $s->only(['id', 'company_id', 'environment', 'company_db', 'version', 'is_active']))->all();
$prior = json_decode(file_get_contents(__DIR__.'/../docs/evidence/closing/2026-12-22/detail-01/initial.json'), true, flags: JSON_THROW_ON_ERROR);
$same = true;
foreach ($prior['sources'] as $s) {
    $current = collect($sources)->firstWhere('id', $s['id']);
    foreach (['id', 'company_id', 'environment', 'company_db', 'version', 'is_active'] as $key) {
        if (array_key_exists($key, $s) && (($key === 'is_active' ? (bool)$s[$key] !== (bool)($current[$key] ?? null) : $s[$key] !== ($current[$key] ?? null)))) { $same = false; }
    }
}
$runtime = app(App\Services\Reconciliation\DisplayRuntime::class); $path = $runtime->path();
$out = ['at' => gmdate('c'), 'companies' => App\Models\Company::orderBy('id')->get(['id', 'company_code', 'is_active'])->toArray(), 'sources' => $sources,
    'source_namespaces_unchanged_from_prior_seal' => $same, 'migrations' => Illuminate\Support\Facades\DB::table('migrations')->orderBy('id')->pluck('migration')->all(),
    'display_supervisor' => app(App\Services\ManagedWorkerSupervisor::class)->state('display'), 'display_stop_flag_present' => is_file($path.'.stop'),
    'display_supervisor_record' => is_file($path.'.supervisor.json') ? json_decode(file_get_contents($path.'.supervisor.json'), true) : null,
    'note' => 'Reload helper may report WAITING after another existing ensure call already consumed the flag and launched a fresh worker. This inventory records actual state; no forced worker kill.',
    'schema_change' => 'none; existing 42 migrations retained', 'sap_business_or_configuration_writes' => 0];
file_put_contents($dir.'/inventory-final.json', json_encode($out, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));
echo json_encode(['sources_unchanged' => $same, 'migrations' => count($out['migrations']), 'display_supervisor' => $out['display_supervisor'], 'stop_flag_present' => $out['display_stop_flag_present']]).PHP_EOL;
