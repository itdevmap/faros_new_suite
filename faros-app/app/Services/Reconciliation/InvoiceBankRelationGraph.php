<?php

namespace App\Services\Reconciliation;

use App\Support\Decimal;
use DomainException;

/** Joins explicit document identities to existing verified bank/JE pairs, never amount-only. */
class InvoiceBankRelationGraph
{
    public const STATUSES = [
        'HAS_BANK' => 'Ada pasangan bank', 'NO_BANK' => 'Belum ditemukan pada periode ini',
        'OUTSIDE' => 'Pasangan di luar periode', 'CHECK' => 'Referensi perlu diperiksa',
        'UNVERIFIED' => 'Bukti bank belum lengkap', 'CANCELED' => 'Dibatalkan',
    ];

    public function build(string $module, array $objects, array $pairs, string $from, string $until, string $cutoff, ?string $localCurrency, bool $bankComplete): array
    {
        $family = $module === 'ar' ? 'Invoices' : 'PurchaseInvoices';
        $payment = $module === 'ar' ? 'IncomingPayments' : 'VendorPayments';
        $advance = $module === 'ar' ? 'DownPayments' : 'PurchaseDownPayments';
        $credit = $module === 'ar' ? 'CreditNotes' : 'PurchaseCreditNotes';
        $types = $module === 'ar'
            ? [$family => ['13', 'ttARInvoice'], $payment => ['24', 'ttReceipt'], $advance => ['203', 'ttDownPayment', 'ttARDownPayment'], $credit => ['14', 'ttARCredItnote']]
            : [$family => ['18', 'ttAPInvoice'], $payment => ['46', 'ttVendorPayment'], $advance => ['204', 'ttPurchaseDownPayment', 'ttAPDownPayment'], $credit => ['19', 'ttAPCreditNote']];
        $raw = $normalized = $indices = $journals = $origins = [];
        foreach (array_keys($types) as $object) {
            foreach ($objects[$object] ?? [] as $document) {
                $indices[$object][(string) $document['DocEntry']][] = $document;
            }
        }
        foreach ($objects[$family] ?? [] as $invoice) {
            $key = (string) $invoice['DocEntry'];
            if (count($indices[$family][$key]) !== 1 || substr($invoice['DocDate'] ?? '', 0, 10) > $cutoff) {
                continue;
            }
            $raw[$key] = $invoice;
            $normalized[$key] = ['card_code' => $invoice['CardCode'] ?? '', 'currency' => $invoice['DocCurrency'] ?? '', 'applications' => []];
        }
        foreach ($objects['JournalEntries'] ?? [] as $journal) {
            $key = (string) $journal['JdtNum'];
            $journals[$key] = $journal;
            foreach ($types as $object => $nativeTypes) {
                if (in_array((string) ($journal['OriginalJournal'] ?? ''), $nativeTypes, true)) {
                    $origins[$object][(string) ($journal['Original'] ?? '')][] = $key;
                }
            }
        }
        $edges = app($module === 'ar' ? ArSourceGraph::class : ApSourceGraph::class)->build($objects, $normalized, $cutoff)['links'];
        $byJournal = [];
        foreach ($pairs as $pair) {
            $byJournal[(string) $pair['journal']][] = $pair;
        }
        $rows = [];
        foreach ($raw as $key => $invoice) {
            $links = $outside = $suspected = $references = [];
            foreach ($edges[$key] ?? [] as $edge) {
                // Same-party JE suggestions from the existing graph are not an invoice relationship.
                if (str_starts_with($edge['basis'], 'JE customer sama') || str_starts_with($edge['basis'], 'JE supplier sama')) {
                    if (empty($edge['recorded_on_invoice'])) {
                        continue;
                    }
                    $edge['basis'] = 'DocumentReferences';
                }
                $edgeFamily = $edge['family'];
                $edgeKey = (string) ($edge['source_key'] ?? '');
                $label = $this->label($edgeFamily, (string) ($edge['doc_num'] ?? $edgeKey));
                $references[$edgeFamily.':'.$edgeKey] = ['label' => $label, 'basis' => $edge['basis'], 'available' => $edge['target_available'] ?? true];
                $strong = $edge['checks'] !== [] && ! in_array(false, $edge['checks'], true)
                    && ! in_array($edgeFamily, ['JournalEntries', 'InternalReconciliations'], true);
                $journalKeys = [];
                $documentAmount = null;
                $paymentCash = null;
                if ($edgeFamily === 'JournalEntries') {
                    $journalKeys = [$edgeKey];
                    $strong = str_starts_with($edge['basis'], 'Invoice.TransNum')
                        && (string) ($invoice['TransNum'] ?? '') === $edgeKey
                        && in_array($edgeKey, $origins[$family][$key] ?? [], true);
                } elseif ($edgeFamily === 'InternalReconciliations') {
                    // IR references are shown, but unrelated peer JE lines never become a guessed pair.
                    foreach ($objects['InternalReconciliations'] ?? [] as $reconciliation) {
                        if ((string) ($reconciliation['ReconNum'] ?? '') !== $edgeKey) {
                            continue;
                        }
                        foreach ($reconciliation['InternalReconciliationRows'] ?? [] as $line) {
                            if (($line['ShortName'] ?? null) === ($invoice['CardCode'] ?? null) && isset($line['TransId'])) {
                                $journalKeys[] = (string) $line['TransId'];
                            }
                        }
                    }
                } else {
                    $matches = $indices[$edgeFamily][$edgeKey] ?? [];
                    if (count($matches) === 1) {
                        $target = $matches[0];
                        if ($edgeFamily === $payment && $localCurrency) {
                            try {
                                $cash = [];
                                foreach (['CashSum', 'TransferSum', 'CheckSum', 'CreditSum'] as $field) {
                                    $cash[] = Decimal::of($target[($invoice['DocCurrency'] ?? '') === $localCurrency ? $field : $field.'FC'] ?? null, 'sap', false);
                                }
                                $paymentCash = Decimal::sum($cash);
                            } catch (DomainException) { /* Missing cash breakdown cannot prove complete bank funding. */
                            }
                        }
                        if (app(DocumentSourceFacts::class)->excluded($target)) {
                            continue;
                        }
                        $strong = $strong && ! app(DocumentSourceFacts::class)->excluded($target)
                            && ($target['CardCode'] ?? null) === ($invoice['CardCode'] ?? null)
                            && ($target['DocCurrency'] ?? null) === ($invoice['DocCurrency'] ?? null)
                            && substr($target['DocDate'] ?? '', 0, 10) <= $cutoff;
                        if ($edgeFamily === $payment && str_contains($edge['basis'], 'PaymentInvoices.DocEntry')) {
                            $applicable = false;
                            foreach ($target['PaymentInvoices'] ?? [] as $application) {
                                if ((string) ($application['DocEntry'] ?? '') !== (string) $key
                                    || ! in_array((string) ($application['InvoiceType'] ?? ''), $module === 'ar' ? ['13', 'it_Invoice'] : ['18', 'it_PurchaseInvoice'], true)) {
                                    continue;
                                }
                                try {
                                    $date = app(ArApplicationDates::class)->date($application, $target, $invoice);
                                    $amount = $localCurrency ? ($application[($invoice['DocCurrency'] ?? '') === $localCurrency ? 'SumApplied' : 'AppliedFC'] ?? null) : null;
                                    $validApplication = $date <= $cutoff && $amount !== null && Decimal::cmp(Decimal::of($amount, 'sap'), '0') > 0;
                                    if ($validApplication) {
                                        $documentAmount = Decimal::add($documentAmount ?? '0', Decimal::of($amount, 'sap'));
                                    }
                                    $applicable = $applicable || $validApplication;
                                } catch (DomainException) {
                                    $strong = false;
                                }
                            }
                            $strong = $strong && $applicable;
                        }
                        $journalKeys = $origins[$edgeFamily][$edgeKey] ?? [];
                    }
                }
                foreach (array_unique($journalKeys) as $journalKey) {
                    $journal = $journals[$journalKey] ?? null;
                    if (! $journal || ($journal['UseAutoStorno'] ?? null) !== 'tNO' || ! array_key_exists('StornoDate', $journal)
                        || ! empty($journal['StornoDate']) || substr($journal['ReferenceDate'] ?? '', 0, 10) > $cutoff) {
                        continue;
                    }
                    foreach ($byJournal[$journalKey] ?? [] as $pair) {
                        if ($pair['currency'] !== ($invoice['DocCurrency'] ?? null)) {
                            continue;
                        }
                        $id = $pair['bank_id'].'|'.$pair['gl_key'];
                        $item = $pair + ['via' => $label, 'basis' => $edge['basis']];
                        if ($documentAmount !== null) {
                            $item += ['document_amount' => $documentAmount, 'document_family' => $edgeFamily, 'document_key' => $edgeKey];
                        }
                        if ($edgeFamily === $payment) {
                            $item += ['payment_key' => $edgeKey, 'payment_cash' => $paymentCash];
                        }
                        if ($pair['date'] < $from || $pair['date'] > $until) {
                            if ($strong) {
                                $outside[$id] = $item;
                            }
                        } elseif ($strong) {
                            $links[$id] = $item;
                        } else {
                            $suspected[$id] = $item;
                        }
                    }
                }
            }
            $facts = app(DocumentSourceFacts::class)->invoice($invoice, $invoice['DocCurrency'] ?? '', $localCurrency);
            $status = match (true) {
                app(DocumentSourceFacts::class)->excluded($invoice) => 'CANCELED',
                $links !== [] => 'HAS_BANK', $suspected !== [] => 'CHECK',
                $outside !== [] => 'OUTSIDE',
                ! $bankComplete || in_array(false, array_column($references, 'available'), true) => 'UNVERIFIED', default => 'NO_BANK',
            };
            $rows[] = ['module' => $module, 'key' => (string) $key, 'number' => isset($invoice['DocNum']) ? (string) $invoice['DocNum'] : null,
                'detail_available' => true, 'reference_number' => null,
                'source_date' => $invoice['_source_cutoff'] ?? $cutoff,
                'date' => substr($invoice['DocDate'] ?? '', 0, 10), 'partner' => $invoice['CardName'] ?? $invoice['CardCode'] ?? '',
                'currency' => $invoice['DocCurrency'] ?? '', 'total' => $facts['total'], 'total_basis' => $facts['total_basis'],
                'sap_status' => $facts['document_status'], 'status' => $status, 'links' => array_values($links),
                'resolution' => app(InvoiceBankResolution::class)->read($invoice, $module, $localCurrency, $invoice['_source_cutoff'] ?? $cutoff, array_values($links), array_values($outside)),
                'outside' => array_values($outside), 'suspected' => array_values($suspected), 'references' => array_values($references)];
        }

        return [...$rows, ...$this->missingInvoices($module, $objects, $raw, $pairs, $from, $until, $cutoff)];
    }

