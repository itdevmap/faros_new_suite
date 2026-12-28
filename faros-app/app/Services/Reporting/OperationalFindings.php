<?php

namespace App\Services\Reporting;

use App\Models\ApprovedStatementSnapshot;
use App\Models\BankAccount;
use App\Models\SapDataSource;
use App\Models\User;
use App\Services\AccessControl;
use App\Services\Reconciliation\BankDisplayReadScope;
use App\Services\Reconciliation\DashboardDocumentPortfolio;
use App\Services\WorkingCapital\CashEvidence;
use App\Support\InlineDisplayRead;
use App\Support\ManagementPage;
use Carbon\CarbonImmutable;
use DomainException;

/** Current operational follow-up, kept separate from approved cash and GL-closing evidence. */
class OperationalFindings
{
    public function read(User $actor, array $input, ?array $portfolio = null, array $report = [], bool $includeClosingBalances = false): array
    {
        return app(BankDisplayReadScope::class)->run(fn () => $this->readScope($actor, $input, $portfolio, $report, $includeClosingBalances));
    }

    private function readScope(User $actor, array $input, ?array $portfolio, array $report, bool $includeClosingBalances): array
    {
        foreach ($input['company_ids'] as $company) {
            app(AccessControl::class)->authorize($actor, 'reports.view', (int) $company);
        }
        foreach ($portfolio ?? [] as $module) {
            if (! empty($module['verified_sources']) && empty($module['source_summaries'])) {
                $portfolio = null;
                break;
            }
        }
        $portfolio ??= InlineDisplayRead::run(fn () => app(DashboardDocumentPortfolio::class)->read($actor, $input, prepare: false));
        $banks = $report['banks'] ?? [];
        if ($includeClosingBalances || ! $banks || array_filter($banks, fn ($bank) => ! array_key_exists('period_covered', $bank))) {
            $banks = $this->bankCoverage($actor, $input, $includeClosingBalances);
        }

        return $this->compose($input, $portfolio, $banks, $report['exceptions'] ?? []);
    }

