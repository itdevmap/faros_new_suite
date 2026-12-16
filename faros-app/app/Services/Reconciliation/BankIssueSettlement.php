<?php

namespace App\Services\Reconciliation;

use App\Models\ApAnalysisRun;
use App\Models\ApDocumentResult;
use App\Models\ArAnalysisRun;
use App\Models\ArDocumentResult;
use App\Models\AuditEvent;
use App\Models\SapDataSource;
use App\Models\User;
use App\Support\Decimal as D;
use DomainException;

/** Read authenticated AR/AP analysis and apply the bank cut-off to its settlement evidence. */
class BankIssueSettlement
{
    public function read(User $actor, SapDataSource $source, string $currency, string $cutoff, array $candidates): array
    {
        $out = [];
        foreach (collect($candidates)->groupBy('module', preserveKeys: true) as $module => $items) {
            try {
                $out += $this->readModule($actor, $source, $currency, $cutoff, $module, $items->all());
            } catch (DomainException) {
                // A stale or unverifiable analysis cannot establish a match for this side.
            }
        }

        return $out;
    }

    private function readModule(User $actor, SapDataSource $source, string $currency, string $cutoff, string $module, array $items): array
    {
        [$engineClass, $domainClass, $runModel, $resultModel, $paymentFamily, $invoiceFamily, $runKey] = $module === 'ar'
            ? [ArAnalysis::class, ArReconciliation::class, ArAnalysisRun::class, ArDocumentResult::class, 'IncomingPayments', 'Invoices', 'ar_analysis_run_id']
            : [ApAnalysis::class, ApSourceSettlement::class, ApAnalysisRun::class, ApDocumentResult::class, 'VendorPayments', 'PurchaseInvoices', 'ap_analysis_run_id'];
        $snapshot = app(SnapshotEvidence::class)->documentSnapshots(
            collect([$source]), app($domainClass)->requiredObjects(), $cutoff, null,
        )->first();
        if (! $snapshot) {
            return [];
        }
        $table = (new $runModel)->getTable();
        $runs = $runModel::query()->select($table.'.*')->selectSub(
            AuditEvent::select('sequence')->whereColumn('entity_id', $table.'.id')
                ->where('action', $module.'.analysis_queued')->orderByDesc('sequence')->limit(1),
            'request_sequence',
        )->where('company_id', $source->company_id)->where('sap_data_source_id', $source->id)
            ->where('environment', $source->environment)->where('company_db', $source->company_db)
            ->where('sap_snapshot_id', $snapshot->id)->where('currency_code', $currency);
        $analysis = app($engineClass);
        $run = (clone $runs)->where('cutoff', $cutoff)->orderByDesc('request_sequence')->first();
        if ($run?->status !== 'completed') {
            $run = (clone $runs)->where('cutoff', '>', $cutoff)->where('status', 'completed')
                ->orderByDesc('cutoff')->orderByDesc('request_sequence')->first();
        }
        if (! $run) {
            return [];
        }
        $analysis->verify($actor, $run);
        $later = $run->cutoff > $cutoff;
        $base = $resultModel::where($runKey, $run->id);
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
        $invoices = $applications = [];
        $journals = array_fill_keys(array_column($items, 'journal_key'), true);
        $invoiceQuery = (clone $base)->where('family', $invoiceFamily)
            ->where(fn ($query) => $query->whereIn('source_key', $invoiceKeys)->orWhereIn('card_hash', $partners));
        foreach ($invoiceQuery->lazyById(150) as $row) {
            $invoice = $analysis->document($row);
            $reference = BankIssueDocuments::reference($invoiceFamily, $row->source_key, $invoice['doc_num']);
            $matched = $invoice['matching_status'] === 'MATCHED' && (! $later || $this->settledBy($invoice, $cutoff));
            $invoices[$row->source_key] = ['status' => $later ? ($matched ? 'MATCHED' : null) : $invoice['matching_status'],
                'reference' => $reference];
            if (! $matched) {
                continue;
            }
            foreach ($invoice['applications'] as $event) {
                $kind = $event['kind'];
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
            $remainder = null;
            if ($item['family'] === $invoiceFamily) {
                $status = $invoices[$item['source_key']]['status'] ?? null;
            } elseif ($item['family'] === $paymentFamily && ($payment = $payments[$item['source_key']] ?? null)) {
                if ($later && $payment['matching_status'] === 'MATCHED'
                    && (! $this->settledBy($payment, $cutoff)
                        || array_diff(array_column($payment['applications'], 'journal_id'), [$item['journal_key']]) !== [])) {
                    continue;
                }
                $status = ! $later || $payment['matching_status'] === 'MATCHED' ? $payment['matching_status'] : null;
                foreach ($payment['applications'] as $event) {
                    if ((string) $event['journal_id'] === $item['journal_key'] && (! $later || $status === 'MATCHED')) {
                        $invoiceKey = (string) $event['invoice_key'];
                        $links[$invoiceKey] = $invoices[$invoiceKey]['reference'] ?? BankIssueDocuments::reference($invoiceFamily, $invoiceKey, $invoiceKey);
                    }
                }
                if ($status === 'MATCHED' && $links === []) {
                    $status = 'WAITING_SOURCE';
                }
                if ($payment['document_total'] !== null && D::cmp($payment['document_total'], $item['amount']) === 0) {
                    $remainder = $payment['unapplied_amount'];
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
                        $links[$event['reference']['key']] = $event['reference'];
                    }
                    $remainder = $compare < 0 ? D::sub($item['amount'], $applied) : null;
                }
            }
            // A later analysis can prove an existing settlement, but cannot assign a historical exception.
            if ($later && $status !== 'MATCHED') {
                continue;
            }
            $results[$key] = ['state' => $status ?? 'WAITING_SOURCE', 'snapshot_id' => $snapshot->id, 'cutoff' => $run->cutoff,
                'links' => array_values($links), 'remaining' => $remainder];
        }

        return $results;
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
