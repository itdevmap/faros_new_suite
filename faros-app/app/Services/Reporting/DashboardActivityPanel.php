<?php

namespace App\Services\Reporting;

use App\Models\BankAccount;
use App\Models\Company;
use App\Models\User;
use App\Services\AccessControl;
use App\Support\InlineDisplayRead;
use App\Support\ManagementPage;
use Carbon\CarbonImmutable;
use DomainException;

/** The bell's operational findings and signed workflow activity, loaded independently of bank totals. */
class DashboardActivityPanel
{
    public function read(User $actor, array $input): array
    {
        $rights = app(AccessControl::class)->companyScopes($actor, ['reports.view', 'bank.statement.view', 'bank.match.view', 'ar.view', 'ap.view']);
        $requestedCompanies = $input['company_ids'];
        $companies = array_values(array_intersect($requestedCompanies, ...array_values($rights)));
        if (! $companies) {
            return ['alerts' => [], 'activity' => [], 'alert_count' => null, 'details_url' => null,
                'notice' => 'Temuan lintas modul mengikuti izin laporan Bank, AR dan AP pada perusahaan yang sama.'];
        }
        $input['company_ids'] = $companies;
        $currencies = isset($input['currency']) ? [$input['currency']] : BankAccount::whereIn('company_id', $companies)
            ->where('environment', $input['environment'])->where('is_active', true)
            ->when($input['source_id'] ?? null, fn ($q, $id) => $q->where('sap_data_source_id', $id))
            ->distinct()->orderBy('currency_code')->limit(21)->pluck('currency_code')->all();
        if (! $currencies) {
            return ['alerts' => [], 'activity' => [], 'alert_count' => null, 'details_url' => null,
                'notice' => 'Belum ada mata uang rekening yang dapat diperiksa pada sumber ini.'];
        }
        if (count($currencies) > 20) {
            throw new DomainException('DASHBOARD_CURRENCY_LIMIT');
        }
        $alerts = $activity = [];
        $names = Company::whereIn('id', $companies)->pluck('company_code', 'id')->all();
        foreach ($currencies as $currency) {
            $scope = $input + ['currency' => $currency, 'sla_hours' => 48];
            $report = app(ManagementReports::class)->dashboardActivity($actor, $scope);
            $findings = InlineDisplayRead::run(fn () => app(OperationalFindings::class)->read($actor, $scope, report: $report));
            $part = $this->present($report, app(OperationalFindings::class)->dashboardAlerts($findings['exceptions']), $scope, $names);
            foreach ($part['alerts'] as $row) {
                $alerts[$row['key']] = $row;
            }
            foreach ($part['activity'] as $row) {
                $activity[$row['key']] = $row;
            }
        }
        usort($activity, fn ($a, $b) => $b['sort'] <=> $a['sort']);
        $detail = $input + ['currency' => $currencies[0] ?? null, 'sla_hours' => 48];

        return ['alerts' => array_slice(array_values($alerts), 0, 6), 'alert_count' => count($alerts),
            'activity' => array_slice($activity, 0, 6), 'details_url' => $currencies ? route('management.findings', ManagementPage::query($detail)) : null,
            'activity_url' => route('management.findings', ManagementPage::query($detail, 'SLA')),
            'notice' => count($companies) !== count($requestedCompanies) ? 'Sebagian perusahaan tidak termasuk izin temuan lintas modul.' : null];
    }

    public function present(array $report, array $findings, array $input, array $companies): array
    {
        $alerts = $activity = [];
        foreach ($findings as $row) {
            $alerts[] = ['key' => implode('|', [$input['currency'], $row['company_id'], $row['module'], $row['reason'], $row['entity_id'] ?? '']),
                'label' => $row['display_reason'], 'badge' => $row['badge'] ?? 'Periksa',
                'context' => ($companies[$row['company_id']] ?? 'Perusahaan').' · '.strtoupper($row['module']).' · '.$input['currency'],
                'url' => route('management.findings', ManagementPage::query(array_replace($input, ['company_ids' => [$row['company_id']], 'source_id' => $row['source_id'] ?? $input['source_id'] ?? null]), $row['view_tab'] ?? 'Exceptions'))];
        }
        $labels = ['created' => 'Pemeriksaan dibuat', 'submitted' => 'Diajukan', 'reviewed' => 'Diperiksa', 'approved' => 'Disetujui', 'returned' => 'Dikembalikan'];
        foreach ($report['sla'] ?? [] as $case) {
            foreach ($case['timestamps'] ?? [] as $stage => $timestamp) {
                $time = CarbonImmutable::parse($timestamp, 'UTC')->timezone('Asia/Jakarta');
                $activity[] = ['key' => $case['case_id'].':'.$stage, 'title' => ($labels[$stage] ?? 'Pemeriksaan diperbarui').' · '.strtoupper($case['module']),
                    'company' => $companies[$case['company_id']] ?? 'Perusahaan', 'time' => $time->format('d M H:i'), 'sort' => $time->getTimestamp(),
                    'url' => route('management.findings', ManagementPage::query($input, 'SLA'))];
            }
        }

        return compact('alerts', 'activity');
    }
}
