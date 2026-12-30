<?php

namespace App\Services\Reconciliation;

use App\Models\{ApprovedStatementSnapshot, BankAccount, BankMatchCurrent, BankMatchResult, BankMatchingRun, BankTransaction, SapSnapshot, User};
use App\Services\AccessControl;
use App\Support\Decimal as D;
use Carbon\CarbonImmutable as C;
use DomainException;

/** Read-only, exclusive workbench status totals; never supplies financial approval inputs. */
class BankWorkspaceSummary
{
    public function read(User $actor, ?BankAccount $account, ?SapSnapshot $snapshot, string $cutoff, ?string $statementId = null, bool $deferBuild = false, bool $deferOtherAccounts = false, ?string $periodStart = null): array
    {
        if (! $account) { return $this->empty(true); }
        app(AccessControl::class)->authorize($actor, 'bank.match.view', $account->company_id);
        return app(BankDisplayReadScope::class)->run(function () use ($actor, $account, $snapshot, $cutoff, $statementId, $deferBuild, $deferOtherAccounts, $periodStart) {
            $context = $snapshot ? app(SnapshotEvidence::class)->publishedContext($snapshot->id, ['JournalEntries', 'ChartOfAccounts'], $cutoff) : null;
            if ($context) { $account = app(BankReconciliation::class)->account($account->id, $context); }
            $reference = app(BankReferenceException::class)->current();
            $matchingState = app(BankMatchingState::class);
            $transactions = BankTransaction::where('company_id', $account->company_id)->where('bank_account_id', $account->id)->where('environment', $account->environment)->where('transaction_date', '<=', $cutoff)->when($snapshot, fn ($q) => $q->where('transaction_date', '>=', $snapshot->period_start));
            if ($periodStart !== null) {
                $transactions->where('transaction_date', '>=', $periodStart);
            }
            $totals = ['matched' => 0, 'review' => 0, 'unmatched' => 0, 'pending_approval' => 0, 'finalized' => 0, 'total' => (clone $transactions)->count()];
            $known = 0;
            $states = BankMatchCurrent::whereIn('bank_transaction_id', (clone $transactions)->select('id'));
            foreach ($states->orderBy('bank_transaction_id')->cursor()->chunk(250) as $chunk) {
                $chunk = $chunk->collect();
                $matchingState->verifyMany($chunk);
                $retained = app(BankMatchedContinuity::class)->retained($account, $context, $cutoff, $reference, $chunk);
                $results = BankMatchResult::whereIn('id', $chunk->pluck('bank_match_result_id')->filter())->get(['id', 'bank_matching_run_id', 'reason_code'])->keyBy('id');
                $runs = BankMatchingRun::whereIn('id', $results->pluck('bank_matching_run_id')->unique())->get()->keyBy('id');
                foreach ($runs as $run) { app(SmartBankMatching::class)->runIntegrity($run); }
                foreach ($chunk as $state) {
                    if ($state->company_id !== $account->company_id || $state->sap_data_source_id !== $account->sap_data_source_id || $state->bank_account_id !== $account->id || $state->environment !== $account->environment) { throw new DomainException('BANK_MATCH_STATE_INTEGRITY'); }
                    $run = null;
                    $result = null;
                    if ($state->bank_match_result_id) {
                        $result = $results->get($state->bank_match_result_id);
                        $run = $result ? $runs->get($result->bank_matching_run_id) : null;
                        if (! $run || $run->company_id !== $account->company_id || $run->sap_data_source_id !== $account->sap_data_source_id || $run->bank_account_id !== $account->id || $run->environment !== $account->environment) { throw new DomainException('BANK_MATCH_STATE_INTEGRITY'); }
                    }
                    $stale = $run && ! isset($retained[$state->bank_transaction_id]) && (! $matchingState->usesEvidence($run, $context, $reference)
                        || ($result->reason_code === 'GROUP_EXACT_PROVISIONAL' && $run->status !== 'completed'));
                    $review = in_array($state->workflow_status, ['ON_HOLD', 'RETURNED', 'REJECTED'], true) || ($stale && $state->workflow_status !== 'FINALIZED');
                    if (! $review && $state->matching_status === 'MATCHED') {
                        $totals['matched']++;
                        if ($state->workflow_status === 'ALLOCATED') { $totals['allocated'] = ($totals['allocated'] ?? 0) + 1; }
                        else { $totals[$state->workflow_status === 'FINALIZED' ? 'finalized' : 'pending_approval']++; }
                    } elseif (! $review && $state->matching_status === 'UNMATCHED') { $totals['unmatched']++; }
                    else { $totals['review']++; }
                    $known++;
                }
            }
            $totals['unmatched'] += $totals['total'] - $known;
            $summary = ['verified' => true, 'counts' => $totals, 'difference' => $this->difference($actor, $account, $snapshot, $cutoff, $statementId, $deferBuild, $context ? app(SapActivityWindow::class)->start($context) : null), 'window' => [$periodStart ?? $snapshot?->period_start, $cutoff]];
            $summary['movement_overview'] = $snapshot ? $this->movementOverview($actor, $account, $snapshot, $cutoff,
                $summary['difference'], $context ? app(SapActivityWindow::class)->start($context) : null, $deferOtherAccounts) : null;
            return $summary;
        }, 3);
    }

