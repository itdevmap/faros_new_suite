<?php

namespace App\Services\Reconciliation;

use App\Models\ApAnalysisRun;
use App\Models\ApDocumentResult;
use App\Models\ArAnalysisRun;
use App\Models\ArDocumentResult;
use App\Models\AuditEvent;
use App\Models\SapDataSource;
use App\Models\User;
use App\Services\AccessControl;
use App\Support\Decimal as D;
use DomainException;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;

/** Read authenticated AR/AP analysis and apply the bank cut-off to its settlement evidence. */
class BankIssueSettlement
{
    public function read(User $actor, SapDataSource $source, string $currency, string $cutoff, array $candidates, bool $observe = false, bool $defer = false): array
    {
        $out = [];
        foreach (collect($candidates)->groupBy('module', preserveKeys: true) as $module => $items) {
            try {
                $out += $this->readModule($actor, $source, $currency, $cutoff, $module, $items->all(), $observe, $defer);
            } catch (DomainException $error) {
                if (in_array($error->getMessage(), [BankDocumentIssues::EVIDENCE_PENDING, 'QUEUE_LEASE_LOST', 'BANK_DISPLAY_PREPARATION_TIMEOUT'], true)) {
                    throw $error;
                }
                // A stale or unverifiable analysis cannot establish a match for this side.
            }
        }

        return $out;
    }

