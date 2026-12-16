<?php

namespace App\Services\Reconciliation;

use App\Models\ApprovedStatementSnapshot;
use App\Models\BankAccount;
use App\Models\BankStatement;
use App\Models\BankTransaction;
use App\Models\SapSnapshot;
use App\Models\User;
use App\Services\AccessControl;
use App\Services\Parsing\StatementEvidence;
use App\Services\Sap\SapLocalCurrency;
use App\Support\Decimal as D;
use Carbon\CarbonImmutable;
use DomainException;
use Illuminate\Support\Facades\DB;

/** Read-only Bank–AR/AP differences for a single bank account and verified SAP window. */
class BankDocumentIssues
{
    public function read(User $actor, BankAccount $account, SapSnapshot $snapshot, string $start, string $end): array
    {
        $access = app(AccessControl::class);
        $access->authorize($actor, 'bank.match.view', $account->company_id);
        $visible = [
            'ar' => $access->allows($actor, 'ar.view', $account->company_id),
            'ap' => $access->allows($actor, 'ap.view', $account->company_id),
        ];

        if (! in_array(true, $visible, true)) {
            return ['bank' => [], 'sap' => []];
        }

        return DB::transaction(fn () => $this->build($actor, $account, $snapshot, $start, $end, $visible), 3);
    }

    private function build(User $actor, BankAccount $account, SapSnapshot $snapshot, string $start, string $end, array $visible): array
    {
        $engine = app(BankReconciliation::class);
        $evidence = app(SnapshotEvidence::class)->readBank($snapshot->id, $account->id, $end);
        if ($start < ($activityStart = app(SapActivityWindow::class)->start($evidence))) {
            throw new DomainException('RECON_ACTIVITY_COVERAGE');
        }

        $lookback = max($activityStart, CarbonImmutable::parse($start)->subDays(7)->toDateString());
        [$transactions, $coveredDays] = $this->bankEvidence($account, $lookback, $end);
        $bank = $engine->bankBatch($transactions, $end);
        $lines = app(BankCandidateGraph::class)->index($evidence, $account, $end);
        $final = $engine->bankAllocationEvidenceBatch(array_keys($bank));
        $glUsed = $engine->glConsumedBatch($account->sap_data_source_id, $lines);
        $matches = $applicableGl = $applicableBank = [];

        foreach ($final['rows'] as $allocation) {
            $key = $allocation->journal_key.':'.$allocation->line_id;
            if ($allocation->sap_data_source_id === $account->sap_data_source_id && $allocation->currency_code === $account->currency_code && isset($lines[$key])) {
                $matches[$key]['final'][$allocation->bank_transaction_id] = true;
            }
        }

        $openIds = array_keys(array_filter($bank, fn ($row) => D::cmp($row['amount'], $final['amounts'][$row['id']] ?? '0') > 0));
        $reservations = app(BankGlAnalysis::class)->matchingReasons($account, $evidence, $end, $openIds, acceptEarlierRun: true)['provisional'];
        foreach ($reservations as $reservation) {
            $key = $reservation->gl_key;
            if (! isset($lines[$key])) {
                continue;
            }
            $id = $reservation->bank_transaction_id;
            $matches[$key]['provisional'][$id] = true;
            $applicableBank[$id] = D::add($applicableBank[$id] ?? '0', $reservation->amount);
            $applicableGl[$key] = D::add($applicableGl[$key] ?? '0', $reservation->amount);
        }

        $openBank = $this->openBank($bank, $final['amounts'], $applicableBank);
        $documents = new BankIssueDocuments($evidence['objects'], $visible, $account->currency_code);
        $candidates = $bankBalances = [];
        foreach ($lines as $key => $line) {
            $document = $documents->forLine($line);
            if ($document === null) {
                continue;
            }
            $bankIds = ($matches[$key]['final'] ?? []) + ($matches[$key]['provisional'] ?? []);
            $remaining = D::sub(D::sub($line['amount'], $glUsed[$key]), $applicableGl[$key] ?? '0');
            $sign = D::cmp($remaining, '0');
            $inPeriod = $sign === 0
                ? array_keys(array_filter($bankIds, fn ($_, $id) => $bank[$id]['date'] >= $start, ARRAY_FILTER_USE_BOTH))
                : [];
            // Resolve AR/AP only when the line can be reported in the chosen window.
            // Keep cross-date matches if their bank transaction falls in the window.
            if (($sign === 0 && $inPeriod === []) || ($sign > 0 && (! $document['cash_proven'] || $line['date'] < $start))) {
                continue;
            }
            $candidates[$key] = $line + $document;
            $bankBalances[$key] = [$remaining, $sign, $inPeriod, array_keys($bankIds)];
        }
        $settlements = app(BankIssueSettlement::class)->read($actor, $evidence['source'], $account->currency_code, $end, $candidates);
        $localCurrency = app(SapLocalCurrency::class)->resolve($evidence['source']);
        $bankIssues = $sapIssues = [];
        foreach ($candidates as $key => $line) {
            $settlement = $settlements[$key] ?? null;
            $state = $settlement['state'] ?? 'WAITING_SOURCE';
            if ($state === 'EXCLUDED') {
                continue;
            }
            $module = strtoupper($line['module']);
            $status = match ($state) {
                'MATCHED' => $module.' · Matched',
                'UNMATCHED' => $module.' · Belum Matched',
                'PARTIAL_MATCH' => $module.' · Cocok sebagian',
                'NEEDS_REVIEW', 'DISCREPANCY' => $module.' · Perlu diperiksa',
                default => 'Menunggu bukti '.$module,
            };
            $record = ['line' => $key, 'date' => $line['date'], 'amount' => $line['amount'], 'document' => $line['document'],
                'document_status' => $status, 'document_state' => $state, 'document_remaining' => $settlement['remaining'] ?? null,
                'document_snapshot_id' => $settlement['snapshot_id'] ?? null, 'document_cutoff' => $settlement['cutoff'] ?? $end,
                'links' => $settlement['links'] ?? []];

            [$remaining, $sign, $inPeriod, $bankIds] = $bankBalances[$key];
            if ($sign < 0) {
                throw new DomainException('BANK_ALLOCATION_INTEGRITY');
            }
            if ($sign === 0) {
                if ($state !== 'MATCHED') {
                    $bankIssues[] = $record + [
                        'sap_detail' => $documents->detail($line, $record['links'], $end, $localCurrency),
                        'transactions' => $inPeriod,
                        'bank_status' => isset($matches[$key]['provisional']) ? 'Bank · Auto Matched' : 'Bank · Matched',
                    ];
                }

                continue;
            }
            if ($state !== 'MATCHED') {
                continue;
            }
            $possible = $this->possibleBank($openBank, $line, $remaining, $end);
            $sapIssues[] = $record + [
                'sap_detail' => $documents->detail($line, $record['links'], $end, $localCurrency),
                'transactions' => $bankIds,
                'candidate_transactions' => $possible,
                'bank_remaining' => $remaining,
                'bank_status' => match (true) {
                    ! isset($coveredDays[$line['date']]) => 'Menunggu rekening koran',
                    count($possible) > 0 => 'Kandidat mutasi · perlu review',
                    $bankIds !== [] => 'Mutasi baru terhubung sebagian',
                    default => 'Belum Matched di Bank',
                },
            ];
        }

        $latestFirst = fn ($a, $b) => [$b['date'], $b['line']] <=> [$a['date'], $a['line']];
        usort($bankIssues, $latestFirst);
        usort($sapIssues, $latestFirst);

        return ['bank' => $bankIssues, 'sap' => $sapIssues];
    }