    private function movementOverview(User $actor, BankAccount $selected, SapSnapshot $snapshot, string $cutoff, array $selectedDifference, ?string $activityStart, bool $deferOtherAccounts): array
    {
        $accounts = BankAccount::where('company_id', $selected->company_id)->where('sap_data_source_id', $snapshot->sap_data_source_id)
            ->where('environment', $snapshot->environment)->where('is_active', true)->orderBy('bank_code')->orderBy('id')->get();
        $frequency = $accounts->filter(fn($a) => $a->gl_account)->groupBy(fn($a) => $a->currency_code.'|'.$a->gl_account)->map->count();
        $rows = []; $pending = false;
        foreach ($accounts as $a) {
            // Probe authenticated daily evidence even on initial navigation. A cold
            // read still queues its build; a warm account must not flash unavailable.
            $difference = $a->id === $selected->id ? $selectedDifference
                : $this->difference($actor, $a, $snapshot, $cutoff, null, true, $activityStart, includeTrend: false);
            $pending = $pending || ($difference['reason_code'] ?? null) === 'BANK_PROJECTION_PENDING' || !empty($difference['comparison']['refreshing']);
            $shared = ($frequency[$a->currency_code.'|'.$a->gl_account] ?? 0) > 1;
            $window = $difference['comparison']['window'] ?? null;
            $value = $difference['available'] ? $difference['comparison']['movement_difference'] : null;
            $rows[] = ['account_id' => $a->id, 'bank' => $a->bank_code, 'last_six' => $a->last_six,
                'currency' => $a->currency_code, 'window' => $window, 'difference' => $value,
                'statement_id' => $difference['statement_id'] ?? null, 'shared_coa' => $shared,
                'refreshing' => !empty($difference['comparison']['refreshing']), 'prepared_at' => $difference['comparison']['prepared_at'] ?? null,
                'reason' => $shared ? 'COA dipakai beberapa rekening; total tidak dijumlahkan' : ($difference['reason'] ?? null)];
        }
        $available = count(array_filter($rows, fn($r) => $r['difference'] !== null && ! $r['shared_coa']));
        return ['rows' => $rows, 'groups' => $this->movementGroups($rows), 'count' => count($rows), 'available' => $available,
            'pending' => $pending, 'company_id' => $selected->company_id, 'source_id' => $snapshot->sap_data_source_id];
    }

    /** Pure display arithmetic; never reads or authorizes financial records. */
    public function movementGroups(array $rows): array
    {
        $groups = [];
        foreach ($rows as $row) {
            $window = $row['window']; $value = $row['difference'];
            if ($window && $value !== null && ! $row['shared_coa']) {
                $key = $row['currency'].'|'.implode('|', $window);
                $groups[$key] ??= ['currency' => $row['currency'], 'window' => $window, 'count' => 0, 'net' => '0.0000', 'absolute' => '0.0000'];
                $groups[$key]['count']++;
                $groups[$key]['net'] = D::add($groups[$key]['net'], $value);
                $groups[$key]['absolute'] = D::add($groups[$key]['absolute'], D::abs($value));
            }
        }
        foreach ($groups as &$group) {
            $currencyRows = array_filter($rows, fn($r) => $r['currency'] === $group['currency']);
            $group['complete'] = $group['count'] === count($currencyRows);
        }
        unset($group);
        return array_values($groups);
    }

