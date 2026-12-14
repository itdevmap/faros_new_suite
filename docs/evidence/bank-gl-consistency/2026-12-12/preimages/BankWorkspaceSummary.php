<?php

namespace App\Services\Reconciliation;

use App\Models\{ApprovedStatementSnapshot, BankAccount, BankMatchCurrent, BankMatchResult, BankMatchingRun, BankTransaction, SapSnapshot, User};
use App\Services\AccessControl;
use App\Support\Decimal as D;
use Carbon\CarbonImmutable as C;
use DomainException;
use Illuminate\Support\Facades\DB;

/** Read-only, exclusive workbench status totals; never supplies financial approval inputs. */
class BankWorkspaceSummary
{
    public function read(User $actor, ?BankAccount $account, ?SapSnapshot $snapshot, string $cutoff, ?string $statementId = null, bool $deferBuild = false): array
    {
        if (! $account) { return $this->empty(true); }
        app(AccessControl::class)->authorize($actor, 'bank.match.view', $account->company_id);
        return DB::transaction(function () use ($actor, $account, $snapshot, $cutoff, $statementId, $deferBuild) {
            $context = $snapshot ? app(SnapshotEvidence::class)->publishedContext($snapshot->id, ['JournalEntries', 'ChartOfAccounts'], $cutoff) : null;
            if ($context) { app(BankReconciliation::class)->account($account->id, $context); }
            $reference = app(BankReferenceException::class)->current();
            $transactions = BankTransaction::where('company_id', $account->company_id)->where('bank_account_id', $account->id)->where('environment', $account->environment)->where('transaction_date', '<=', $cutoff)->when($snapshot, fn ($q) => $q->where('transaction_date', '>=', $snapshot->period_start));
            $totals = ['matched' => 0, 'review' => 0, 'unmatched' => 0, 'pending_approval' => 0, 'finalized' => 0, 'total' => (clone $transactions)->count()];
            $known = 0;
            $states = BankMatchCurrent::whereIn('bank_transaction_id', (clone $transactions)->select('id'));
            foreach ($states->orderBy('bank_transaction_id')->cursor()->chunk(250) as $chunk) {
                $chunk = $chunk->collect();
                app(BankMatchingState::class)->verifyMany($chunk);
                $results = BankMatchResult::whereIn('id', $chunk->pluck('bank_match_result_id')->filter())->get(['id', 'bank_matching_run_id'])->keyBy('id');
                $runs = BankMatchingRun::whereIn('id', $results->pluck('bank_matching_run_id')->unique())->get()->keyBy('id');
                foreach ($runs as $run) { app(SmartBankMatching::class)->runIntegrity($run); }
                foreach ($chunk as $state) {
                    if ($state->company_id !== $account->company_id || $state->sap_data_source_id !== $account->sap_data_source_id || $state->bank_account_id !== $account->id || $state->environment !== $account->environment) { throw new DomainException('BANK_MATCH_STATE_INTEGRITY'); }
                    $run = null;
                    if ($state->bank_match_result_id) {
                        $result = $results->get($state->bank_match_result_id);
                        $run = $result ? $runs->get($result->bank_matching_run_id) : null;
                        if (! $run || $run->company_id !== $account->company_id || $run->sap_data_source_id !== $account->sap_data_source_id || $run->bank_account_id !== $account->id || $run->environment !== $account->environment) { throw new DomainException('BANK_MATCH_STATE_INTEGRITY'); }
                    }
                    $stale = $run && ($run->sap_snapshot_id !== $snapshot?->id || $run->cutoff !== $cutoff || $run->source_version !== ($context['source']->version ?? null) || ! app(BankReferenceException::class)->same($run->policy['reference_exception'] ?? null, $reference));
                    $review = in_array($state->workflow_status, ['ON_HOLD', 'RETURNED', 'REJECTED'], true) || ($stale && $state->workflow_status !== 'FINALIZED');
                    if (! $review && $state->matching_status === 'MATCHED') {
                        $totals['matched']++;
                        $totals[$state->workflow_status === 'FINALIZED' ? 'finalized' : 'pending_approval']++;
                    } elseif (! $review && $state->matching_status === 'UNMATCHED') { $totals['unmatched']++; }
                    else { $totals['review']++; }
                    $known++;
                }
            }
            $totals['unmatched'] += $totals['total'] - $known;
            $summary = ['verified' => true, 'counts' => $totals, 'difference' => $this->difference($actor, $account, $snapshot, $cutoff, $statementId, $deferBuild), 'window' => [$snapshot?->period_start, $cutoff]];
            return $summary;
        }, 3);
    }

    public function empty(bool $verified = false): array
    {
        return ['verified' => $verified, 'counts' => array_fill_keys(['matched', 'review', 'unmatched', 'pending_approval', 'finalized', 'total'], $verified ? 0 : null), 'difference' => ['available' => false, 'comparison' => null, 'trend' => null, 'reason' => 'Bukti bank dan SAP pada periode yang sama belum lengkap.'], 'window' => [null, null]];
    }

    private function difference(User $actor, BankAccount $account, ?SapSnapshot $snapshot, string $cutoff, ?string $statementId, bool $deferBuild): array
    {
        $empty = $this->empty()['difference'];
        if (! $snapshot) { return $empty; }
        $query = ApprovedStatementSnapshot::where('bank_account_id', $account->id)->where('company_id', $account->company_id)->where('environment', $account->environment)->where('currency_code', $account->currency_code)->where('period_start', '>=', $snapshot->period_start)->where('period_end', '<=', $cutoff);
        $statement = $statementId ? (clone $query)->whereKey($statementId)->first() : (clone $query)->orderByDesc('period_end')->orderByDesc('approved_at')->first();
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
        $start = C::parse($statement->period_start); $end = C::parse($statement->period_end);
        $previousEnd = $start->subDay();
        $previousStart = $start->day === 1 && $end->isLastOfMonth() && $start->format('Y-m') === $end->format('Y-m') ? $previousEnd->startOfMonth() : $previousEnd->subDays((int) $start->diffInDays($end));
        $previous = (clone $query)->where('period_start', $previousStart->toDateString())->where('period_end', $previousEnd->toDateString())->orderByDesc('approved_at')->first();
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
