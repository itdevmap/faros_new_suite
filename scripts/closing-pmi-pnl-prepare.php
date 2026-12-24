<?php
/** Bounded one-off CLI execution of existing authorized jobs; preserve shared queue/history. */
require __DIR__.'/../faros-app/vendor/autoload.php';
$app = require __DIR__.'/../faros-app/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
if (PHP_SAPI !== 'cli' || ! $app->environment('local') || ! in_array(count($argv), [2, 3], true)
    || isset($argv[2]) && $argv[2] !== 'controller') { exit(2); }
Illuminate\Support\Facades\Http::preventStrayRequests();
$actor = App\Models\User::findOrFail($argv[1]);
$company = App\Models\Company::where('company_code', 'PMI')->where('is_active', true)->sole();
$source = App\Models\SapDataSource::where('company_id', $company->id)->where('environment', 'Production')->where('is_active', true)->sole();
app(App\Services\Closing\ClosingAccess::class)->authorize($actor, 'profit-loss', [$company->id]);
$input = ['tab' => 'profit-loss', 'start_month' => '2026-11', 'end_month' => '2026-11', 'start' => '2026-11-01', 'end' => '2026-11-30', 'company_ids' => [$company->id], 'currency' => 'IDR', 'coa' => [], 'trend_mode' => 'consolidated', 'interval' => 'monthly'];
$scope = ['ids' => [$company->id], 'source_id' => $source->id, 'environment' => $source->environment];
$display = app(App\Services\Closing\ClosingDisplay::class);
$version = $display->version($actor, $input, $scope, 'report', []);
$selection = app(App\Services\Closing\ClosingSelection::class)->load($scope, $input['start'], $input['end'], $input['currency'], $input['tab']);
if ($selection['issues'] || count($selection['members']) !== 1) { throw new DomainException('SELECTED_SOURCE_INCOMPLETE'); }
$member = $selection['members'][0]; $tasks = [];
if ($member['snapshot'] instanceof App\Models\ClosingCompositeSnapshot) {
    foreach (app(App\Services\Closing\ClosingComposite::class)->publications($member['snapshot']) as $p) {
        $tasks[] = app(App\Services\Closing\ClosingPublicationPreparation::class)->task($p['snapshot'], $source, $p['cutoff'], false);
    }
}
if (count($tasks) > 2) { throw new DomainException('PRESERVE_BOUNDED_TWO_MONTH_SCOPE'); }
$path = __DIR__.'/../docs/evidence/closing/2026-12-23/pmi-pnl-01/cli-prepare'.(isset($argv[2]) ? '-controller' : '').'.json';
if (file_exists($path)) { exit(3); }
$started = microtime(true);
if ($tasks) { (new App\Jobs\PrepareClosingPublication($actor->id, ['batch' => $tasks], $input, $scope, 'report', [], $version))->handle(); }
(new App\Jobs\WarmClosingDisplay($actor->id, $input, $scope, 'report', [], $version))->handle();
$result = $display->read($actor, $input, $scope);
$out = ['at' => gmdate('c'), 'status' => $result['status'], 'original_publications' => count($tasks),
    'seconds' => round(microtime(true)-$started, 3), 'peak_php_bytes' => memory_get_peak_usage(true),
    'activity_accounts' => count($result['value']['plActivity'] ?? []), 'pl_ready' => $result['value']['plReady'] ?? false,
    'mode' => 'one_off_existing_CLI_job_handlers', 'worker_resource_settings_changed' => false, 'sap_http_requests' => 0];
file_put_contents($path, json_encode($out, JSON_PRETTY_PRINT), LOCK_EX);
echo json_encode($out, JSON_PRETTY_PRINT).PHP_EOL;