    private function readModule(User $actor, SapDataSource $source, string $currency, string $cutoff, string $module, array $items, bool $observe, bool $defer): array
    {
        [$engineClass, $domainClass, $runModel, $resultModel, $paymentFamily, $invoiceFamily, $runKey] = $module === 'ar'
            ? [ArAnalysis::class, ArReconciliation::class, ArAnalysisRun::class, ArDocumentResult::class, 'IncomingPayments', 'Invoices', 'ar_analysis_run_id']
            : [ApAnalysis::class, ApSourceSettlement::class, ApAnalysisRun::class, ApDocumentResult::class, 'VendorPayments', 'PurchaseInvoices', 'ap_analysis_run_id'];
        $requiredObjects = app($domainClass)->requiredObjects();
        $snapshot = app(SnapshotEvidence::class)->documentSnapshots(collect([$source]), $requiredObjects, $cutoff, null)->first();
        if (! $snapshot) {
            return [];
        }
        $table = (new $runModel)->getTable();
        $runs = DocumentAnalysisPeriod::fullRuns($runModel::query(), $module)->select($table.'.*')->selectSub(
            AuditEvent::select('sequence')->whereColumn('entity_id', $table.'.id')
                ->where('action', $module.'.analysis_queued')->orderByDesc('sequence')->limit(1),
            'request_sequence',
        )->where('company_id', $source->company_id)->where('sap_data_source_id', $source->id)
            ->where('environment', $source->environment)->where('company_db', $source->company_db)
            ->whereIn('sap_snapshot_id', app(PublicationIdentity::class)->ids($snapshot))->where('currency_code', $currency);
        $analysis = app($engineClass);
        $run = (clone $runs)->where('cutoff', $cutoff)->orderByDesc('request_sequence')->first();
        if ($run?->status !== 'completed') {
            $run = (clone $runs)->where('cutoff', '>', $cutoff)->where('status', 'completed')
                ->orderByDesc('cutoff')->orderByDesc('request_sequence')->first();
        }
        if (! $run) {
            return [];
        }
        $base = $resultModel::where($runKey, $run->id);
        $this->verifyAnalysis($actor, $analysis, $run, $base, $requiredObjects, $module, $defer);
        $later = $run->cutoff > $cutoff;
        $byFamily = collect($items)->groupBy('family');
        $paymentKeys = ($byFamily->get($paymentFamily) ?? collect())->pluck('source_key')->unique();
        $invoiceKeys = ($byFamily->get($invoiceFamily) ?? collect())->pluck('source_key')->unique();
        $partners = collect($items)->filter(fn ($item) => ! in_array($item['family'], [$paymentFamily, $invoiceFamily], true)
            || $item['advance_keys'] !== [])->pluck('partner')->filter()->unique()
            ->map(fn ($id) => hash_hmac('sha256', $source->id.':'.$id, config('intake.account_hash_key')));

        $payments = [];
        foreach ((clone $base)->where('family', $paymentFamily)->whereIn('source_key', $paymentKeys)->lazyById(150) as $row) {
            $payments[$row->source_key] = $analysis->document($row);
        }
        if ($observe) {
            $invoiceKeys = $invoiceKeys->merge(collect($payments)->flatMap(
                fn ($payment) => array_column($payment['applications'], 'invoice_key'),
            ))->unique();
        }
        $invoices = $applications = $advanceInvoices = [];
        $observedApplications = [];
        $journals = array_fill_keys(array_column($items, 'journal_key'), true);
        $invoiceQuery = (clone $base)->where('family', $invoiceFamily)
            ->where(fn ($query) => $query->whereIn('source_key', $invoiceKeys)->orWhereIn('card_hash', $partners));
        foreach ($invoiceQuery->lazyById(150) as $row) {
            $invoice = $analysis->document($row);
            $reference = BankIssueDocuments::reference($invoiceFamily, $row->source_key, $invoice['doc_num']);
            $matched = $invoice['matching_status'] === 'MATCHED' && (! $later || $this->settledBy($invoice, $cutoff));
            $invoices[$row->source_key] = ['status' => $later ? ($matched ? 'MATCHED' : null) : $invoice['matching_status'],
                'reference' => $reference];
            if ($observe && ! empty($invoice['posting_date']) && $invoice['posting_date'] <= $cutoff && $invoice['sap_status'] !== 'CANCELED') {
                $invoices[$row->source_key]['facts'] = $reference + BankIssueObservation::invoiceFacts($invoice, $cutoff, $later);
                $invoices[$row->source_key]['partner'] = $invoice['card_code'];
            }
            foreach ($invoice['applications'] as $event) {
                $kind = $event['kind'];
                if ($observe && isset($invoices[$row->source_key]['facts']) && ! empty($event['date']) && $event['date'] <= $cutoff) {
                    $eventJournals = $kind === 'down_payment'
                        ? array_unique($event['source_journal_ids'] ?? [])
                        : [(string) $event['journal_id']];
                    if (count($eventJournals) === 1 && isset($journals[$journal = reset($eventJournals)])) {
                        $observedApplications[$journal][] = ['reference' => $reference, 'partner' => $invoice['card_code']] + $event;
                    }
                }
                if ($kind === 'down_payment' && $row->sap_status !== 'CANCELED'
                    && ! empty($event['date']) && $event['date'] <= $cutoff) {
                    $advanceInvoices[$invoice['card_code']][$event['source_key']][$row->source_key] = $reference + [
                        'date' => $invoice['posting_date'],
                        'draw_date' => $event['date'],
                        'draw_amount' => $event['amount'],
                        'journal' => $event['journal_id'],
                        'matched' => $matched,
                        'source_journals' => array_values(array_unique($event['source_journal_ids'] ?? [])),
                    ];
                }
                if (! $matched) {
                    continue;
                }
                if ($kind === 'down_payment') {
                    $funding = array_values(array_unique($event['source_journal_ids'] ?? []));
                    if (count($funding) !== 1) {
                        continue;
                    }
                    $journal = (string) $funding[0];
                } elseif (in_array($kind, ['credit', 'manual_ir'], true)) {
                    $journal = (string) $event['journal_id'];
                } else {
                    continue;
                }
                if (isset($journals[$journal])) {
                    $applications[$journal][$row->source_key.':'.$event['key']] = ['reference' => $reference, 'partner' => $invoice['card_code']] + $event;
                }
            }
        }

        $results = [];
        foreach ($items as $key => $item) {
            if (! $item['known']) {
                continue;
            }
            $status = null;
            $links = [];
            $observedKeys = [];
            $remainder = null;
            if ($item['family'] === $invoiceFamily) {
                $status = $invoices[$item['source_key']]['status'] ?? null;
                $observedKeys[] = $item['source_key'];
            } elseif ($item['family'] === $paymentFamily && ($payment = $payments[$item['source_key']] ?? null)) {
                if ($observe) {
                    foreach ($payment['applications'] as $event) {
                        if ((string) $event['journal_id'] === $item['journal_key'] && ! empty($event['date']) && $event['date'] <= $cutoff) {
                            $observedKeys[] = (string) $event['invoice_key'];
                        }
                    }
                }
                if ($later && $payment['matching_status'] === 'MATCHED'
                    && (! $this->settledBy($payment, $cutoff)
                        || array_diff(array_column($payment['applications'], 'journal_id'), [$item['journal_key']]) !== [])) {
                    if (! $observe) {
                        continue;
                    }
                    $payment = null;
                }
                if ($payment !== null) {
                    $status = ! $later || $payment['matching_status'] === 'MATCHED' ? $payment['matching_status'] : null;
                    foreach ($payment['applications'] as $event) {
                        if ((string) $event['journal_id'] === $item['journal_key'] && (! $later || $status === 'MATCHED')) {
                            $invoiceKey = (string) $event['invoice_key'];
                            $links[$invoiceKey] ??= $invoices[$invoiceKey]['reference'] ?? BankIssueDocuments::reference($invoiceFamily, $invoiceKey, $invoiceKey);
                            $links[$invoiceKey]['applications'][] = ['amount' => $event['amount'], 'date' => $event['date']];
                        }
                    }
                    if ($status === 'MATCHED' && $links === []) {
                        $status = 'WAITING_SOURCE';
                    }
                    if ($payment['document_total'] !== null && D::cmp($payment['document_total'], $item['amount']) === 0) {
                        $remainder = $payment['unapplied_amount'];
                    }
                }
            }

            if ($status === null || $status === 'WAITING_SOURCE') {
                $events = $this->matchingApplications($module, $item, $applications[$item['journal_key']] ?? []);
                if ($events) {
                    $applied = D::sum(array_column($events, 'amount'));
                    $compare = D::cmp($applied, $item['amount']);
                    $status = match ($compare) {
                        0 => 'MATCHED', -1 => 'PARTIAL_MATCH', default => 'WAITING_SOURCE'
                    };
                    foreach ($events as $event) {
                        $invoiceKey = $event['reference']['key'];
                        $links[$invoiceKey] ??= $event['reference'];
                        $links[$invoiceKey]['applications'][] = ['amount' => $event['amount'], 'date' => $event['date']];
                    }
                    $remainder = $compare < 0 ? D::sub($item['amount'], $applied) : null;
                }
            }
            // A later analysis can prove an existing settlement, but cannot assign a historical exception.
            $advanceLinks = [];
            foreach (array_keys($item['advance_keys']) as $advanceKey) {
                if (isset($advanceInvoices[$item['partner']][$advanceKey])) {
                    $advanceLinks[$advanceKey] = array_values($advanceInvoices[$item['partner']][$advanceKey]);
                }
            }
            if (in_array($status, [null, 'WAITING_SOURCE', 'UNMATCHED'], true) && ($advance = $item['funded_advance'] ?? null)) {
                $draws = $advanceLinks[$advance['key']] ?? [];
                if ($this->advanceFullyApplied($advance, $draws)) {
                    $status = 'MATCHED';
                    $remainder = '0.0000';
                }
            }
            if ($later && $status !== 'MATCHED') {
                if ($advanceLinks === [] && ! $observe) {
                    continue;
                }
                $status = $remainder = null;
                $links = [];
            }
            $results[$key] = ['state' => $status ?? 'WAITING_SOURCE', 'snapshot_id' => $snapshot->id, 'cutoff' => $run->cutoff,
                'links' => array_values($links), 'remaining' => $remainder, 'advance_links' => $advanceLinks];
            if ($observe) {
                $events = $this->matchingApplications($module, $item, $observedApplications[$item['journal_key']] ?? []);
                array_push($observedKeys, ...array_map(fn ($event) => $event['reference']['key'], $events));
                foreach ($advanceLinks as $draws) {
                    foreach ($draws as $draw) {
                        if ($draw['source_journals'] === [$item['journal_key']]
                            || in_array($item['family'], ['DownPayments', 'PurchaseDownPayments'], true)) {
                            $observedKeys[] = $draw['key'];
                        }
                    }
                }
                $results[$key]['invoices'] = [];
                foreach (array_unique($observedKeys) as $invoiceKey) {
                    $invoice = $invoices[$invoiceKey] ?? [];
                    if (isset($invoice['facts']) && $item['partner'] !== null && $invoice['partner'] === $item['partner']) {
                        $results[$key]['invoices'][] = $invoice['facts'];
                    }
                }
            }
        }

        return $results;
    }

