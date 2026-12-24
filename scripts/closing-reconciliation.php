<?php

use App\Models\AuditEvent;
use App\Models\Company;
use App\Models\Permission;
use App\Models\SapDataSource;
use App\Models\User;
use App\Services\AuditTrailService;
use App\Services\Closing\ClosingAccess;
use App\Services\Closing\ClosingDefinition;
use App\Services\Closing\ClosingReport;
use App\Services\Closing\ClosingReportComparison;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/** Generates pending reconciliation from authenticated actual audit; never invents SAP values. */
require __DIR__.'/../faros-app/vendor/autoload.php';
$app = require __DIR__.'/../faros-app/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();
if (PHP_SAPI !== 'cli' || ! $app->environment('local') || $app->configurationIsCached() || count($argv) !== 2) {
    exit(2);
}
Http::preventStrayRequests();
$actor = User::findOrFail($argv[1]);
$dir = __DIR__.'/../docs/evidence/closing/2026-12-17/actual-validation';
if (file_exists($dir.'/reconciliation-v3.csv')) {
    exit(3);
}
$rows = [];
$inventory = ['at' => gmdate('c'), 'companies' => [], 'permissions' => Permission::where('code', 'like', 'closing.%')->get(['code', 'label', 'is_global'])->toArray(),
    'role_permissions' => DB::table('role_permissions')->join('roles', 'roles.id', '=', 'role_permissions.role_id')->join('permissions', 'permissions.id', '=', 'role_permissions.permission_id')->where('permissions.code', 'like', 'closing.%')->get(['roles.code as role', 'permissions.code as permission'])->toArray(),
    'sbu_limit' => 'User confirmed SBU per CompanyDB, no CostingCode dimension filter (17 Dec 2026).', 'financial_approval' => false];
