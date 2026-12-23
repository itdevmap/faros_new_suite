<?php

namespace App\Services\Reconciliation;

use App\Models\ApprovedStatementSnapshot;
use App\Models\BankAccount;
use App\Models\BankStatement;
use App\Models\BankTransaction;
use App\Models\SapSnapshot;
use App\Models\User;
use App\Services\AccessControl;
use App\Services\Sap\SapLocalCurrency;
use App\Support\Decimal as D;
use Carbon\CarbonImmutable;
use DomainException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/** Read-only Bank–AR/AP differences for a single bank account and verified SAP window. */
class BankDocumentIssues
{
    public const EVIDENCE_PENDING = 'BANK_ISSUE_EVIDENCE_PENDING';

    public function read(User $actor, BankAccount $account, SapSnapshot $snapshot, string $start, string $end): array
    {
        return $this->collect($actor, $account, $snapshot, $start, $end, false);
    }

    public function invoiceLinks(User $actor, BankAccount $account, SapSnapshot $snapshot, string $start, string $end, ?string $invoiceModule, bool $deferEvidence = false): array
    {
        return $this->collect($actor, $account, $snapshot, $start, $end, true, $invoiceModule, $deferEvidence);
    }

    public function displayInvoiceLinks(User $actor, BankAccount $account, SapSnapshot $snapshot, string $start, string $end, ?string $invoiceModule, bool $deferEvidence = false, bool $cacheOnly = false): ?array
    {
        app(AccessControl::class)->authorize($actor, 'bank.match.view', $account->company_id);
        return app(BankDisplayReadScope::class)->run(function () use ($actor, $account, $snapshot, $start, $end, $invoiceModule, $deferEvidence, $cacheOnly) {
            $context = app(SnapshotEvidence::class)->publishedContext($snapshot->id, ['JournalEntries', 'ChartOfAccounts'], $end);
            $account = app(BankReconciliation::class)->account($account->id, $context);
            $cache = app(BankDisplayResultCache::class);
            $identity = $cache->identity('findings', $actor, $account, $context, [$start, $end, $invoiceModule]);
            $prepared = $cache->read($identity);
            if ($prepared !== null || $cacheOnly) {
                return $prepared;
            }
            $prepared = $this->invoiceLinks($actor, $account, $snapshot, $start, $end, $invoiceModule, $deferEvidence);
            $prepared['prepared_at'] = now('UTC')->toIso8601String();
            $cache->put($identity, $prepared);

            return $prepared;
        }, 3);
    }

    private function collect(User $actor, BankAccount $account, SapSnapshot $snapshot, string $start, string $end, bool $invoiceLinksOnly, ?string $invoiceModule = null, bool $deferEvidence = false): array
    {
        $access = app(AccessControl::class);
        $access->authorize($actor, 'bank.match.view', $account->company_id);
        $visible = [
            'ar' => $access->allows($actor, 'ar.view', $account->company_id),
            'ap' => $access->allows($actor, 'ap.view', $account->company_id),
        ];

        if (! in_array(true, $visible, true)) {
            return $invoiceLinksOnly ? ['items' => [], 'matched_transactions' => 0, 'missing_invoices' => 0]
                : ['bank' => [], 'sap' => [], 'direct_gl' => []];
        }

        return app(BankDisplayReadScope::class)->run(fn () => $this->build($actor, $account, $snapshot, $start, $end, $visible, $invoiceLinksOnly, $invoiceModule, $deferEvidence), 3);
    }

