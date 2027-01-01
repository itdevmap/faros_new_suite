<?php

namespace App\Services\Closing;

use App\Models\ClosingCompositeSnapshot;
use App\Models\Company;
use App\Models\SapDataSource;
use App\Models\SapSnapshot;
use App\Models\User;
use App\Services\Reconciliation\SnapshotEvidence;
use App\Services\Closing\ClosingDecimal as D;
use Carbon\CarbonImmutable;
use DomainException;

/** Retained actual ledger diagnostics, never an official SAP report reconciliation. */
class ClosingActualAudit
{
    public function source(User $actor, SapDataSource $source, string $start, string $end): array
    {
        $this->authorize($actor, $source);
        $identity = $source->only(['id', 'company_id', 'environment', 'company_db', 'version', 'is_active']);
        $company = Company::findOrFail($source->company_id);
        $s = app(ClosingComposite::class)->select($source, $start, $end) ?? SapSnapshot::where('sap_data_source_id', $source->id)->where('company_id', $source->company_id)
            ->where('environment', $source->environment)->where('company_db', $source->company_db)
            ->orderByDesc('period_end')->orderByDesc('captured_at')->first();
        $out = ['source' => $identity, 'company' => $company->company_code, 'official_report_comparison' => false,
            'period_start' => $start, 'period_end' => $end, 'status' => 'DATA NOT AVAILABLE'];
        if (! $s) {
            return $out + ['reason' => 'SNAPSHOT_MISSING'];
        }
        $proof = $s instanceof ClosingCompositeSnapshot ? app(ClosingComposite::class)->integrity($s)
            : app(SnapshotEvidence::class)->readIntegrity($s->id, ['ChartOfAccounts', 'JournalEntries'], $s->period_end);
        $reader = app(ClosingSource::class);
        $definition = app(ClosingDefinition::class);
        $profile = $definition->profile($source);
        $out['snapshot'] = $s->only(['id', 'period_start', 'period_end', 'captured_at']);
        $out['coverage'] = $proof['coverage'];
        $out['full_period_covered'] = $s->period_start <= $start && $s->period_end >= $end;
        $out['opening_history_complete'] = app(ClosingReport::class)->historyComplete(['proof' => $proof, 'snapshot' => $s]);
        $out['local_currency'] = app(ClosingFactStore::class)->currency($source) ?? config('sap.local_currencies.'.$source->id) ?? $profile['local_currency'] ?? null;
        $out['definition_revision'] = $profile['revision'];
        $out['definition_status'] = $profile['status'];
        $out['definition_sha256'] = hash('sha256', json_encode($profile, JSON_THROW_ON_ERROR));
        $out['cash_mapping_ready'] = $definition->cashReady($profile['cash_flow'] ?? null);
        $accounts = [];
        $cashCandidates = [];
        $out['distribution'] = [];
        foreach ($reader->rows($s, 'ChartOfAccounts') as $p) {
            if (! is_string($p['Code'] ?? null) || isset($accounts[$p['Code']])) {
                throw new DomainException('CLOSING_AUDIT_COA_INVALID');
            }
            $mapping = $definition->account($p, $profile);
            $accounts[$p['Code']] = ['type' => $p['AccountType'] ?? null, 'group' => $mapping['pl_group'] ?? null,
                'pl_sign' => $mapping['pl_sign'] ?? -1, 'cash_account' => $p['CashAccount'] ?? null, 'cash_flow_relevant' => $p['CashFlowRelevant'] ?? null,
                'currency' => $p['AcctCurrency'] ?? null, 'cash_group' => $p[config('closing.automatic_cash_flow.group_field')] ?? null];
            if (($p['CashAccount'] ?? null) === 'tYES') {
                $cashCandidates[] = $p['Code'];
            }
            foreach (array_unique([...array_values(config('closing.udf_fields')), 'U_AA_GROUP_CF', 'AccountType', 'CashAccount', 'CashFlowRelevant', 'AcctCurrency']) as $field) {
                $value = ! array_key_exists($field, $p) ? '(missing)' : ($p[$field] === null ? '(null)' : (string) $p[$field]);
                $out['distribution'][$field][$value] = ($out['distribution'][$field][$value] ?? 0) + 1;
            }
        }
        $out['coa_count'] = count($accounts);
        $profile['cash_flow'] = app(ClosingCounterpartCashFlow::class)->resolve($profile['cash_flow'] ?? [], $accounts);
        $out['cash_mapping_ready'] = $definition->cashReady($profile['cash_flow']);
        $out['account_mapping'] = $accounts;
        $out['periods'] = [];
        for ($d = CarbonImmutable::parse($start)->startOfMonth(); $d->toDateString() <= $end; $d = $d->addMonth()) {
            $out['periods'][$d->format('Y-m')] = ['ledger' => [], 'journal_count' => 0, 'line_count' => 0, 'negative_debit_or_credit_lines' => 0,
                'unbalanced_journals' => 0, 'cash_candidate_lines' => 0, 'cash_candidate_lines_without_assignments' => 0,
                'pnl_journal_issues' => [], 'pnl_lines_omitted' => 0, 'pure_cash_candidate_transfers' => 0, 'assignment_count' => 0, 'assignment_fields' => [], 'document_types' => [], 'original_journal_types' => [], 'adjust_transactions' => [], 'auto_storno' => [], 'foreign_currencies' => [], 'dimensions_nonempty' => []];
        }
        $journals = [];
        foreach ($reader->rows($s, 'JournalEntries') as $j) {
            $date = substr($j['ReferenceDate'] ?? '', 0, 10);
            $parsed = \DateTimeImmutable::createFromFormat('!Y-m-d', $date);
            if (! $parsed || $parsed->format('Y-m-d') !== $date || $date < $s->period_start || $date > $s->period_end
                || ! isset($j['JdtNum']) || isset($journals[(string) $j['JdtNum']]) || ! is_array($j['JournalEntryLines'] ?? null)) {
                throw new DomainException('CLOSING_AUDIT_JOURNAL_INVALID');
            }
            $journals[(string) $j['JdtNum']] = true;
            if ($date < $start || $date > $end) {
                continue;
            }
            $month = substr($date, 0, 7);
            $p = &$out['periods'][$month];
            $p['journal_count']++;
            foreach (['document_types' => $j['DocumentType'] ?? '(null/missing)', 'original_journal_types' => $j['OriginalJournal'] ?? '(null/missing)',
                'adjust_transactions' => $j['AdjustTransaction'] ?? '(null/missing)', 'auto_storno' => $j['UseAutoStorno'] ?? '(null/missing)'] as $field => $value) {
                $p[$field][(string) $value] = ($p[$field][(string) $value] ?? 0) + 1;
            }
            $sum = '0.0000';
            $lineIds = [];
            foreach ($j['JournalEntryLines'] as $line) {
                $code = $line['AccountCode'] ?? null;
                if (! isset($accounts[$code], $line['Line_ID']) || isset($lineIds[(string) $line['Line_ID']])) {
                    throw new DomainException('CLOSING_AUDIT_LINE_INVALID');
                }
                $lineIds[(string) $line['Line_ID']] = true;
                $debit = D::of($line['Debit'] ?? null, 'sap');
                $credit = D::of($line['Credit'] ?? null, 'sap');
                $net = D::sub($debit, $credit);
                $sum = D::add($sum, $net);
                $p['line_count']++;
                if (D::cmp($debit, '0') < 0 || D::cmp($credit, '0') < 0) {
                    $p['negative_debit_or_credit_lines']++;
                }
                $p['ledger'][$code] ??= ['debit' => '0.0000', 'credit' => '0.0000', 'net_debit' => '0.0000', 'pnl_net_debit' => '0.0000', 'pnl_nonzero_lines' => 0, 'lines' => 0, 'nonzero_lines' => 0];
                $p['ledger'][$code]['debit'] = D::add($p['ledger'][$code]['debit'], $debit);
                $p['ledger'][$code]['credit'] = D::add($p['ledger'][$code]['credit'], $credit);
                $p['ledger'][$code]['net_debit'] = D::add($p['ledger'][$code]['net_debit'], $net);
                $p['ledger'][$code]['lines']++;
                if (D::cmp($net, '0') !== 0) {
                    $p['ledger'][$code]['nonzero_lines']++;
                    if ($accounts[$code]['group'] || in_array($accounts[$code]['type'], ['at_Revenues', 'at_Expenses'], true)) {
                        try {
                            $included = $definition->includePnlLine(['original_journal' => $j['OriginalJournal'] ?? null], $profile);
                        } catch (DomainException $e) {
                            $included = false;
                            $p['pnl_journal_issues'][$e->getMessage()] = true;
                        }
                        if ($included) {
                            $p['ledger'][$code]['pnl_net_debit'] = D::add($p['ledger'][$code]['pnl_net_debit'], $net);
                            $p['ledger'][$code]['pnl_nonzero_lines']++;
                        } else {
                            $p['pnl_lines_omitted']++;
                        }
                    }
                }
                $assignments = $line['CashFlowAssignments'] ?? [];
                if (! is_array($assignments)) {
                    throw new DomainException('CLOSING_AUDIT_ASSIGNMENT_INVALID');
                }
                $p['assignment_count'] += count($assignments);
                foreach ($assignments as $a) {
                    if (! is_array($a)) {
                        throw new DomainException('CLOSING_AUDIT_ASSIGNMENT_INVALID');
                    }
                    foreach (array_keys($a) as $key) {
                        $p['assignment_fields'][$key] = true;
                    }
                }
                if (in_array($code, $cashCandidates, true) && D::cmp($net, '0') !== 0) {
                    $p['cash_candidate_lines']++;
                    if (! $assignments) {
                        $p['cash_candidate_lines_without_assignments']++;
                    }
                }
                $fc = $line['FCCurrency'] ?? '(null)';
                $p['foreign_currencies'][$fc] = ($p['foreign_currencies'][$fc] ?? 0) + 1;
                foreach (['CostingCode', 'CostingCode2', 'CostingCode3', 'CostingCode4', 'CostingCode5'] as $dim) {
                    if (($line[$dim] ?? '') !== '') {
                        $p['dimensions_nonempty'][$dim] = ($p['dimensions_nonempty'][$dim] ?? 0) + 1;
                    }
                }
            }
            if (D::cmp($sum, '0') !== 0) {
                $p['unbalanced_journals']++;
            }
            if (app(ClosingCashTransfers::class)->internal($j, $cashCandidates)) {
                $p['pure_cash_candidate_transfers']++;
            }
            unset($p);
        }
        foreach ($out['periods'] as &$p) {
            $p['pl_groups_provisional'] = array_fill_keys(array_keys(ClosingReport::PL_GROUPS), '0.0000');
            $p['unmapped_posted_pl_accounts'] = [];
            foreach ($p['ledger'] as $code => $amounts) {
                $a = $accounts[$code];
                if ($a['group']) {
                    $amount = $a['pl_sign'] === 1 ? $amounts['pnl_net_debit'] : D::sub('0', $amounts['pnl_net_debit']);
                    $p['pl_groups_provisional'][$a['group']] = D::add($p['pl_groups_provisional'][$a['group']], $amount);
                } elseif (in_array($a['type'], ['at_Revenues', 'at_Expenses'], true) && $amounts['pnl_nonzero_lines'] > 0) {
                    $p['unmapped_posted_pl_accounts'][] = (string) $code;
                }
            }
            $p['metrics_available'] = ! $p['pnl_journal_issues'] && ! $p['unmapped_posted_pl_accounts'] && $out['full_period_covered'] && $out['local_currency'] !== null;
            $p['metrics'] = $p['metrics_available'] ? ClosingMath::pl($p['pl_groups_provisional']) : null;
            $p['assignment_fields'] = array_keys($p['assignment_fields']);
        }
        unset($p);
        if ($source->fresh()->only(array_keys($identity)) !== $identity) {
            throw new DomainException('CLOSING_SOURCE_CHANGED');
        }
        $this->authorize($actor, $source);
        $out['status'] = 'NEED CONFIRMATION';
        $out['reason'] = 'OFFICIAL_SAP_EXPORT_NOT_AVAILABLE';
        $out['cash_candidate_warning'] = 'CashAccount=tYES is diagnostic only, not a verified cash-account mapping; dimensions are not verified SBU mapping.';
        if (($profile['cash_flow']['allocation'] ?? null) === 'counterpart_udt') {
            $out['reason'] = 'AUTHORITATIVE_SAP_REPORT_API_NOT_AVAILABLE';
            $out['cash_candidate_warning'] = 'Finance confirmed CashAccount=tYES and the UDT policy; completeness and ambiguous journals still require review. SBU is per CompanyDB.';
        }

        return $out;
    }

    private function authorize(User $actor, SapDataSource $source): void
    {
        foreach (array_keys(ClosingAccess::TABS) as $tab) {
            app(ClosingAccess::class)->authorize($actor, $tab, [$source->company_id], true);
        }
    }
}