    /** Preserve native invoice identities even when the referenced invoice was not downloaded. */
    private function missingInvoices(string $module, array $objects, array $known, array $pairs, string $from, string $until, string $cutoff): array
    {
        $invoiceTypes = $module === 'ar' ? ['13', 'ttARInvoice'] : ['18', 'ttAPInvoice'];
        $paymentTypes = $module === 'ar' ? ['24', 'ttReceipt'] : ['46', 'ttVendorPayment'];
        $lineTypes = $module === 'ar' ? ['13', 'it_Invoice'] : ['18', 'it_PurchaseInvoice'];
        $paymentFamily = $module === 'ar' ? 'IncomingPayments' : 'VendorPayments';
        $payments = collect($objects[$paymentFamily] ?? [])->keyBy(fn ($row) => (string) $row['DocEntry']);
        $journals = collect($objects['JournalEntries'] ?? [])->keyBy(fn ($row) => (string) $row['JdtNum']);
        $missing = [];
        foreach ($pairs as $pair) {
            if ($pair['date'] < $from || $pair['date'] > $until) {
                continue;
            }
            $journal = $journals->get((string) $pair['journal']);
            if (! $journal || ($journal['UseAutoStorno'] ?? null) !== 'tNO' || ! array_key_exists('StornoDate', $journal)
                || ! empty($journal['StornoDate']) || substr($journal['ReferenceDate'] ?? '', 0, 10) > $cutoff) {
                continue;
            }
            $origin = (string) ($journal['OriginalJournal'] ?? '');
            $entry = (string) ($journal['Original'] ?? '');
            $targets = [];
            if (in_array($origin, $invoiceTypes, true) && $entry !== '') {
                $targets[] = ['entry' => $entry, 'number' => $journal['BaseReference'] ?? $journal['BaseRef'] ?? $journal['OriginalDocNum'] ?? null,
                    'via' => 'JE '.$pair['journal'], 'identified' => true];
            } elseif (in_array($origin, $paymentTypes, true)) {
                $payment = $payments->get($entry);
                if ($payment && (app(DocumentSourceFacts::class)->excluded($payment)
                    || substr($payment['DocDate'] ?? '', 0, 10) > $cutoff
                    || ($payment['DocCurrency'] ?? null) !== $pair['currency'])) {
                    continue;
                }
                foreach ($payment['PaymentInvoices'] ?? [] as $allocation) {
                    if (! in_array((string) ($allocation['InvoiceType'] ?? ''), $lineTypes, true) || ! isset($allocation['DocEntry'])) {
                        continue;
                    }
                    try {
                        $applied = $allocation['SumApplied'] ?? $allocation['AppliedFC'] ?? null;
                        if ($applied === null || Decimal::cmp(Decimal::of($applied, 'sap'), '0') <= 0) {
                            continue;
                        }
                    } catch (DomainException) {
                        continue;
                    }
                    $targets[] = ['entry' => (string) $allocation['DocEntry'], 'number' => $allocation['DocNum'] ?? $allocation['InvoiceDocNum'] ?? null,
                        'via' => ($module === 'ar' ? 'IP #' : 'OP #').($payment['DocNum'] ?? 'DocEntry '.$entry), 'identified' => true];
                }
                if ($targets === [] && ! $payment) {
                    $targets[] = ['entry' => 'JE:'.$pair['journal'], 'number' => null,
                        'via' => ($module === 'ar' ? 'IP ' : 'OP ').'DocEntry '.$entry, 'identified' => false];
                }
            }
            foreach ($targets as $target) {
                if (isset($known[$target['entry']])) {
                    continue;
                }
                $key = $target['entry'];
                $missing[$key] ??= ['module' => $module, 'key' => $key, 'number' => $target['number'] !== null ? (string) $target['number'] : null,
                    'detail_available' => false, 'reference_number' => $journal['Reference'] ?? null, 'source_date' => $cutoff,
                    'date' => null, 'partner' => 'Detail mitra belum tersedia', 'currency' => $pair['currency'],
                    'total' => null, 'total_basis' => null, 'sap_status' => 'UNKNOWN',
                    'resolution' => app(InvoiceBankResolution::class)->read(null, $module, null, $cutoff, []),
                    'status' => $target['identified'] ? 'HAS_BANK' : 'CHECK', 'links' => [], 'outside' => [], 'suspected' => [], 'references' => []];
                $id = $pair['bank_id'].'|'.$pair['gl_key'];
                $missing[$key]['links'][$id] = $pair + ['via' => $target['via'], 'basis' => 'Identitas dari referensi JE / PaymentInvoices; detail invoice belum tersedia.'];
            }
        }
        foreach ($missing as &$row) {
            $row['links'] = array_values($row['links']);
        }
        unset($row);

        return array_values($missing);
    }

    private function label(string $family, string $number): string
    {
        return (['IncomingPayments' => 'IP', 'VendorPayments' => 'OP', 'DownPayments' => 'AR DP',
            'PurchaseDownPayments' => 'AP DP', 'CreditNotes' => 'CM AR', 'PurchaseCreditNotes' => 'CM AP',
            'JournalEntries' => 'JE', 'InternalReconciliations' => 'Internal Reconciliation'][$family] ?? $family).' #'.$number;
    }
}