    public function empty(bool $verified = false): array
    {
        return ['verified' => $verified, 'counts' => array_fill_keys(['matched', 'review', 'unmatched', 'pending_approval', 'finalized', 'total'], $verified ? 0 : null), 'difference' => ['available' => false, 'comparison' => null, 'trend' => null, 'reason' => 'Bukti bank dan SAP pada periode yang sama belum lengkap.'], 'window' => [null, null]];
    }

    private function difference(User $actor, BankAccount $account, ?SapSnapshot $snapshot, string $cutoff, ?string $statementId, bool $deferBuild, ?string $activityStart, bool $includeTrend = true): array
    {
        $empty = $this->empty()['difference'];
        if (! $snapshot) { return $empty; }
        $query = ApprovedStatementSnapshot::where('bank_account_id', $account->id)->where('company_id', $account->company_id)->where('environment', $account->environment)->where('currency_code', $account->currency_code)->where('period_start', '>=', $activityStart ?? $snapshot->period_start)->where('period_end', '<=', $cutoff);
        $statement = $statementId ? (clone $query)->whereKey($statementId)->first() : (clone $query)->orderByDesc('period_end')->orderByDesc('approved_at')->orderBy('id')->first();
        if (! $statement) { return $empty; }
        try {
            $engine = app(BankReconciliation::class);
            $comparison = $engine->displayComparison($actor, $account->id, $snapshot->id, $statement->id, $statement->period_end, $cutoff, deferBuild: $deferBuild);
        } catch (\Illuminate\Contracts\Cache\LockTimeoutException $e) {
            return array_replace($empty, ['reason' => 'Ringkasan sedang disiapkan. Muat ulang sesaat lagi.', 'reason_code' => 'BANK_MONITOR_BUSY']);
        } catch (DomainException $e) {
            return array_replace($empty, ['reason_code' => $e->getMessage()], match ($e->getMessage()) {
                'BANK_PROJECTION_PENDING' => ['reason' => 'Bukti sumber sedang disiapkan oleh worker. Halaman tetap dapat digunakan.'],
                'BANK_PROJECTION_WORKER_REQUIRED' => ['reason' => 'Worker rekonsiliasi perlu diaktifkan; bukti belum tersedia.'],
                default => [],
            });
        }
        $trend = null;
        $previous = null;
        if ($includeTrend) {
            $start = C::parse($statement->period_start); $end = C::parse($statement->period_end);
            $previousEnd = $start->subDay();
            $previousStart = $start->day === 1 && $end->isLastOfMonth() && $start->format('Y-m') === $end->format('Y-m') ? $previousEnd->startOfMonth() : $previousEnd->subDays((int) $start->diffInDays($end));
            $previous = (clone $query)->where('period_start', $previousStart->toDateString())->where('period_end', $previousEnd->toDateString())->orderByDesc('approved_at')->orderBy('id')->first();
        }
        if ($previous) {
            try {
                $before = $engine->displayComparison($actor, $account->id, $snapshot->id, $previous->id, $previous->period_end, $cutoff, deferBuild: $deferBuild);
                if (D::cmp(D::abs($before['movement_difference']), '0') !== 0) {
                    $delta = D::sub(D::abs($comparison['movement_difference']), D::abs($before['movement_difference']));
                    $trend = ['direction' => D::cmp($delta, '0'), 'percent' => bcdiv(bcmul($delta, '100', 4), D::abs($before['movement_difference']), 1), 'previous_difference' => $before['movement_difference'], 'window' => $before['window']];
                }
            } catch (DomainException|\Illuminate\Contracts\Cache\LockTimeoutException $e) { /* Missing prior proof never fabricates a percentage. */ }
        }
        return ['available' => true, 'comparison' => $comparison, 'statement_id' => $statement->id, 'currency' => $account->currency_code, 'trend' => $trend, 'reason' => null];
    }
}