    private function verifyAnalysis(
        User $actor,
        ArAnalysis|ApAnalysis $analysis,
        ArAnalysisRun|ApAnalysisRun $run,
        Builder $results,
        array $requiredObjects,
        string $module,
        bool $defer,
    ): void {
        app(AccessControl::class)->authorize($actor, $module.'.view', $run->company_id);
        // Published result rows are immutable. Hash their ordered identities so
        // the verified manifest is reused only while it covers the same rows.
        $digest = hash_init('sha256');
        foreach ((clone $results)->toBase()->select(['id', 'index_hash', 'payload_hash'])->orderBy('id')->cursor() as $row) {
            hash_update($digest, json_encode($row, JSON_THROW_ON_ERROR));
        }
        $scope = app(MatchingEvidence::class)->hash([
            'runtime' => [app()->environment(), config('database.connections.mysql.host'), config('database.connections.mysql.port'), config('database.connections.mysql.database')],
            'module' => $module,
            'proof_version' => 1,
            'run' => $run->getAttributes(),
            'code' => $analysis->code(),
            'rows' => hash_final($digest),
        ]);
        $cache = Cache::store('file');
        $key = 'faros:bank:issue-analysis:'.$scope;
        $verified = false;
        if (is_string($encrypted = $cache->get($key))) {
            try {
                $proof = Crypt::decryptString($encrypted);
                $verified = hash_equals($scope, $proof);
                if ($defer && hash_equals('unavailable:'.$scope, $proof)) {
                    throw new DomainException('BANK_ISSUE_ANALYSIS_UNAVAILABLE');
                }
            } catch (DecryptException) {
                // Fall back to the live analysis verification.
            }
        }
        if (! $verified) {
            if ($defer) {
                throw new DomainException(BankDocumentIssues::EVIDENCE_PENDING);
            }
            try {
                $analysis->verify($actor, $run);
            } catch (DomainException $error) {
                if (! in_array($error->getMessage(), ['QUEUE_LEASE_LOST', 'BANK_DISPLAY_PREPARATION_TIMEOUT'], true)) {
                    $cache->put($key, Crypt::encryptString('unavailable:'.$scope), 90);
                }
                throw $error;
            }
            $cache->put($key, Crypt::encryptString($scope), 86400);

            return;
        }

        // Recheck the current publication and signed completion on every read.
        $context = app(SnapshotEvidence::class)->publishedContext($run->sap_snapshot_id, $requiredObjects, $run->cutoff);
        $fields = ['company_id', 'sap_data_source_id', 'environment', 'company_db'];
        if ($context['snapshot']->only($fields) !== $run->only($fields) || $context['source']->version !== $run->source_version) {
            throw new DomainException(strtoupper($module).'_SOURCE_CHANGED');
        }
        app(MatchingEvidence::class)->event($module.'.analysis_completed', $run->id, $run->content_hash);
    }

