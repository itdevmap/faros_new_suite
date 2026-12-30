<?php

namespace App\Services\Reconciliation;

use App\Models\ApprovedStatementSnapshot;
use App\Models\AuditEvent;
use App\Models\BankAccount;
use App\Models\BankAllocation;
use App\Models\BankStatement;
use App\Models\BankTransaction;
use App\Models\ReconciliationCase;
use App\Models\ReconciliationSnapshot;
use App\Services\Parsing\StatementEvidence;
use App\Services\Parsing\StatementValidation;
use App\Support\Decimal as D;
use DomainException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class BankReconciliation
{
    public function account(int $id, array $e): BankAccount
    {
        $a = BankAccount::whereKey($id)->where('is_active', true)->firstOrFail();
        $s = $e['snapshot'];
        if ($a->company_id !== $s->company_id || $a->sap_data_source_id !== $s->sap_data_source_id || $a->environment !== $s->environment || ! $a->gl_account) {
            throw new DomainException('BANK_ACCOUNT_MAPPING_REQUIRED');
        }

        return $a;
    }

    public function lines(array $e, BankAccount $a, string $cutoff): array
    {
        $activityStart=app(SapActivityWindow::class)->start($e);
        if($cutoff<$activityStart)throw new DomainException('BANK_TRANSACTION_WINDOW');
        $coa = collect($e['objects']['ChartOfAccounts'] ?? [])->firstWhere('Code', $a->gl_account);
        $accountCurrency = $coa['AcctCurrency'] ?? $coa['Currency'] ?? null;
        $conflict = isset($coa['AcctCurrency'], $coa['Currency']) && $coa['AcctCurrency'] !== $coa['Currency'];
        if (! $coa || $conflict || ! is_string($accountCurrency) || ! in_array($accountCurrency, [$a->currency_code, '##'], true)) {
            throw new DomainException('BANK_GL_CURRENCY_UNPROVEN');
        }
        // The registered account is the bank currency authority. A matching
        // fixed-currency SAP GL proves the same basis without a duplicate env entry.
        // Multi-currency GLs still need an explicit line currency or known local basis.
        $localBasis = app(BankCurrencyBasis::class)->local($e, $a);
        $lines = [];
        $scanned = 0;
        foreach ($e['objects']['JournalEntries'] as $je) {
            $date = substr($je['ReferenceDate'] ?? '', 0, 10);
            if ($date > $cutoff || $date < $activityStart) {
                continue;
            }
            if (! isset($je['JdtNum']) || ! is_array($je['JournalEntryLines'] ?? null)) {
                throw new DomainException('BANK_JOURNAL_INCOMPLETE');
            }
            foreach ($je['JournalEntryLines'] as $line) {
                if (++$scanned > 50000) {
                    throw new DomainException('BANK_JOURNAL_LINE_LIMIT');
                }
                if (($line['AccountCode'] ?? null) !== $a->gl_account) {
                    continue;
                }
                if (! isset($line['Line_ID'],$line['Debit'],$line['Credit']) || ! is_int($line['Line_ID']) || $line['Line_ID'] < 0) {
                    throw new DomainException('BANK_JOURNAL_INCOMPLETE');
                }
                $currency = $line['FCCurrency'] ?? null;
                if ($currency !== null && $currency !== '' && $currency !== $a->currency_code) {
                    throw new DomainException('BANK_GL_CURRENCY_UNPROVEN');
                }
                if (! $currency) {
                    if ($localBasis !== true) {
                        throw new DomainException('BANK_GL_CURRENCY_UNPROVEN');
                    }
                    // A missing FC label cannot conceal an actual foreign amount.
                    foreach (['FCDebit', 'FCCredit'] as $field) {
                        if (isset($line[$field]) && D::cmp(D::of($line[$field], 'sap', false), '0') !== 0) {
                            throw new DomainException('BANK_GL_CURRENCY_UNPROVEN');
                        }
                    }
                }
                // For explicit foreign-currency lines use FC amounts; local-currency account uses LC amounts.
                $debit = D::of($currency ? ($line['FCDebit'] ?? null) : $line['Debit'], 'sap', false);
                $credit = D::of($currency ? ($line['FCCredit'] ?? null) : $line['Credit'], 'sap', false);
                if (D::cmp($debit, '0') && D::cmp($credit, '0')) {
                    throw new DomainException('BANK_JOURNAL_AMBIGUOUS');
                }
                $signed = D::sub($debit, $credit);
                if (D::cmp($signed, '0') === 0) {
                    continue;
                }
                $key = (string) $je['JdtNum'].':'.$line['Line_ID'];
                if (isset($lines[$key])) {
                    throw new DomainException('BANK_JOURNAL_DUPLICATE');
                }
                $lines[$key] = ['key' => $key, 'journal_key' => (string) $je['JdtNum'], 'line_id' => $line['Line_ID'], 'date' => $date, 'currency' => $a->currency_code, 'amount_basis' => $currency ? 'foreign' : 'local', 'signed' => $signed, 'amount' => D::abs($signed), 'reference' => (string) ($line['Reference1'] ?? $je['Reference'] ?? ''), 'description' => (string) ($line['LineMemo'] ?? $je['Memo'] ?? '')];
            }
        }

        return $lines;
    }

    public function bank(BankTransaction $tx, string $cutoff): array
    {
        if ($tx->transaction_date > $cutoff) {
            throw new DomainException('BANK_TRANSACTION_AFTER_CUTOFF');
        }
        $a = BankAccount::whereKey($tx->bank_account_id)->where('is_active', true)->firstOrFail();
        if ($tx->company_id !== $a->company_id || $tx->environment !== $a->environment || $tx->currency_code !== $a->currency_code) {
            throw new DomainException('BANK_TRANSACTION_NAMESPACE');
        }
        $snap = ApprovedStatementSnapshot::findOrFail($tx->approved_statement_snapshot_id);
        $s = BankStatement::findOrFail($snap->bank_statement_id);
        if ($s->status !== 'approved' || $snap->company_id !== $a->company_id || $snap->bank_account_id !== $a->id || $snap->environment !== $a->environment || ! hash_equals($snap->content_hash, app(SnapshotEvidence::class)->hash($snap->payload))) {
            throw new DomainException('BANK_STATEMENT_EVIDENCE');
        }
        $checked = app(StatementEvidence::class)->check($s);
        if (! $checked['validation']['validated']) {
            throw new DomainException('BANK_STATEMENT_EVIDENCE');
        }
        $link = DB::table('statement_transaction_links')->where('approved_statement_snapshot_id', $snap->id)->where('bank_transaction_id', $tx->id)->first();
        $original = $link ? collect($checked['rows'])->firstWhere('source_row', $link->source_row) : null;
        if (! $original || $original['date'] !== $tx->transaction_date || $original['debit'] !== $tx->debit_amount || $original['credit'] !== $tx->credit_amount || $original['balance'] !== $tx->running_balance || $original['reference'] !== $tx->reference || ($original['description'] ?? '') !== $tx->description || app(StatementValidation::class)->fingerprint($a, $original) !== $tx->fingerprint) {
            throw new DomainException('BANK_CANONICAL_INTEGRITY');
        }
        $signed = D::sub($tx->credit_amount, $tx->debit_amount);

        return ['id' => $tx->id, 'signed' => $signed, 'amount' => D::abs($signed), 'account_id' => $a->id, 'company_id' => $a->company_id, 'currency' => $tx->currency_code, 'date' => $tx->transaction_date, 'source_snapshot' => $snap->id];
    }

    public function prepare(int $accountId, string $snapshotId, string $cutoff, array $input): array
    {
        $manual = isset($input['manual_allocations']);
        $usePreparedEvidence = $manual && config('v2.bank_async_display') && config('queue.default') === 'database';
        $e = $usePreparedEvidence
            ? app(BankIssueSnapshot::class)->forAllocation(BankAccount::findOrFail($accountId), \App\Models\SapSnapshot::findOrFail($snapshotId), $cutoff,
                defer: !app()->runningInConsole() || app()->runningUnitTests())
            : app(SnapshotEvidence::class)->readBank($snapshotId, $accountId, $cutoff);
        $a = $this->account($accountId, $e);
        $lines = $this->lines($e, $a, $cutoff);
        $documents = [];
        if ($manual) {
            if (isset($input['allocations']) || isset($input['document_allocations'])) { throw new DomainException('BANK_DOCUMENT_SELECTION_INVALID'); }
            $documents = app(BankAllocationDocuments::class)->resolve($e, $a, $cutoff, null, $input['manual_allocations'], $lines);
            $input['allocations'] = $documents['allocations'];
        } elseif (isset($input['document_allocations'])) {
            if (! is_string($input['allocation_bank_transaction_id'] ?? null) || isset($input['allocations'])) { throw new DomainException('BANK_DOCUMENT_SELECTION_INVALID'); }
            $documents = app(BankAllocationDocuments::class)->resolve($e, $a, $cutoff, $input['allocation_bank_transaction_id'], $input['document_allocations'], $lines);
            $input['allocations'] = $documents['allocations'];
        }
        if (! is_array($input['allocations'] ?? null) || ! $input['allocations'] || count($input['allocations']) > 100) {
            throw new DomainException('BANK_ALLOCATIONS_REQUIRED');
        }
        $out = $bankUsed = $glUsed = $bankInfo = $glInfo = [];
        if ($manual) {
            // Prove each statement once for all selected mutations in this request.
            $ids = array_unique(array_column($input['allocations'], 'bank_transaction_id'));
            $transactions = BankTransaction::where('bank_account_id', $a->id)->whereIn('id', $ids)->get()->keyBy('id');
            if ($transactions->count() !== count($ids)) { throw new DomainException('BANK_TRANSACTION_NAMESPACE'); }
            $bankInfo = $this->bankBatch($transactions, $cutoff);
        }
        $activityStart = app(SapActivityWindow::class)->start($e);
        $pairs = [];
        foreach ($input['allocations'] as $item) {
            if (! is_array($item) || array_diff(array_keys($item), ['bank_transaction_id', 'gl_key', 'amount']) || ! is_string($item['bank_transaction_id'] ?? null) || ! is_string($item['gl_key'] ?? null)) {
                throw new DomainException('BANK_ALLOCATION_INVALID');
            }
            $tx = $manual ? $transactions->get($item['bank_transaction_id'])
                : BankTransaction::where('bank_account_id', $a->id)->whereKey($item['bank_transaction_id'])->firstOrFail();
            $b = $bankInfo[$tx->id] ??= $this->bank($tx, $cutoff);
            if ($tx->transaction_date < $activityStart) {
                throw new DomainException('BANK_TRANSACTION_WINDOW');
            }
            $gl = $lines[$item['gl_key']] ?? throw new DomainException('BANK_GL_LINE_NOT_FOUND');
            $sameDirection = D::cmp($b['signed'], '0') === D::cmp($gl['signed'], '0');
            if (! $manual && ! $sameDirection) {
                throw new DomainException('BANK_DIRECTION_MISMATCH');
            }
            $amount = D::of($item['amount'] ?? null, 'plain', false);
            if (D::cmp($amount, '0') <= 0) {
                throw new DomainException('BANK_AMOUNT_POSITIVE_REQUIRED');
            }
            $pair = $tx->id.'|'.$gl['key'];
            if (isset($pairs[$pair])) {
                throw new DomainException('BANK_DUPLICATE_ALLOCATION');
            }$pairs[$pair] = true;
            $bankAmount = $sameDirection ? $amount : D::sub('0', $amount);
            $bankUsed[$tx->id] = D::add($bankUsed[$tx->id] ?? '0', $bankAmount);
            $glUsed[$gl['key']] = D::add($glUsed[$gl['key']] ?? '0', $amount);
            $glInfo[$gl['key']] = $gl;
            $out[] = ['bank_transaction_id' => $tx->id, 'gl_key' => $gl['key'], 'journal_key' => $gl['journal_key'], 'line_id' => $gl['line_id'], 'amount' => $amount];
            if ($manual) {
                $out[array_key_last($out)]['bank_amount'] = $bankAmount;
            }
        }
        usort($out, fn ($x, $y) => strcmp($x['bank_transaction_id'].'|'.$x['gl_key'], $y['bank_transaction_id'].'|'.$y['gl_key']));
        $remaining = [];
        $reviewDifference = false;
        foreach ($bankUsed as $id => $amount) {
            $consumed = $this->bankConsumed($id);
            $remaining[$id] = D::sub($bankInfo[$id]['amount'], D::add($consumed, $amount));
            if ($manual) {
                $reviewDifference = $reviewDifference || D::cmp($remaining[$id], '0') < 0 || D::cmp($amount, '0') <= 0;
            } elseif (D::cmp($remaining[$id], '0') < 0) {
                throw new DomainException('BANK_CAPACITY_EXCEEDED');
            }
        }
        foreach ($glUsed as $key => $amount) {
            $consumed = $this->glConsumed($a->sap_data_source_id, $glInfo[$key]);
            if (D::cmp(D::add($consumed, $amount), $glInfo[$key]['amount']) > 0) {
                throw new DomainException('BANK_GL_CAPACITY_EXCEEDED');
            }
        }
        ksort($remaining);
        ksort($bankInfo);
        ksort($glInfo);

        $payload = ['kind' => 'matching', 'company_ids' => [$a->company_id], 'account_id' => $a->id, 'snapshot_id' => $snapshotId, 'cutoff' => $cutoff, 'currency' => $a->currency_code, 'bank_evidence' => $bankInfo, 'gl_evidence' => $glInfo, 'allocations' => $out, 'remaining' => $remaining, 'result' => count(array_filter($remaining, fn ($v) => D::cmp($v, '0') !== 0)) ? 'partial' : 'bank_matched', 'evidence_scope' => 'FAROS only; no SAP posting; no AR/AP settlement'] + array_diff_key($documents, ['allocations' => true]);

        if ($manual) {
            $signedRemaining = [];
            foreach ($remaining as $id => $amount) {
                $signedRemaining[$id] = D::cmp($bankInfo[$id]['signed'], '0') < 0 ? D::sub('0', $amount) : $amount;
            }
            $payload += array_intersect_key($input, ['manual_evidence' => true]) + ['signed_remaining' => $signedRemaining];
            if ($reviewDifference) {
                $payload['result'] = 'bank_manual_difference';
            }
        }

        return $payload;
    }

    /** One bounded analysis batch; no cross-request cache and no authority to publish allocations. */
    public function bankBatch(iterable $transactions, string $cutoff, bool $useDisplayProof = false): array
    {
        $proofs = $out = $accounts = [];
        foreach ($transactions as $tx) {
            $a = $accounts[$tx->bank_account_id] ??= BankAccount::whereKey($tx->bank_account_id)->where('is_active', true)->firstOrFail();
            if ($tx->transaction_date > $cutoff || $tx->company_id !== $a->company_id || $tx->environment !== $a->environment || $tx->currency_code !== $a->currency_code) {
                throw new DomainException('BANK_TRANSACTION_NAMESPACE');
            }
            $sid = $tx->approved_statement_snapshot_id;
            if (! isset($proofs[$sid])) {
                $snap = ApprovedStatementSnapshot::findOrFail($sid);
                $statement = BankStatement::findOrFail($snap->bank_statement_id);
                if ($statement->status !== 'approved' || $snap->company_id !== $a->company_id || $snap->bank_account_id !== $a->id || $snap->environment !== $a->environment || ! hash_equals($snap->content_hash, app(SnapshotEvidence::class)->hash($snap->payload))) {
                    throw new DomainException('BANK_STATEMENT_EVIDENCE');
                }
                $checked = $useDisplayProof
                    ? app(BankDisplayReadScope::class)->statementProof($statement)
                    : app(StatementEvidence::class)->check($statement);
                if (! $checked['validation']['validated']) { throw new DomainException('BANK_STATEMENT_EVIDENCE'); }
                $proofs[$sid] = ['rows' => collect($checked['rows'])->keyBy('source_row'), 'links' => DB::table('statement_transaction_links')->where('approved_statement_snapshot_id', $sid)->pluck('source_row', 'bank_transaction_id')];
            }
            $position = $proofs[$sid]['links']->get($tx->id);
            $original = $proofs[$sid]['rows']->get($position);
            if (! $original || $original['date'] !== $tx->transaction_date || $original['debit'] !== $tx->debit_amount || $original['credit'] !== $tx->credit_amount || $original['balance'] !== $tx->running_balance || $original['reference'] !== $tx->reference || ($original['description'] ?? '') !== $tx->description || app(StatementValidation::class)->fingerprint($a, $original) !== $tx->fingerprint) {
                throw new DomainException('BANK_CANONICAL_INTEGRITY');
            }
            $signed = D::sub($tx->credit_amount, $tx->debit_amount);
            $out[$tx->id] = ['id' => $tx->id, 'signed' => $signed, 'amount' => D::abs($signed), 'account_id' => $a->id, 'company_id' => $a->company_id, 'currency' => $tx->currency_code, 'date' => $tx->transaction_date, 'source_snapshot' => $sid];
        }
        return $out;
    }

    public function transfer(string $left, string $right, string $cutoff): array
    {
        if ($left === $right) {
            throw new DomainException('BANK_TRANSFER_DISTINCT_LEGS');
        }$ids = [$left, $right];
        sort($ids);
        $legs = [];
        foreach ($ids as $id) {
            $tx = BankTransaction::findOrFail($id);
            $b = $this->bank($tx, $cutoff);
            if (DB::table('bank_transfer_legs')->where('bank_transaction_id', $id)->exists()) {
                throw new DomainException('BANK_TRANSFER_ALREADY_LINKED');
            }
            if (D::cmp($this->bankConsumed($id), $b['amount']) !== 0) {
                throw new DomainException('BANK_TRANSFER_UNMATCHED_LEG');
            }
            $snapshots = app(BankAllocationReversal::class)->active(BankAllocation::where('bank_transaction_id', $id)->get())
                ->pluck('reconciliation_snapshot_id')->unique()->sort()->values()->all();
            foreach ($snapshots as $sid) {
                $s = ReconciliationSnapshot::findOrFail($sid);
                if ($s->cutoff > $cutoff || $s->module !== 'bank' || ! hash_equals($s->content_hash, app(SnapshotEvidence::class)->hash($s->payload))) {
                    throw new DomainException('BANK_TRANSFER_EVIDENCE');
                }app(SnapshotEvidence::class)->readBank($s->sap_snapshot_id, $tx->bank_account_id, $s->cutoff);
            }
            $legs[] = $b + ['matching_snapshots' => $snapshots];
        }
        if ($legs[0]['account_id'] === $legs[1]['account_id'] || $legs[0]['currency'] !== $legs[1]['currency'] || D::cmp(D::add($legs[0]['signed'], $legs[1]['signed']), '0') !== 0) {
            throw new DomainException('BANK_TRANSFER_OPPOSITE_CURRENCY_AMOUNT');
        }

        return ['kind' => 'transfer', 'company_ids' => array_values(array_unique(array_column($legs, 'company_id'))), 'cutoff' => $cutoff, 'currency' => $legs[0]['currency'], 'legs' => $legs, 'result' => 'paired_transfer', 'evidence_scope' => 'Linked existing FAROS bank matches; no new money or SAP posting'];
    }

    public function bankConsumed(string $id): string
    {
        return $this->consumed(app(BankAllocationReversal::class)->active(BankAllocation::where('bank_transaction_id', $id)->get()), bankSide: true);
    }

    public function glConsumed(int $source, array $gl): string
    {
        $rows = BankAllocation::where('sap_data_source_id', $source)->where('journal_key', $gl['journal_key'])->where('line_id', $gl['line_id'])->get();

        return $this->consumed(app(BankAllocationReversal::class)->active($rows));
    }

    /** Fresh read batch; authenticate every allocation, sharing only proofs within this call. */
    public function glConsumedBatch(int $source, array $lines): array
    {
        $rows = BankAllocation::where('sap_data_source_id', $source)->whereIn('journal_key', array_unique(array_column($lines, 'journal_key')))->get();
        $groups = app(BankAllocationReversal::class)->active($rows)->groupBy(fn ($row) => $row->journal_key.':'.$row->line_id);
        $amounts = $proofs = [];
        foreach ($lines as $key => $line) { $amounts[$key] = $this->consumed($groups->get($line['journal_key'].':'.$line['line_id'], collect()), $proofs); }
        return $amounts;
    }

    public function bankConsumedBatch(iterable $ids): array
    {
        return $this->bankAllocationEvidenceBatch($ids)['amounts'];
    }

    /** Authenticate final allocation rows before using them for totals or exposing counterparties. */
    public function bankAllocationEvidenceBatch(iterable $ids, bool $includePayloads = false): array
    {
        $ids = collect($ids)->unique()->values();
        $rows = app(BankAllocationReversal::class)->active(BankAllocation::whereIn('bank_transaction_id', $ids)->get());
        $groups = $rows->groupBy('bank_transaction_id');
        $amounts = $proofs = [];
        foreach ($ids as $id) {
            $amounts[$id] = $this->consumed($groups->get($id, collect()), $proofs, bankSide: true, includePayloads: $includePayloads);
        }
        return ['amounts' => $amounts, 'rows' => $rows] + ($includePayloads ? ['proofs' => $proofs] : []);
    }

    private function consumed($rows, array &$snapshots = [], bool $bankSide = false, bool $includePayloads = false): string
    {
        $sum = '0.0000';
        foreach ($rows as $row) {
            if (! isset($snapshots[$row->reconciliation_snapshot_id])) {
                $s = ReconciliationSnapshot::findOrFail($row->reconciliation_snapshot_id);
                $payload = $s->payload;
                $case = ReconciliationCase::findOrFail($s->reconciliation_case_id);
                $audit = AuditEvent::where('action', 'recon.snapshot_completed')->where('entity_id', $s->id)->first();
                app(ReconciliationWorkflow::class)->integrity($case);
                if(! $audit || ! app(\App\Services\AuditTrailService::class)->authenticate($audit->id) || $case->content_hash !== $s->content_hash){throw new DomainException('BANK_ALLOCATION_INTEGRITY');}
                if ($case->status !== 'approved' || $case->approver_id !== $s->approver_id || $s->module !== 'bank' || ($payload['kind'] ?? null) !== 'matching' || ! hash_equals($s->content_hash, app(SnapshotEvidence::class)->hash($payload)) || ! $audit || ($audit->after_data['checksum'] ?? null) !== $s->content_hash) {
                    throw new DomainException('BANK_ALLOCATION_INTEGRITY');
                }
                // Request-local authenticated lookup: encrypted casts otherwise decrypt
                // the entire allocation payload again for every consumed bank/GL row.
                $allocations = [];
                foreach ($payload['allocations'] as $allocation) {
                    $key = json_encode([$allocation['bank_transaction_id'], $allocation['journal_key'], $allocation['line_id']], JSON_THROW_ON_ERROR);
                    $allocations[$key] ??= $allocation;
                }
                $snapshots[$s->id] = ['snapshot' => $s, 'allocations' => $allocations] + ($includePayloads ? ['payload' => $payload] : []);
            }
            $proof = $snapshots[$row->reconciliation_snapshot_id];
            $s = $proof['snapshot'];
            $key = json_encode([$row->bank_transaction_id, $row->journal_key, $row->line_id], JSON_THROW_ON_ERROR);
            $found = $proof['allocations'][$key] ?? null;
            if (! $found || $found['amount'] !== $row->amount || $row->sap_data_source_id !== $s->sap_data_source_id || $row->currency_code !== $s->currency_code) {
                throw new DomainException('BANK_ALLOCATION_INTEGRITY');
            }
            $sum = D::add($sum, $bankSide ? ($found['bank_amount'] ?? $row->amount) : $row->amount);
        }

        return $sum;
    }

    public function publish(ReconciliationSnapshot $s): void
    {
        $p = $s->payload;
        if ($p['kind'] === 'transfer') {
            foreach ($p['legs'] as $leg) {
                DB::table('bank_transfer_legs')->insert(['bank_transaction_id' => $leg['id'], 'reconciliation_snapshot_id' => $s->id, 'amount' => $leg['amount'], 'currency_code' => $leg['currency']]);
            }

            return;
        }
        if (($p['result'] ?? null) === 'bank_manual_difference') {
            return;
        }
        foreach ($p['allocations'] as $i) {
            BankAllocation::create(['id' => (string) Str::uuid(), 'reconciliation_snapshot_id' => $s->id, 'bank_transaction_id' => $i['bank_transaction_id'], 'sap_data_source_id' => $s->sap_data_source_id, 'journal_key' => $i['journal_key'], 'line_id' => $i['line_id'], 'currency_code' => $s->currency_code, 'amount' => $i['amount']]);
        }
    }

    public function compare(int $accountId, string $snapshotId, string $statementSnapshotId, string $cutoff): array
    {
        $e = app(SnapshotEvidence::class)->readBank($snapshotId, $accountId, $cutoff);
        $a = $this->account($accountId, $e);
        return $this->comparison($a, $e, $this->lines($e, $a, $cutoff), $statementSnapshotId, $cutoff);
    }

    /** Display only: same calculator and statement proof, using the authenticated immutable GL projection. */
    public function displayComparison(\App\Models\User $actor, int $accountId, string $snapshotId, string $statementSnapshotId, string $cutoff, string $projectionCutoff, bool $deferBuild = false): array
    {
        if ($cutoff > $projectionCutoff) { throw new DomainException('BANK_COMPARISON_WINDOW'); }
        $projection = app(BankWorkspaceProjection::class)->read($actor, $accountId, $snapshotId, $projectionCutoff, dailyOnly: true, deferBuild: $deferBuild);

        return $this->comparisonFromProjection($accountId, $projection, $statementSnapshotId, $cutoff);
    }

    /** Compare an approved statement against an authenticated display projection for the same request. */
    public function comparisonFromProjection(int $accountId, array $projection, string $statementSnapshotId, string $cutoff, ?string $periodStart = null): array
    {
        $a = $this->account($accountId, $projection['evidence']);
        $lines = array_filter($projection['lines'], fn ($line) => $line['date'] <= $cutoff);
        return $this->comparison($a, $projection['evidence'], $lines, $statementSnapshotId, $cutoff, useDisplayProof: true, periodStart: $periodStart)
            + ['refreshing' => $projection['refreshing'] ?? false, 'prepared_at' => $projection['prepared_at'] ?? null];
    }

    private function comparison(BankAccount $a, array $e, array $lines, string $statementSnapshotId, string $cutoff, bool $useDisplayProof = false, ?string $periodStart = null): array
    {
        $s = ApprovedStatementSnapshot::findOrFail($statementSnapshotId);
        $p = $s->payload;
        $start = $periodStart ?? $s->period_start;
        if ($s->bank_account_id !== $a->id || $s->company_id !== $a->company_id || $s->environment !== $a->environment
            || $s->currency_code !== $a->currency_code || ($periodStart === null && $s->period_end !== $cutoff)
            || $start < $s->period_start || $start < app(SapActivityWindow::class)->start($e)
            || $start > $cutoff || $cutoff > $s->period_end || ! hash_equals($s->content_hash, app(SnapshotEvidence::class)->hash($p))) {
            throw new DomainException('BANK_COMPARISON_WINDOW');
        }
        $statement = BankStatement::findOrFail($s->bank_statement_id);
        if ($statement->status !== 'approved') {
            throw new DomainException('BANK_STATEMENT_EVIDENCE');
        }
        $proof = $useDisplayProof
            ? app(BankDisplayReadScope::class)->statementProof($statement)
            : app(StatementEvidence::class)->check($statement);
        if (! $proof['validation']['validated']) {
            throw new DomainException('BANK_STATEMENT_EVIDENCE');
        }
        $movement = D::sum(array_column(array_filter($lines, fn ($l) => $l['date'] >= $start && $l['date'] <= $cutoff), 'signed'));
        $bankClosing = $p['closing_balance'];
        $bankMovement = D::sub($p['closing_balance'], $p['opening_balance']);
        if ($start !== $s->period_start || $cutoff !== $s->period_end) {
            $bankOpening = $p['opening_balance'];
            $bankMovement = '0.0000';
            foreach ($proof['rows'] as $row) {
                if ($row['date'] > $cutoff) {
                    continue;
                }
                $signed = D::sub($row['credit'], $row['debit']);
                if ($row['date'] < $start) {
                    $bankOpening = D::add($bankOpening, $signed);
                } else {
                    $bankMovement = D::add($bankMovement, $signed);
                }
            }
            $bankClosing = D::add($bankOpening, $bankMovement);
        }
        $openingProblem = [];
        try {
            $closing = app(BankGlOpeningEvidence::class)->closing($e, $a, $lines, $cutoff);
        } catch (DomainException $error) {
            if (! $useDisplayProof || $error->getMessage() !== 'SAP_BANK_GL_PROOF_INVALID') {
                throw $error;
            }
            // The statement and journal movement are verified independently of the opening archive.
            $closing = null;
            $openingProblem = ['opening_reason_code' => $error->getMessage()];
        }
        $full = $closing !== null;

        return ['bank_movement' => $bankMovement, 'gl_movement' => $movement, 'movement_difference' => D::sub($bankMovement, $movement), 'bank_closing' => $bankClosing, 'gl_closing' => $closing, 'closing_difference' => $closing === null ? null : D::sub($bankClosing, $closing), 'history_complete' => $full, 'status' => $closing === null ? 'baseline_missing' : (D::cmp(D::sub($bankClosing, $closing), '0') === 0 ? 'balanced' : 'difference'), 'window' => [$start, $cutoff]] + $openingProblem;
    }

    public function confidence(BankTransaction $tx, array $gl): array
    {
        $reasons = [];
        $score = 0;
        if (D::cmp(D::abs(D::sub($tx->credit_amount, $tx->debit_amount)), $gl['amount']) === 0) {
            $reasons[] = 'Nominal sama';
            $score += 40;
        }if ($tx->transaction_date === $gl['date']) {
            $reasons[] = 'Tanggal sama';
            $score += 30;
        }if (trim($tx->reference) !== '' && mb_strtoupper(trim($tx->reference)) === mb_strtoupper(trim($gl['reference']))) {
            $reasons[] = 'Referensi sama';
            $score += 30;
        }

        return ['score' => $score, 'reasons' => $reasons, 'meaning' => 'Skor aturan kandidat, bukan probabilitas atau approval'];
    }
}