foreach (Company::where('is_active', true)->orderBy('company_code')->get() as $company) {
    foreach (array_keys(ClosingAccess::TABS) as $tab) {
        app(ClosingAccess::class)->authorize($actor, $tab, [$company->id], true);
    }
    $sources = SapDataSource::where('company_id', $company->id)->where('is_active', true)->get();
    $inventory['companies'][] = ['id' => $company->id, 'company' => $company->company_code, 'sources' => $sources->map(fn ($s) => $s->only(['id', 'environment', 'company_db', 'version']))->all()];
    if ($sources->isEmpty()) {
        foreach (['2026-10', '2026-11'] as $month) {
            foreach (['Cash Flow', 'Profit & Loss', 'Tren COA'] as $type) {
                $rows[] = [$company->company_code, null, 'Production', null, $month, $type, 'ALL', null, null, null, 'DATA NOT AVAILABLE', 'SOURCE_MISSING; active company has no SAP source/snapshot; official export unavailable.'];
            }
        }
    }
    foreach ($sources as $source) {
        $pointer = json_decode(file_get_contents($dir.'/actual-v3-source-'.$source->id.'.json'), true, 512, JSON_THROW_ON_ERROR);
        $id = $pointer['private_artifact_id'] ?? '';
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
        $engineFile = $dir.'/engine-v3-source-'.$source->id.'.json';
        if (! file_exists($engineFile)) {
            throw new DomainException('CLOSING_ENGINE_EVIDENCE_MISSING');
        }
        $engine = json_decode(file_get_contents($engineFile), true, 512, JSON_THROW_ON_ERROR);
        $engineAudit = $engine['audit_id'];
        unset($engine['audit_id']);
        $engineEvent = AuditEvent::findOrFail($engineAudit);
        if ($engineEvent->action !== 'closing.engine_actual_checked' || $engineEvent->entity_id !== (string) $source->id
            || ! app(AuditTrailService::class)->authenticate($engineAudit)
            || ! hash_equals($engineEvent->after_data['checksum'], hash('sha256', json_encode($engine, JSON_THROW_ON_ERROR)))) {
            throw new DomainException('CLOSING_ENGINE_EVIDENCE_INVALID');
        }
        foreach ($actual['periods'] as $month => $p) {
            $prefix = [$company->company_code, $source->company_db, $source->environment, $source->id, $month];
            $missing = ! $actual['full_period_covered'] ? 'PERIOD_COVERAGE_MISSING' : ($actual['local_currency'] === null ? 'REPORT_CURRENCY_UNPROVEN' : null);
            $missing ??= $engine['status'] !== 'INTERNAL_ARITHMETIC_ONLY' ? ($engine['reason'] ?? 'CLOSING_ENGINE_NOT_AVAILABLE') : null;
            if ($engine['status'] === 'INTERNAL_ARITHMETIC_ONLY' && ($engine['snapshot_id'] ?? null) !== $actual['snapshot']['id']) {
                throw new DomainException('CLOSING_SNAPSHOT_CHANGED');
            }
            $enginePeriod = $engine['periods'][$month] ?? [];
            foreach (ClosingReport::PL_GROUPS as $group => $label) {
                $rows[] = [...$prefix, 'Profit & Loss', $label, null, ($enginePeriod['pl_ready'] ?? false) ? $enginePeriod['partial_pl_groups_diagnostic_only'][$group] : null, null, $missing ? 'DATA NOT AVAILABLE' : 'UNMAPPED', $missing ?? 'Incomplete COA-to-template mapping; provisional UDF rules are not a complete SAP P&L; official export unavailable.'];
            }
            foreach (['revenue', 'gross', 'operating', 'net', 'gross_margin', 'operating_margin', 'net_margin'] as $metric) {
                $rows[] = [...$prefix, 'Profit & Loss KPI', $metric, null, $enginePeriod['metrics'][$metric] ?? null, null,
                    $missing ? 'DATA NOT AVAILABLE' : (($enginePeriod['pl_ready'] ?? false) ? 'NEED CONFIRMATION' : 'UNMAPPED'), $missing ?? 'Complete SAP report/template mapping and official benchmark required.'];
            }
            foreach (['opening' => 'Saldo awal kas', ...ClosingReport::CF_GROUPS, 'net' => 'Arus kas bersih', 'closing' => 'Saldo akhir kas'] as $group => $label) {
                $rows[] = [...$prefix, 'Cash Flow', $label, null, null, null, $missing ? 'DATA NOT AVAILABLE' : 'UNMAPPED', $missing ?? 'Cash accounts/allocation unverified; no native assignments observed; opening history incomplete; official report unavailable.'];
            }
            foreach ($p['ledger'] as $code => $amount) {
                $account = $actual['account_mapping'][$code];
                $nativeMovement = array_key_exists($code, $enginePeriod['trend_values'] ?? []);
                $faros = $nativeMovement && ! $missing ? $enginePeriod['trend_values'][$code] : null;
                $rows[] = [...$prefix, 'Tren COA', (string) $code, null, $faros, null, $missing ? 'DATA NOT AVAILABLE' : ($nativeMovement ? 'DATA NOT AVAILABLE' : 'UNMAPPED'), $missing ?? ($nativeMovement ? 'Native movement/sign computed from retained actual; SAP GL/COA official comparison unavailable.' : 'Balance/movement basis and opening mapping not confirmed.')];
                if (in_array($account['type'], ['at_Revenues', 'at_Expenses'], true) || $account['group']) {
                    $rows[] = [...$prefix, 'Profit & Loss COA', (string) $code, null, null, null, $missing ? 'DATA NOT AVAILABLE' : ($account['group'] ? 'NEED CONFIRMATION' : 'UNMAPPED'), $missing ?? ($account['group'] ? 'Provisional flag mapping only; full P&L is unavailable; official template/export required.' : 'Posted P&L COA lacks a verified report group.')];
                }
            }
        }
    }
}
$head = ['Company/SBU', 'CompanyDB', 'Environment', 'Source ID', 'Period', 'Report', 'Group/COA', 'SAP value', 'FAROS value', 'Difference', 'Status', 'Reason'];
$csv = fopen('php://temp', 'r+');
fputcsv($csv, $head, escape: '');
foreach ($rows as $row) {
    fputcsv($csv, $row, escape: '');
}
rewind($csv);
$text = stream_get_contents($csv);
fclose($csv);
$counts = array_fill_keys(ClosingReportComparison::STATUSES, 0);
foreach ($rows as $row) {
    $counts[$row[10]]++;
}
$inventory['reconciliation'] = ['rows' => count($rows), 'counts' => $counts, 'csv_sha256' => hash('sha256', $text), 'official_exports_available' => false,
    'consolidation' => 'No consolidated financial result accepted; incomplete mappings/source/currency; no intercompany elimination.'];
$inventory['audit_id'] = app(AuditTrailService::class)->append('closing', 'closing.reconciliation_pending', 'closing_validation', null, $actor->id,
    after: ['checksum' => hash('sha256', $text), 'status' => 'DATA NOT AVAILABLE', 'counts' => $counts + ['rows' => count($rows)]]);
file_put_contents($dir.'/reconciliation-v3.csv', $text);
file_put_contents($dir.'/inventory-v3.json', json_encode($inventory, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));
echo json_encode($inventory['reconciliation'], JSON_PRETTY_PRINT).PHP_EOL;