    private function bankEvidence(BankAccount $account, string $start, string $end): array
    {
        $snapshots = ApprovedStatementSnapshot::where('bank_account_id', $account->id)->where('company_id', $account->company_id)
            ->where('environment', $account->environment)->where('currency_code', $account->currency_code)
            ->where('period_start', '<=', $end)->where('period_end', '>=', $start)->get();
        $statements = BankStatement::whereIn('id', $snapshots->pluck('bank_statement_id'))->get()->keyBy('id');
        $days = [];
        foreach ($snapshots as $snapshot) {
            $statement = $statements->get($snapshot->bank_statement_id);
            $proof = $statement ? app(StatementEvidence::class)->check($statement) : null;
            if ($statement?->status !== 'approved' || $statement->period_start !== $snapshot->period_start
                || $statement->period_end !== $snapshot->period_end || $proof['account']->id !== $account->id
                || ! $proof['validation']['validated'] || $proof['rows'] !== ($snapshot->payload['rows'] ?? null)
                || ! hash_equals($snapshot->content_hash, app(SnapshotEvidence::class)->hash($snapshot->payload))
                || DB::table('statement_transaction_links')->where('approved_statement_snapshot_id', $snapshot->id)->count() !== count($proof['rows'])) {
                throw new DomainException('BANK_STATEMENT_EVIDENCE');
            }
            app(MatchingEvidence::class)->event('statement.snapshot_completed', $snapshot->id, $snapshot->content_hash);
            $last = min($end, $snapshot->period_end);
            for ($day = CarbonImmutable::parse(max($start, $snapshot->period_start)); $day->toDateString() <= $last; $day = $day->addDay()) {
                $days[$day->toDateString()] = true;
            }
        }
        $transactions = BankTransaction::where('bank_account_id', $account->id)->where('company_id', $account->company_id)
            ->where('environment', $account->environment)->whereBetween('transaction_date', [$start, $end])
            ->whereIn('id', DB::table('statement_transaction_links')->whereIn('approved_statement_snapshot_id', $snapshots->pluck('id'))->select('bank_transaction_id'))
            ->orderBy('transaction_date')->orderBy('id')->get();

        return [$transactions, $days];
    }

    private function openBank(array $bank, array $final, array $provisional): array
    {
        $open = [];
        foreach ($bank as $id => $item) {
            $free = D::sub(D::sub($item['amount'], $final[$id] ?? '0'), $provisional[$id] ?? '0');
            if (D::cmp($free, '0') > 0) {
                $open[D::cmp($item['signed'], '0')][$free][$item['date']][] = $id;
            }
        }

        return $open;
    }

    private function possibleBank(array $open, array $line, string $remaining, string $end): array
    {
        $dates = $open[D::cmp($line['signed'], '0')][$remaining] ?? [];
        $date = CarbonImmutable::parse($line['date']);
        $last = min($end, $date->addDays(7)->toDateString());
        $ids = [];
        for ($day = $date->subDays(7); $day->toDateString() <= $last; $day = $day->addDay()) {
            array_push($ids, ...($dates[$day->toDateString()] ?? []));
        }

        return array_slice($ids, 0, 3);
    }
}
