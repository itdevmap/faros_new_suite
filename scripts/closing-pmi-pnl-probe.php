<?php
/** Authorized local evidence inspection only; never requests SAP or changes financial data. */
require __DIR__.'/../faros-app/vendor/autoload.php';
$app = require __DIR__.'/../faros-app/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
if (PHP_SAPI !== 'cli' || ! $app->environment('local') || count($argv) !== 4
    || ! in_array($argv[3], ['before', 'after'], true) || ! preg_match('/^2026-(0[1-9]|1[0-2])$/D', $argv[2])) { exit(2); }
Illuminate\Support\Facades\Http::preventStrayRequests();
$actor = App\Models\User::findOrFail($argv[1]);
$company = App\Models\Company::where('company_code', 'PMI')->where('is_active', true)->sole();
$source = App\Models\SapDataSource::where('company_id', $company->id)->where('environment', 'Production')->where('is_active', true)->sole();
app(App\Services\Closing\ClosingAccess::class)->authorize($actor, 'profit-loss', [$company->id]);
$date = Carbon\CarbonImmutable::parse($argv[2].'-01');
$currency = app(App\Services\Closing\ClosingFactStore::class)->currency($source);
$scope = ['ids' => [$company->id], 'source_id' => $source->id, 'environment' => $source->environment];
$input = ['tab' => 'profit-loss', 'start_month' => $argv[2], 'end_month' => $argv[2], 'start' => $date->toDateString(), 'end' => $date->endOfMonth()->toDateString(), 'currency' => $currency, 'coa' => [], 'company_ids' => [$company->id], 'trend_mode' => 'consolidated', 'interval' => 'monthly'];
$dir = __DIR__.'/../docs/evidence/closing/2026-12-23/pmi-pnl-01';
$path = $dir.'/'.$argv[3].'.json';
if (file_exists($path)) { throw new DomainException('PRESERVE_EXISTING_EVIDENCE'); }
$started = microtime(true);
$data = app(App\Services\Closing\ClosingSource::class)->load($scope, $input['start'], $input['end'], $currency, 'profit-loss');
$report = app(App\Services\Closing\ClosingReport::class)->build($data, $input);
$out = ['at' => gmdate('c'), 'scope' => $scope, 'input' => $input, 'elapsed_seconds' => round(microtime(true)-$started, 3),
    'sources' => $report['sources'], 'issues' => $report['issues'], 'pl_ready' => $report['plReady'], 'pl_issue_count' => count($report['plIssues']),
    'unmapped_posted_issue_count' => count(array_filter($report['plIssues'], fn ($s) => str_contains($s, 'COA '))),
    'journal_type_unproven' => (bool) array_filter($report['plIssues'], fn ($s) => str_contains($s, 'JOURNAL_TYPE_UNPROVEN')),
    'metrics' => $report['metrics'], 'sap_http_requests' => 0, 'financial_writes' => 0];
if (isset($report['plActivity'])) {
    $rows = $report['plActivity'];
    $out['activity'] = ['accounts' => count($rows), 'current_lines' => array_sum(array_column($rows, 'current_lines')),
        'unknown_type_lines' => array_sum(array_column($rows, 'unknown_type_lines')),
        'debit' => App\Services\Closing\ClosingDecimal::sum(array_column($rows, 'debit')),
        'credit' => App\Services\Closing\ClosingDecimal::sum(array_column($rows, 'credit'))];
    $private = 'closing-pmi-pnl-20261223/'.$argv[3].'.json';
    Illuminate\Support\Facades\Storage::disk('local')->put($private, json_encode($report, JSON_THROW_ON_ERROR));
    $out['private_report'] = $private;
}
file_put_contents($path, json_encode($out, JSON_PRETTY_PRINT|JSON_UNESCAPED_SLASHES), LOCK_EX);
echo json_encode($out, JSON_PRETTY_PRINT|JSON_UNESCAPED_SLASHES).PHP_EOL;