    private function build(User $actor, BankAccount $account, SapSnapshot $snapshot, string $start, string $end, array $visible, bool $invoiceLinksOnly, ?string $invoiceModule, bool $deferEvidence): array
    {
        $engine = app(BankReconciliation::class);
        $source = app(BankIssueSnapshot::class);
        $evidence = $invoiceLinksOnly
            ? app(SnapshotEvidence::class)->publishedContext($snapshot->id, ['JournalEntries', 'ChartOfAccounts'], $end)
            : $source->read($account, $snapshot, $end, $deferEvidence);
        if ($invoiceLinksOnly) { $engine->account($account->id, $evidence); }
        if ($start < ($activityStart = app(SapActivityWindow::class)->start($evidence))) {
            throw new DomainException('RECON_ACTIVITY_COVERAGE');
        }

        $lookback = max($activityStart, CarbonImmutable::parse($start)->subDays(7)->toDateString());
        [$transactions, $coveredDays] = $this->bankEvidence($account, $lookback, $end);
        $coveredUntil = $coveredDays === [] ? null : max(array_keys($coveredDays));
        $bank = $engine->bankBatch($transactions, $end, useDisplayProof: true);
        $transactionsById = $transactions->keyBy('id');
        $final = $engine->bankAllocationEvidenceBatch(array_keys($bank));
        $openIds = array_keys(array_filter($bank, fn ($row) => D::cmp($row['amount'], $final['amounts'][$row['id']] ?? '0') > 0));
        $matchingCutoff = $invoiceLinksOnly ? $evidence['snapshot']->period_end : $end;
        $reservations = app(BankGlAnalysis::class)->matchingReasons($account, $evidence, $openIds,
            latestEvidenceCutoff: $matchingCutoff, includeConstraints: false)['provisional'];
        if ($invoiceLinksOnly) {
            // Look for fully matched bank transactions before loading the SAP document projection.
            // The actual finding still requires the journal and its documented invoice relationship.
            $allocated = $final['amounts'];
            foreach ($reservations as $reservation) {
                $id = $reservation->bank_transaction_id;
                $allocated[$id] = D::add($allocated[$id] ?? '0', $reservation->amount);
            }
            $canHaveFindings = false;
            foreach ($bank as $row) {
                if ($row['date'] >= $start && D::cmp($allocated[$row['id']] ?? '0', $row['amount']) === 0) {
                    $canHaveFindings = true;
                    break;
                }
            }
            if (! $canHaveFindings) {
                return ['items' => [], 'matched_transactions' => 0, 'missing_invoices' => 0];
            }
            $evidence = $source->read($account, $snapshot, $end, $deferEvidence);
        }
        $lines = $engine->lines($evidence, $account, $end);
        $matches = $applicableGl = $applicableBank = [];

        foreach ($final['rows'] as $allocation) {
            $key = $allocation->journal_key.':'.$allocation->line_id;
            if ($allocation->sap_data_source_id === $account->sap_data_source_id && $allocation->currency_code === $account->currency_code && isset($lines[$key])) {
                $matches[$key]['final'][$allocation->bank_transaction_id] = true;
            }
        }

        foreach ($reservations as $reservation) {
            $key = $reservation->gl_key;
            $id = $reservation->bank_transaction_id;
            if (! isset($lines[$key])) {
                if ($invoiceLinksOnly) {
                    $applicableBank[$id] = D::add($applicableBank[$id] ?? '0', $reservation->amount);
                }

                continue;
            }
            $matches[$key]['provisional'][$id] = true;
            $applicableBank[$id] = D::add($applicableBank[$id] ?? '0', $reservation->amount);
            $applicableGl[$key] = D::add($applicableGl[$key] ?? '0', $reservation->amount);
        }

        $matchedTransactions = [];
        if ($invoiceLinksOnly) {
            $fullyMatched = array_filter($bank, fn ($row) =>
                D::cmp(D::add($final['amounts'][$row['id']] ?? '0', $applicableBank[$row['id']] ?? '0'), $row['amount']) === 0);
            $matchedTransactions = array_filter($fullyMatched, fn ($row) => $row['date'] >= $start);
            // Keep every leg of a split match, including legs before the selected period.
            // Only journal lines with a fully matched in-period mutation can become findings.
            $eligible = [];
            foreach ($matches as $key => $match) {
                $ids = ($match['final'] ?? []) + ($match['provisional'] ?? []);
                if (array_intersect_key($ids, $matchedTransactions) && ! array_diff_key($ids, $fullyMatched)) {
                    $eligible[$key] = true;
                }
            }
            $lines = array_intersect_key($lines, $eligible);
            if ($lines === []) {
                return ['items' => [], 'matched_transactions' => count($matchedTransactions), 'missing_invoices' => 0];
            }
        }
        $glUsed = $engine->glConsumedBatch($account->sap_data_source_id, $lines);
        $lines = app(BankCandidateGraph::class)->index($evidence, $account, $end, $lines);
        $openBank = $invoiceLinksOnly ? [] : $this->openBank($bank, $final['amounts'], $applicableBank);
        $documents = new BankIssueDocuments($evidence['objects'], $visible, $account->currency_code);
        $localCurrency = app(SapLocalCurrency::class)->resolve($evidence['source']);
        $candidates = $bankBalances = $directGl = [];
        foreach ($lines as $key => $line) {
            $document = $documents->forLine($line);
            $direct = ! $invoiceLinksOnly && $document === null && $documents->isDirectGl($line);
            if (($document === null && ! $direct)
                || ($invoiceLinksOnly && $invoiceModule !== null && $document['module'] !== $invoiceModule)) {
                continue;
            }
            $bankIds = ($matches[$key]['final'] ?? []) + ($matches[$key]['provisional'] ?? []);
            $remaining = D::sub(D::sub($line['amount'], $glUsed[$key]), $applicableGl[$key] ?? '0');
            $sign = D::cmp($remaining, '0');
            $inPeriod = $sign === 0
                ? array_keys(array_filter($bankIds, fn ($_, $id) => $bank[$id]['date'] >= $start, ARRAY_FILTER_USE_BOTH))
                : [];
            if ($direct) {
                if ($inPeriod !== []) {
                    $detail = $documents->detail($line + ['family' => 'JournalEntries', 'module' => null,
                        'source_key' => $line['journal_key'], 'known' => true], [], $end, $localCurrency);
                    $directGl[] = [
                        'line' => $key, 'date' => $line['date'], 'amount' => $line['amount'], 'document_module' => null,
                        'cash_flow_module' => $this->cashFlowModule($line),
                        'document_remaining' => null, 'document_snapshot_id' => null, 'document_cutoff' => $end,
                        'sap_detail' => $detail, 'display_status' => 'Pencatatan langsung ke GL',
                        'bank_status' => isset($matches[$key]['provisional']) ? 'Bank · Auto Matched' : 'Bank · Matched',
                        'recommendation' => ['title' => 'Lihat jurnal dan akun lawan',
                            'reason' => 'Mutasi cocok dengan jurnal GL yang memakai akun lawan GL.',
                            'instruction' => 'Buka rincian jurnal untuk memeriksa akun lawan dan nominalnya.'],
                        'bank_transactions' => $this->transactionDetails($inPeriod, $bank, $transactionsById),
                    ];
                }

                continue;
            }
            // Resolve AR/AP only when the line can be reported in the chosen window.
            // Keep cross-date matches if their bank transaction falls in the window.
            if ($invoiceLinksOnly && $inPeriod === []) {
                continue;
            }
            if (($sign === 0 && $inPeriod === []) || ($sign > 0 && (! $document['cash_proven'] || $line['date'] < $start))) {
                continue;
            }
            $candidates[$key] = $line + $document;
            $candidates[$key]['funded_advance'] = $documents->fundedAdvance($candidates[$key], $end, $localCurrency);
            $bankBalances[$key] = [$remaining, $sign, $inPeriod, array_keys($bankIds)];
        }
        $settlements = app(BankIssueSettlement::class)->read($actor, $evidence['source'], $account->currency_code, $end, $candidates, $invoiceLinksOnly, $deferEvidence);
        $bankIssues = $sapIssues = $invoiceLinks = $missingInvoices = [];
        $zeroBalances = $unknownBalances = [];
        $snapshotDate = CarbonImmutable::parse($evidence['snapshot']->captured_at, 'UTC')->setTimezone('Asia/Jakarta')->toDateString();
        $partnerMatcher = app(BankPartnerNameMatcher::class);
        $partnerCatalog = null;
        $bankPartners = [];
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
                'document_module' => $line['module'], 'cash_flow_module' => $this->cashFlowModule($line),
                'document_status' => $status, 'document_state' => $state, 'document_remaining' => $settlement['remaining'] ?? null,
                'document_snapshot_id' => $settlement['snapshot_id'] ?? null, 'document_cutoff' => $settlement['cutoff'] ?? $end,
                'links' => $settlement['links'] ?? []];
            [$remaining, $sign, $inPeriod, $bankIds] = $bankBalances[$key];
            if ($invoiceLinksOnly) {
                $detail = $documents->detail($line, $record['links'], $end, $localCurrency, $settlement['advance_links'] ?? []);
                $verifiedInvoices = $settlement['invoices'] ?? [];
                $invoicesByOutstanding = [];
                foreach ($documents->invoiceLinks($line, $detail, $verifiedInvoices, $end, $snapshotDate, $localCurrency) as $invoice) {
                    $identity = $invoice['family'].':'.$invoice['key'];
                    if ($invoice['outstanding'] === null) {
                        $unknownBalances[$identity] = true;
                    } elseif (D::cmp($invoice['outstanding'], '0') <= 0) {
                        $zeroBalances[$identity] = true;
                    } else {
                        $invoicesByOutstanding[D::of($invoice['outstanding'])][] = $invoice;
                    }
                }
                $missingInvoices += $documents->missingInvoiceLinks($line, $detail, $verifiedInvoices, $end);
                foreach ($inPeriod as $transactionId) {
                    $invoices = $invoicesByOutstanding[$bank[$transactionId]['amount']] ?? [];
                    if ($invoices === []) {
                        continue;
                    }

                    $invoiceLinks[] = $record + [
                        'sap_detail' => $detail,
                        'invoice_observations' => $invoices,
                        'bank_status' => isset($matches[$key]['provisional'][$transactionId]) ? 'Bank · Auto Matched' : 'Bank · Matched',
                        'bank_transactions' => $this->transactionDetails([$transactionId], $bank, $transactionsById),
                    ];
                }

                continue;
            }
            if ($sign < 0) {
                throw new DomainException('BANK_ALLOCATION_INTEGRITY');
            }
            if ($sign === 0) {
                // A verified manual journal can reconcile the bank without a payment document.
                if ($line['family'] === 'JournalEntries' && $line['cash_proven']
                    && $state === 'WAITING_SOURCE' && $record['links'] === []) {
                    continue;
                }
                if ($state !== 'MATCHED') {
                    $detail = $documents->detail($line, $record['links'], $end, $localCurrency, $settlement['advance_links'] ?? []);
                    $issue = $record + [
                        'sap_detail' => $detail,
                        'transactions' => $inPeriod,
                        'bank_status' => isset($matches[$key]['provisional']) ? 'Bank · Auto Matched' : 'Bank · Matched',
                    ];
                    $recommendation = BankIssueRecommendation::describe($issue);
                    $bankIssues[] = $issue + ['display_status' => $recommendation['status'] ?? $status, 'recommendation' => $recommendation,
                        'bank_transactions' => $this->transactionDetails($inPeriod, $bank, $transactionsById)];
                }

                continue;
            }
            if ($state !== 'MATCHED') {
                continue;
            }
            $possible = $this->possibleBank($openBank, $line, $remaining, $end);
            $bankCandidates = $this->transactionDetails($possible, $bank, $transactionsById);
            foreach ($bankCandidates as &$candidate) {
                $partnerCatalog ??= $partnerMatcher->catalog($evidence, $end);
                $bankPartner = $bankPartners[$candidate['id']] ??= $partnerMatcher->resolve(
                    $candidate['description'] ?? '', $candidate['reference'] ?? '', $partnerCatalog,
                );
                $identity = $partnerMatcher->verify($bankPartner, $line['business_partner_evidence']);
                if (! $identity['compatible']) {
                    $candidate['partner_check'] = match (true) {
                        $identity['status'] === 'ambiguous' => 'ambiguous',
                        $line['business_partner'] !== null && $bankPartner['code'] !== $line['business_partner'] => 'conflict',
                        default => 'unverified',
                    };
                }
            }
            unset($candidate);
            $issue = $record + [
                'sap_detail' => $documents->detail($line, $record['links'], $end, $localCurrency, $settlement['advance_links'] ?? []),
                'transactions' => $bankIds,
                'candidate_transactions' => $possible,
                'bank_candidates' => $bankCandidates,
                'bank_remaining' => $remaining,
                'bank_covered_until' => $coveredUntil,
                'bank_status' => $this->gapStatus(isset($coveredDays[$line['date']]), $possible, $bankIds),
            ];
            $sapIssues[] = $issue + ['recommendation' => BankIssueRecommendation::describe($issue),
                'bank_transactions' => $this->transactionDetails($bankIds, $bank, $transactionsById)];
        }

        $latestFirst = fn ($a, $b) => [$b['date'], $b['line']] <=> [$a['date'], $a['line']];
        if ($invoiceLinksOnly) {
            usort($invoiceLinks, fn ($a, $b) => $latestFirst($a, $b)
                ?: $a['bank_transactions'][0]['id'] <=> $b['bank_transactions'][0]['id']);

            return ['items' => $invoiceLinks, 'matched_transactions' => count($matchedTransactions),
                'missing_invoices' => count($missingInvoices), 'zero_balances' => count($zeroBalances),
                'unknown_balances' => count($unknownBalances)];
        }
        usort($bankIssues, $latestFirst);
        usort($sapIssues, $latestFirst);
        usort($directGl, $latestFirst);

        return ['bank' => $bankIssues, 'sap' => $sapIssues, 'direct_gl' => $directGl];
    }

    private function gapStatus(bool $covered, array $candidates, array $linked): string
    {
        return match (true) {
            ! $covered => 'Menunggu rekening koran',
            $candidates !== [] => 'Kandidat mutasi · perlu review',
            $linked !== [] => 'Mutasi baru terhubung sebagian',
            default => 'Belum Matched di Bank',
        };
    }

    private function cashFlowModule(array $line): string
    {
        // Debit of the SAP bank GL is credit (money in) on the bank statement.
        return D::cmp($line['signed'], '0') > 0 ? 'ar' : 'ap';
    }

    private function transactionDetails(array $ids, array $bank, Collection $transactions): array
    {
        return array_map(function ($id) use ($bank, $transactions) {
            $transaction = $transactions->get($id);

            return $bank[$id] + ['reference' => $transaction->reference, 'description' => $transaction->description];
        }, $ids);
    }

    private function bankEvidence(BankAccount $account, string $start, string $end): array
    {
        $snapshots = ApprovedStatementSnapshot::where('bank_account_id', $account->id)->where('company_id', $account->company_id)
            ->where('environment', $account->environment)->where('currency_code', $account->currency_code)
            ->where('period_start', '<=', $end)->where('period_end', '>=', $start)->get();
        $statements = BankStatement::whereIn('id', $snapshots->pluck('bank_statement_id'))->get()->keyBy('id');
        $scope = app(BankDisplayReadScope::class);
        $days = [];
        foreach ($snapshots as $snapshot) {
            $statement = $statements->get($snapshot->bank_statement_id);
            $proof = $statement ? $scope->statementProof($statement) : null;
            $payload = $snapshot->payload;
            if ($statement?->status !== 'approved' || $statement->period_start !== $snapshot->period_start
                || $statement->period_end !== $snapshot->period_end || $proof['account']->id !== $account->id
                || ! $proof['validation']['validated'] || $proof['rows'] !== ($payload['rows'] ?? null)
                || ! hash_equals($snapshot->content_hash, app(SnapshotEvidence::class)->hash($payload))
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