    private function advanceFullyApplied(array $advance, array $draws): bool
    {
        if ($draws === []) {
            return false;
        }
        foreach ($draws as $draw) {
            if (! $draw['matched'] || $draw['draw_date'] < $advance['date'] || $draw['source_journals'] !== [$advance['journal']]) {
                return false;
            }
        }

        return D::cmp(D::sum(array_column($draws, 'draw_amount')), $advance['amount']) === 0;
    }

    private function settledBy(array $document, string $cutoff): bool
    {
        $posted = $document['posting_date'] ?? null;
        $total = $document['document_total'] ?? null;
        $applied = $document['applied_amount'] ?? null;
        if (! is_string($posted) || $posted === '' || $posted > $cutoff || $document['applications'] === []
            || $total === null || $applied === null || D::cmp($total, '0') <= 0 || D::cmp($applied, $total) < 0) {
            return false;
        }
        foreach ($document['applications'] as $event) {
            $date = $event['date'] ?? null;
            if (! is_string($date) || $date === '' || $date > $cutoff) {
                return false;
            }
        }

        return true;
    }

    private function matchingApplications(string $module, array $item, array $events): array
    {
        return array_filter($events, function ($event) use ($module, $item) {
            if ($item['partner'] === null || $event['partner'] !== $item['partner']) {
                return false;
            }
            $key = (string) $event['source_key'];

            return match ($event['kind']) {
                'credit' => $item['family'] === ($module === 'ar' ? 'CreditNotes' : 'PurchaseCreditNotes') && $item['source_key'] === $key,
                'down_payment' => ($item['family'] === ($module === 'ar' ? 'DownPayments' : 'PurchaseDownPayments') && $item['source_key'] === $key)
                    || isset($item['advance_keys'][$key]),
                'manual_ir' => $item['family'] === 'JournalEntries',
                default => false,
            };
        });
    }
}
