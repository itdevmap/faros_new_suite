<?php

namespace App\Services\Closing;

use App\Models\ClosingAutomaticSource;
use App\Models\Company;
use App\Models\SapDataSource;
use App\Models\User;
use Carbon\CarbonImmutable;
use DomainException;

/** Local immutable actual evidence; API collection runs in background, never from report requests. */
class ClosingAutomaticValidation
{
    public const STATUSES = ['SOURCE DATA VERIFIED', 'CALCULATION VERIFIED', 'SAP OFFICIAL REPORT MATCHED', 'MISMATCH', 'UNMAPPED', 'DATA INCOMPLETE', 'VALIDATION BLOCKED'];

    public function source(User $actor, SapDataSource $source, string $start, string $end): array
    {
        $identity = $source->only(['company_id', 'environment', 'company_db', 'version', 'is_active']);
        foreach (array_keys(ClosingAccess::TABS) as $type) {
            app(ClosingAccess::class)->authorize($actor, $type, [$source->company_id], true);
        }
        $audit = app(ClosingActualAudit::class)->source($actor, $source, $start, $end);
        $state = ClosingAutomaticSource::find($source->id)?->state ?? [];
        $out = ['company_id' => $source->company_id, 'source_id' => $source->id, 'company_db' => $source->company_db,
            'environment' => $source->environment, 'period_start' => $start, 'period_end' => $end, 'currency' => $audit['local_currency'] ?? null,
            'snapshot' => $audit['snapshot'] ?? null, 'opening_history_complete' => $audit['opening_history_complete'] ?? false,
            'coa_count' => $audit['coa_count'] ?? null, 'udf_distribution' => $audit['distribution'] ?? [], 'periods' => [],
            'official_report_matched' => false, 'financial_approval' => false, 'intercompany_elimination' => false];
        $scope = ['ids' => [$source->company_id], 'environment' => $source->environment, 'source_id' => $source->id];
        $data = app(ClosingSource::class)->load($scope, $start, $end, $out['currency'] ?? '');
        foreach ($audit['periods'] ?? [] as $month => $period) {
            $a = max($month.'-01', $start);
            $b = min(CarbonImmutable::parse($month.'-01')->endOfMonth()->toDateString(), $end);
            $sourceStatus = ! empty($period['unbalanced_journals']) ? 'MISMATCH' : ((! empty($audit['full_period_covered']) && $out['currency'] !== null) ? 'SOURCE DATA VERIFIED' : 'DATA INCOMPLETE');
            $report = app(ClosingReport::class)->build($data, ['start' => $a, 'end' => $b, 'coa' => []]);
            $checks = ['source_status' => $sourceStatus, 'journal_count' => $period['journal_count'], 'line_count' => $period['line_count'],
                'unbalanced_journals' => $period['unbalanced_journals'], 'pnl_origin_issues' => $period['pnl_journal_issues'],
                'cash_candidate_lines_without_assignments' => $period['cash_candidate_lines_without_assignments'], 'reports' => []];
            foreach (array_keys(ClosingAccess::TABS) as $type) {
                $ready = $sourceStatus === 'SOURCE DATA VERIFIED' && ! $data['issues'];
                $rows = [];
                $trend = null;
                $reason = null;
                if ($type === 'profit-loss') {
                    $ready = $ready && $report['plReady'] && $audit['definition_status'] !== 'provisional';
                    $reason = ! $ready ? 'CLOSING_PNL_MAPPING_OR_ORIGIN_UNPROVEN' : null;
                    if ($ready) {
                        foreach ($report['pl'] as $key => $amount) {
                            $rows[] = compact('key', 'amount');
                        }
                        foreach (['revenue', 'gross', 'operating', 'net'] as $key) {
                            $rows[] = ['key' => 'kpi:'.$key, 'amount' => $report['metrics'][$key]];
                        }
                        foreach (['gross_margin', 'operating_margin', 'net_margin'] as $key) {
                            $rows[] = ['key' => 'kpi:'.$key, 'amount' => $report['metrics'][$key], 'unit' => 'percent'];
                        }
                    }
                } elseif ($type === 'cash-flow') {
                    $ready = $ready && $report['cfReady'] && $report['cashReconciled'] && $report['cfClassificationComplete'];
                    $reason = ! $audit['cash_mapping_ready'] ? 'REPORT_CASH_FLOW_MAPPING_REQUIRED' : (! $report['cfClassificationComplete'] ? 'UNALLOCATED_CASH_FLOW' : (! $ready ? 'OPENING_OR_ASSIGNMENTS_INCOMPLETE' : null));
                    if ($ready) {
                        foreach ($report['cf'] as $key => $amount) {
                            $rows[] = compact('key', 'amount');
                        }
                        foreach (['opening', 'netCash', 'closing'] as $key) {
                            $rows[] = ['key' => $key, 'amount' => $report[$key]];
                        }
                    }
                } else {
                    if ($ready) {
                        $trend = app(ClosingTrendValidation::class)->rows($data, $a, $b, array_map('strval', array_keys($period['ledger'])));
                        $rows = $trend['rows'];
                        $ready = ! $trend['unavailable'];
                        $reason = $ready ? null : 'CLOSING_COA_BASIS_SIGN_OR_HISTORY_UNPROVEN';
                    } else {
                        $reason = 'CLOSING_LEDGER_INCOMPLETE';
                    }
                }
                $status = $ready ? 'CALCULATION VERIFIED' : ($sourceStatus !== 'SOURCE DATA VERIFIED' || $data['issues'] ? 'DATA INCOMPLETE' : ($type === 'cash-flow' && $audit['cash_mapping_ready'] ? 'DATA INCOMPLETE' : 'UNMAPPED'));
                if ($type === 'cash-flow' && $sourceStatus === 'SOURCE DATA VERIFIED' && ! $data['issues'] && $report['cfReady'] && ! $report['cfClassificationComplete']) {
                    $status = 'UNMAPPED';
                }
                $official = null;
                $expected = [];
                $stored = $state['official_reports'][$a.'|'.$b][$type] ?? [];
                $officialReason = $stored['reason'] ?? 'CLOSING_OFFICIAL_API_NOT_CONFIGURED';
                if ($ready && isset($stored['proof_id'])) {
                    try {
                        $official = app(ClosingOfficialReports::class)->read($actor, $source, $type, $stored['proof_id']);
                        $expected = app(ClosingOfficialReports::class)->context($source, $a, $b, $type, config('closing.official_queries.'.$source->id.'.'.$type));
                        if ($official['context'] !== $expected) {
                            throw new DomainException('CLOSING_OFFICIAL_API_CONTEXT_UNPROVEN');
                        }
                        $officialReason = null;
                    } catch (DomainException $e) {
                        $official = null;
                        $officialReason = $e->getMessage();
                    }
                }
                $comparison = $rows ? app(ClosingApiComparison::class)->compare($expected ?? [], $rows, $official) : [];
                $statuses = array_column($comparison, 'status');
                $officialStatus = in_array('MISMATCH', $statuses, true) ? 'MISMATCH' : ($statuses && count(array_unique($statuses)) === 1 && $statuses[0] === 'SAP OFFICIAL REPORT MATCHED' ? 'SAP OFFICIAL REPORT MATCHED' : (in_array('UNMAPPED', $statuses, true) ? 'UNMAPPED' : 'VALIDATION BLOCKED'));
                $checks['reports'][$type] = ['calculation_status' => $status, 'reason' => $reason, 'official_status' => $officialStatus,
                    'official_reason' => $officialReason, 'rows' => $comparison, 'metrics' => $type === 'profit-loss' && $ready ? $report['metrics'] : null,
                    'unallocated_journals' => $type === 'cash-flow' ? $report['unallocated_journals'] : null];
                if ($trend !== null) {
                    $checks['reports'][$type]['basis'] = $trend['basis'];
                    $checks['reports'][$type]['unavailable_coa'] = $trend['unavailable'];
                }
            }
            $out['periods'][$month] = $checks;
        }
        $officialStatuses = [];
        foreach ($out['periods'] as $period) {
            foreach ($period['reports'] as $report) {
                $officialStatuses[] = $report['official_status'];
            }
        }
        $out['official_report_matched'] = $officialStatuses && array_unique($officialStatuses) === ['SAP OFFICIAL REPORT MATCHED'];
        if ($source->fresh()->only(array_keys($identity)) !== $identity) {
            throw new DomainException('CLOSING_SOURCE_CHANGED');
        }
        foreach (array_keys(ClosingAccess::TABS) as $type) {
            app(ClosingAccess::class)->authorize($actor, $type, [$source->company_id], true);
        }

        return $out;
    }