    public function compose(array $input, array $portfolio, array $banks, array $legacy = []): array
    {
        $findings = $documents = [];
        foreach ($banks as $bank) {
            if (! in_array($bank['company_id'], $input['company_ids'], true)
                || ! empty($input['source_id']) && (int) $input['source_id'] !== ($bank['source_id'] ?? null)) {
                throw new DomainException('REPORT_SOURCE_SCOPE');
            }
            $reason = $bank['reason'] ?? (empty($bank['period_covered']) ? 'BANK_PERIOD_COVERAGE_MISSING' : null);
            if ($reason) {
                $findings[] = ['company_id' => $bank['company_id'], 'module' => 'bank', 'entity_id' => $bank['account_id'],
                    'source_id' => $bank['source_id'] ?? null, 'reason' => $reason, 'count' => 1,
                    'display_reason' => ManagementPage::reason($reason), 'badge' => 'Perlu bukti'];
            }
        }
        foreach (['ar', 'ap'] as $module) {
            $p = $portfolio[$module] ?? [];
            if (empty($p['enabled']) || ($p['status'] ?? null) === 'NOT_AUTHORIZED') {
                continue;
            }
            foreach ($p['source_summaries'] ?? [] as $source) {
                if (! in_array($source['company_id'], $input['company_ids'], true)
                    || ! empty($input['source_id']) && (int) $input['source_id'] !== $source['source_id']) {
                    throw new DomainException('REPORT_SOURCE_SCOPE');
                }
                $requested = $input[$module.'_control'] ?? null;
                $controls = $source['controls'];
                $selected = ! $requested || count($controls) === 1 && in_array($requested, $controls, true);
                $documents[] = ['module' => $module, 'company_id' => $source['company_id'], 'source_id' => $source['source_id'],
                    'company_db' => $source['company_db'], 'snapshot_id' => $source['snapshot_id'],
                    'control' => $requested ?: (count($controls) === 1 ? $controls[0] : null), 'controls' => $controls,
                    'control_mode' => $requested ? 'selected' : 'automatic', 'complete' => $selected && $source['unknown'] === 0 && empty($source['unclassified']),
                    'reason' => $selected ? ($source['unknown'] || ! empty($source['unclassified']) ? 'DOCUMENT_BALANCE_UNVERIFIED' : null) : 'REPORT_CONTROL_SCOPE_UNAVAILABLE',
                    'open_amount' => $selected ? $source['amount'] : null, 'difference' => null,
                    'documents' => $selected ? $source['documents'] : null, 'unknown' => $selected ? $source['unknown'] : null,
                    'basis' => 'verified_invoice_analysis', 'open_count' => $source['open_count']];
                if (! $selected) {
                    $findings[] = ['company_id' => $source['company_id'], 'module' => $module, 'source_id' => $source['source_id'],
                        'entity_id' => $source['source_id'], 'reason' => 'REPORT_CONTROL_SCOPE_UNAVAILABLE', 'count' => null,
                        'display_reason' => ManagementPage::reason('REPORT_CONTROL_SCOPE_UNAVAILABLE'), 'badge' => 'Periksa filter'];

                    continue;
                }
                foreach (['open_count' => 'DOCUMENT_OPEN', 'closed_unmatched' => 'DOCUMENT_CLOSED_CHECK',
                    'unknown' => 'DOCUMENT_BALANCE_UNVERIFIED', 'unclassified' => 'DOCUMENT_CURRENCY_UNCLASSIFIED', 'discrepancy' => 'DOCUMENT_DISCREPANCY'] as $field => $reason) {
                    if (($source[$field] ?? 0) <= 0) {
                        continue;
                    }
                    $count = (int) $source[$field];
                    $findings[] = ['company_id' => $source['company_id'], 'module' => $module, 'source_id' => $source['source_id'],
                        'entity_id' => $source['source_id'], 'reason' => $reason, 'count' => $count,
                        'display_reason' => $count.' invoice '.strtoupper($module).' · '.ManagementPage::reason($reason),
                        'badge' => $reason === 'DOCUMENT_OPEN' ? 'Open' : 'Perlu diperiksa'];
                }
            }
            $missingScopes = array_filter($p['source_scopes'] ?? [], fn ($source) => ! isset($p['source_summaries'][$source['source_id']]));
            if (! $missingScopes && ($p['status'] ?? null) === 'WAITING_SOURCE' && empty($p['source_summaries'])) {
                $missingScopes = array_map(fn ($company) => ['company_id' => $company, 'source_id' => null], $input['company_ids']);
            }
            foreach ($missingScopes as $missing) {
                $findings[] = ['company_id' => $missing['company_id'], 'module' => $module, 'entity_id' => $missing['source_id'],
                    'source_id' => $missing['source_id'],
                    'reason' => 'DOCUMENT_ANALYSIS_NOT_READY', 'count' => null,
                    'display_reason' => strtoupper($module).' · hasil analisis belum lengkap untuk periode ini', 'badge' => 'Perlu bukti'];
            }
        }
        foreach (ManagementPage::actionable($legacy) as $row) {
            // Bank coverage above and AR/AP analysis replace their legacy report-filter warnings.
            if (str_starts_with($row['reason'], 'WORKFLOW_') || $row['module'] === 'scope') {
                $findings[] = $row + ['display_reason' => ManagementPage::reason($row['reason']), 'badge' => 'Perlu diperiksa'];
            }
        }
        $unique = [];
        foreach ($findings as $row) {
            $key = json_encode([$row['company_id'], $row['module'], $row['entity_id'], $row['reason']], JSON_THROW_ON_ERROR);
            $unique[$key] = $row;
        }

        return ['version' => 'operational-findings-v1', 'documents' => $documents, 'exceptions' => array_values($unique), 'banks' => $banks];
    }

    public function dashboardAlerts(array $findings): array
    {
        $alerts = $banks = [];
        foreach ($findings as $row) {
            if ($row['module'] !== 'bank' || str_starts_with($row['reason'], 'WORKFLOW_')) {
                $alerts[] = $row;

                continue;
            }
            $key = $row['company_id'].'|'.($row['source_id'] ?? '');
            $banks[$key] ??= $row + ['accounts' => 0];
            $banks[$key]['accounts']++;
        }
        foreach ($banks as $row) {
            $row['display_reason'] = $row['accounts'].' rekening · kelengkapan bukti bank perlu diperiksa';
            $row['reason'] = 'BANK_EVIDENCE_GAPS';
            $row['entity_id'] = null;
            $row['count'] = $row['accounts'];
            $row['view_tab'] = 'Exceptions';
            $alerts[] = $row;
        }

        return $alerts;
    }

