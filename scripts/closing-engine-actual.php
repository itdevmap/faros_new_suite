<?php

use App\Models\AuditEvent;
use App\Models\Company;
use App\Models\SapDataSource;
use App\Models\User;
use App\Services\AuditTrailService;
use App\Services\Closing\ClosingAccess;
use App\Services\Closing\ClosingDefinition;
use App\Services\Closing\ClosingDetail;
use App\Services\Closing\ClosingReport;
use App\Services\Closing\ClosingSource;
use App\Support\Decimal;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/** Actual engine/detail vs authenticated retained-ledger diagnostics, NOT an official comparison. */
require __DIR__.'/../faros-app/vendor/autoload.php';
$app = require __DIR__.'/../faros-app/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();
if (PHP_SAPI !== 'cli' || ! $app->environment('local') || $app->configurationIsCached() || count($argv) !== 3) {
    exit(2);
}
Http::preventStrayRequests();
$file = __DIR__.'/../docs/evidence/closing/2026-12-17/actual-validation/engine-v3-source-'.(int) $argv[2].'.json';
if (file_exists($file)) {
    exit(3);
}
$out = ['at' => gmdate('c'), 'official_report_comparison' => false, 'source_id' => (int) $argv[2], 'checks' => []];
try {
    $actor = User::findOrFail($argv[1]);
    $source = SapDataSource::findOrFail($argv[2]);
    $company = Company::findOrFail($source->company_id);
    foreach (array_keys(ClosingAccess::TABS) as $tab) {
        app(ClosingAccess::class)->authorize($actor, $tab, [$source->company_id], true);
    }
    $pointer = json_decode(file_get_contents(dirname($file).'/actual-v3-source-'.$source->id.'.json'), true, 512, JSON_THROW_ON_ERROR);
    $id = $pointer['private_artifact_id'];
    if (! Str::isUuid($id)) {
        throw new DomainException('CLOSING_ACTUAL_EVIDENCE_MISSING');
    }
    $encrypted = Storage::disk('local')->get('closing-validation/'.$id.'.enc');
    $event = AuditEvent::where('action', 'closing.actual_audited')->where('entity_id', $id)->first();
    if (! $event || ! app(AuditTrailService::class)->authenticate($event->id) || ! hash_equals($event->after_data['checksum'], hash('sha256', $encrypted))) {
        throw new DomainException('CLOSING_ACTUAL_EVIDENCE_INVALID');
    }
    $actual = json_decode(Crypt::decryptString($encrypted), true, 512, JSON_THROW_ON_ERROR);
    if ($actual['source'] !== $source->only(array_keys($actual['source']))) {
        throw new DomainException('CLOSING_SOURCE_CHANGED');
    }
    if (! hash_equals($actual['definition_sha256'], hash('sha256', json_encode(app(ClosingDefinition::class)->profile($source), JSON_THROW_ON_ERROR)))) {
        throw new DomainException('CLOSING_DEFINITION_CHANGED');
    }
    $currency = $actual['local_currency'];
    if ($currency === null) {
        throw new DomainException('REPORT_CURRENCY_UNPROVEN');
    }
    $scope = ['companies' => collect([$company]), 'ids' => [$company->id], 'source_id' => $source->id, 'environment' => $source->environment];
    DB::statement('SET TRANSACTION READ ONLY');
    $result = DB::transaction(function () use ($scope, $actual, $currency, $company) {
        $data = app(ClosingSource::class)->load($scope, $actual['period_start'], $actual['period_end'], $currency, 'coa-trend');
        if ($data['issues'] || count($data['members']) !== 1) {
            throw new DomainException($data['issues'][0]['code'] ?? 'CLOSING_SOURCE_MISSING');
        }
        $member = $data['members'][0];
        if ($member['snapshot']->id !== $actual['snapshot']['id']) {
            throw new DomainException('CLOSING_SNAPSHOT_CHANGED');
        }
        $selected = array_filter($member['accounts'], fn ($a) => $a['basis'] === 'movement' && $a['sign'] !== null);
        $checks = [];
        $periods = [];
        foreach ($actual['periods'] as $month => $p) {
            $input = ['tab' => 'coa-trend', 'start' => $month.'-01', 'end' => CarbonImmutable::parse($month.'-01')->endOfMonth()->toDateString(), 'currency' => $currency, 'coa' => array_column($selected, 'key')];
            $report = app(ClosingReport::class)->build($data, $input);
            $totals = [];
            $chosen = null;
            foreach ($selected as $code => $a) {
                $net = $p['ledger'][$code]['net_debit'] ?? '0.0000';
                $expected = $a['sign'] === 1 ? $net : Decimal::sub('0', $net);
                $value = $report['series'][$a['key']][$company->id][$month];
                $checks[] = ['period' => $month, 'coa' => (string) $code, 'engine' => $value, 'retained_ledger_expected' => $expected, 'arithmetic_equal' => $value === $expected];
                $totals[(string) $code] = $value;
                if ($chosen === null && Decimal::cmp($expected, '0') !== 0) {
                    $chosen = $a;
                }
            }
            $detailCheck = null;
            if ($chosen !== null) {
                $detail = app(ClosingDetail::class)->page($data, $report, $input, ['target' => $chosen['key'], 'period' => $month]);
                $detailCheck = ['coa' => $chosen['code'], 'engine_total' => $totals[$chosen['code']], 'detail_total' => $detail['report_total'], 'transaction_count' => $detail['count'], 'arithmetic_equal' => $totals[$chosen['code']] === $detail['report_total']];
            }
            $periods[$month] = ['trend_values' => $totals, 'detail_check' => $detailCheck, 'pl_ready' => $report['plReady'], 'cf_ready' => $report['cfReady'],
                'pl_issue_count' => count($report['plIssues']), 'metrics' => $report['metrics'], 'cf_issues' => $report['cfIssues'],
                'partial_pl_groups_diagnostic_only' => $report['pl']];
        }

        return ['checks' => $checks, 'periods' => $periods, 'coa_names_missing' => array_values(array_column(array_filter($member['accounts'], fn ($a) => $a['name_missing']), 'code'))];
    });
    $out = array_replace($out, $result, ['status' => 'INTERNAL_ARITHMETIC_ONLY', 'snapshot_id' => $actual['snapshot']['id']]);
    if ($actual['source'] !== $source->fresh()->only(array_keys($actual['source']))
        || ! hash_equals($actual['definition_sha256'], hash('sha256', json_encode(app(ClosingDefinition::class)->profile($source), JSON_THROW_ON_ERROR)))) {
        throw new DomainException('CLOSING_SOURCE_CHANGED');
    }
    foreach (array_keys(ClosingAccess::TABS) as $tab) {
        app(ClosingAccess::class)->authorize($actor, $tab, [$source->company_id], true);
    }
} catch (Throwable $e) {
    $out['status'] = 'DATA NOT AVAILABLE';
    $out['reason'] = $e instanceof DomainException && preg_match('/^[A-Z0-9_]+$/D', $e->getMessage()) ? $e->getMessage() : 'CLOSING_ENGINE_CHECK_REFUSED';
}
if (! isset($actor, $source)) {
    echo json_encode($out).PHP_EOL;
    exit(2);
}
$out['audit_id'] = app(AuditTrailService::class)->append('closing', 'closing.engine_actual_checked', 'sap_data_source', $source->id, $actor->id, $source->company_id,
    after: ['checksum' => hash('sha256', json_encode($out, JSON_THROW_ON_ERROR)), 'source_id' => $source->id, 'status' => $out['status'], 'counts' => ['checks' => count($out['checks'])]]);
file_put_contents($file, json_encode($out, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));
echo json_encode(['source_id' => $out['source_id'], 'status' => $out['status'], 'reason' => $out['reason'] ?? null, 'checks' => count($out['checks']), 'unequal' => count(array_filter($out['checks'], fn ($c) => ! $c['arithmetic_equal']))]).PHP_EOL;