    public function matrix(User $actor, string $environment, string $start, string $end): array
    {
        app(ClosingSyncPlanner::class)->months($start, $end);
        if (! in_array($environment, ['Testing', 'Production'], true)) {
            throw new DomainException('SAP_ENVIRONMENT_INVALID');
        }
        $out = [];
        foreach (Company::where('is_active', true)->orderBy('company_code')->get() as $company) {
            // Never expose even company metadata outside the actor's Closing scope.
            foreach (array_keys(ClosingAccess::TABS) as $tab) {
                app(ClosingAccess::class)->authorize($actor, $tab, [$company->id], true);
            }
            $sources = SapDataSource::where('company_id', $company->id)->where('environment', $environment)->where('is_active', true)->get();
            if ($sources->count() !== 1) {
                $out[] = ['company' => $company->company_code, 'company_db' => null, 'status' => 'VALIDATION BLOCKED', 'reason' => $sources->isEmpty() ? 'SOURCE_MISSING' : 'SOURCE_AMBIGUOUS'];

                continue;
            }
            $source = $sources->first();
            try {
                $out[] = ['company' => $company->company_code] + $this->source($actor, $source, $start, $end);
            } catch (DomainException $e) {
                $out[] = ['company' => $company->company_code, 'company_db' => $source->company_db, 'status' => 'VALIDATION BLOCKED', 'reason' => $e->getMessage()];
            }
        }

        return $out;
    }
}