    private function bankCoverage(User $actor, array $input, bool $includeClosingBalances): array
    {
        foreach ($input['company_ids'] as $company) {
            foreach (['bank.match.view', 'bank.statement.view'] as $right) {
                app(AccessControl::class)->authorize($actor, $right, (int) $company);
            }
        }
        $accounts = BankAccount::whereIn('company_id', $input['company_ids'])->where('environment', $input['environment'])
            ->where('currency_code', $input['currency'])->where('is_active', true)
            ->when($input['source_id'] ?? null, fn ($query, $source) => $query->where('sap_data_source_id', $source))->orderBy('id')->limit(101)->get();
        if ($accounts->count() > 100) {
            throw new DomainException('REPORT_MASTER_LIMIT');
        }
        $sources = SapDataSource::whereIn('company_id', $input['company_ids'])->where('environment', $input['environment'])
            ->where('is_active', true)->pluck('company_id', 'id');
        $statements = ApprovedStatementSnapshot::whereIn('bank_account_id', $accounts->modelKeys())
            ->whereIn('company_id', $input['company_ids'])->where('environment', $input['environment'])->where('currency_code', $input['currency'])
            ->where('period_start', '<=', $input['cutoff'])->where('period_end', '>=', $input['period_start'])
            ->orderBy('period_start')->orderBy('id')->limit(10001)->get()->groupBy('bank_account_id');
        if ($statements->flatten(1)->count() > 10000) {
            throw new DomainException('REPORT_STATEMENT_LIMIT');
        }
        $banks = [];
        foreach ($accounts as $account) {
            if ($sources->get($account->sap_data_source_id) !== $account->company_id) {
                $banks[] = ['account_id' => $account->id, 'company_id' => $account->company_id, 'source_id' => null,
                    'period_covered' => false, 'reason' => 'BANK_SOURCE_MAPPING_INVALID'];

                continue;
            }
            $cursor = $input['period_start'];
            $rows = $statements->get($account->id, collect());
            $proofs = [];
            $gaps = $periods = [];
            $closing = null;
            $movement = $includeClosingBalances ? new BankStatementPeriodMovement($input['period_start'], $input['cutoff']) : null;
            $reason = $rows->isEmpty() ? 'CASH_STATEMENT_MISSING' : null;
            try {
                foreach ($rows as $statement) {
                    $payload = app(CashEvidence::class)->statement($statement);
                    if ($movement && $payload['period_start'] === $statement->period_start && $payload['period_end'] === $statement->period_end) {
                        $movement->add($payload);
                    }
                    if ($includeClosingBalances && $statement->period_end === $input['cutoff']
                        && ($closing === null || $statement->approved_at > $closing['approved_at'])) {
                        $closing = ['bank' => $payload['closing_balance'], 'statement_id' => $statement->id, 'approved_at' => $statement->approved_at];
                    }
                    $proofs[] = ['id' => $statement->id, 'hash' => $statement->content_hash];
                    $from = max($statement->period_start, $input['period_start']);
                    $to = min($statement->period_end, $input['cutoff']);
                    $periods[] = ['from' => $from, 'to' => $to];
                    if ($from > $cursor) {
                        $gaps[] = ['from' => $cursor, 'to' => CarbonImmutable::parse($from)->subDay()->toDateString()];
                    }
                    $cursor = max($cursor, CarbonImmutable::parse($to)->addDay()->toDateString());
                }
            } catch (DomainException) {
                $reason = 'BANK_STATEMENT_UNVERIFIED';
            }
            if ($cursor <= $input['cutoff']) {
                $gaps[] = ['from' => $cursor, 'to' => $input['cutoff']];
            }
            $banks[] = ['account_id' => $account->id, 'company_id' => $account->company_id, 'source_id' => $account->sap_data_source_id,
                'label' => $account->bank_code.' · ••••'.$account->last_six, 'gl_account' => $account->gl_account,
                'period_covered' => ! $gaps && ! $reason, 'reason' => $reason, 'statement_proofs' => $proofs,
                'periods' => $periods, 'missing_periods' => $gaps]
                + ($closing && ! $reason ? ['at_cutoff' => ['bank' => $closing['bank'], 'statement_id' => $closing['statement_id'],
                    'movement' => $movement->summarize($closing['bank'])]] : []);
        }

        return $banks;
    }
}
