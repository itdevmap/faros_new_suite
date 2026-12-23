<?php

namespace App\Services\Reconciliation;

use App\Support\Decimal as D;
use DomainException;

/** Identify the AR/AP object from a verified bank journal and its native SAP origin. */
class BankIssueDocuments
{
    private const ORIGINS = [
        'ttReceipt' => 'IncomingPayments', '24' => 'IncomingPayments',
        'ttVendorPayment' => 'VendorPayments', '46' => 'VendorPayments',
        'ttARInvoice' => 'Invoices', '13' => 'Invoices',
        'ttAPInvoice' => 'PurchaseInvoices', '18' => 'PurchaseInvoices',
        'ttARCredItnote' => 'CreditNotes', '14' => 'CreditNotes',
        'ttAPCreditNote' => 'PurchaseCreditNotes', '19' => 'PurchaseCreditNotes',
        'ttDownPayment' => 'DownPayments', 'ttARDownPayment' => 'DownPayments', '203' => 'DownPayments',
        'ttPurchaseDownPayment' => 'PurchaseDownPayments', 'ttAPDownPayment' => 'PurchaseDownPayments', '204' => 'PurchaseDownPayments',
    ];

    private const FAMILIES = [
        'IncomingPayments' => ['ar', 'IP', 'Incoming Payments'],
        'VendorPayments' => ['ap', 'OP', 'Outgoing Payments'],
        'Invoices' => ['ar', 'Invoice AR', 'Daftar Invoice'],
        'PurchaseInvoices' => ['ap', 'Invoice AP', 'Daftar Invoice'],
        'CreditNotes' => ['ar', 'CM AR', null],
        'PurchaseCreditNotes' => ['ap', 'CM AP', null],
        'DownPayments' => ['ar', 'DP AR', null],
        'PurchaseDownPayments' => ['ap', 'DP AP', null],
    ];

    private const PAYMENT_TARGETS = [
        '13' => 'Invoices', 'it_Invoice' => 'Invoices',
        '18' => 'PurchaseInvoices', 'it_PurchaseInvoice' => 'PurchaseInvoices',
        '14' => 'CreditNotes', 'it_CredItnote' => 'CreditNotes',
        '19' => 'PurchaseCreditNotes', 'it_PurchaseCreditNote' => 'PurchaseCreditNotes',
        '203' => 'DownPayments', 'it_DownPayment' => 'DownPayments',
        '204' => 'PurchaseDownPayments', 'it_PurchaseDownPayment' => 'PurchaseDownPayments',
    ];

    private array $journals = [];

    private array $documents = [];

    private array $advanceFunders = [];

    private array $accountNames = [];

    private array $invoiceControlAccounts = [];

    public function __construct(
        array $objects,
        private readonly array $visible,
        private readonly string $currency,
    ) {
        foreach ($objects['JournalEntries'] as $journal) {
            $this->journals[(string) $journal['JdtNum']] = $journal;
        }
        foreach ($objects['ChartOfAccounts'] ?? [] as $account) {
            $this->accountNames[$account['Code']] = $account['Name'] ?? '';
        }
        foreach (array_intersect_key($objects, self::FAMILIES) as $family => $rows) {
            foreach ($rows as $document) {
                $this->documents[$family][(string) $document['DocEntry']][] = $document;
                if (! empty($document['ControlAccount'])) {
                    $this->invoiceControlAccounts[$document['ControlAccount']] = true;
                }
                if (in_array($family, ['IncomingPayments', 'VendorPayments'], true) && ! app(DocumentSourceFacts::class)->excluded($document)) {
                    foreach ($document['PaymentInvoices'] ?? [] as $allocation) {
                        $target = self::PAYMENT_TARGETS[(string) ($allocation['InvoiceType'] ?? '')] ?? null;
                        if (in_array($target, ['DownPayments', 'PurchaseDownPayments'], true) && ! empty($allocation['DocEntry'])) {
                            $this->advanceFunders[$target][$allocation['DocEntry']][$document['DocEntry']] = substr($document['DocDate'] ?? '', 0, 10);
                        }
                    }
                }
            }
        }
    }

    public function forLine(array $line): ?array
    {
        $journal = $this->journals[$line['journal_key']];
        if (($journal['UseAutoStorno'] ?? null) === 'tYES' || ! empty($journal['StornoDate'])) {
            return null;
        }
        $stornoChecked = ($journal['UseAutoStorno'] ?? null) === 'tNO' && array_key_exists('StornoDate', $journal);
        $origin = (string) ($journal['OriginalJournal'] ?? '');
        $family = self::ORIGINS[$origin] ?? null;

        if ($family === null) {
            $module = match ($line['business_partner_type']) {
                'customer' => 'ar',
                'vendor' => 'ap',
                default => null,
            };
            if (! in_array($origin, ['30', 'ttJournalEntry'], true) || ! $module || ! $this->visible[$module]
                || $line['cash_classification'] !== null || (string) ($journal['Original'] ?? '') !== $line['journal_key']) {
                return null;
            }

            return ['module' => $module, 'family' => 'JournalEntries', 'source_key' => $line['journal_key'], 'document' => null,
                'partner' => $line['business_partner'], 'cash_proven' => $stornoChecked, 'known' => true, 'advance_keys' => []];
        }

        $module = self::FAMILIES[$family][0];
        if (! $this->visible[$module]) {
            return null;
        }
        $key = (string) ($journal['Original'] ?? '');
        $matches = $this->documents[$family][$key] ?? [];
        $doc = count($matches) === 1 ? $matches[0] : null;
        if ($doc && (app(DocumentSourceFacts::class)->excluded($doc) || ($doc['DocType'] ?? null) === 'rAccount')) {
            return null;
        }
        $date = substr($doc['DocDate'] ?? '', 0, 10);
        $known = $doc && $date !== '' && $date <= $line['date'] && ($doc['DocCurrency'] ?? null) === $this->currency
            && app(DocumentSourceFacts::class)->cancellation($doc) === 'ACTIVE';
        $paymentDirection = match ($family) {
            'IncomingPayments' => 1,
            'VendorPayments' => -1,
            default => null,
        };
        $cashProven = $known && $stornoChecked
            && ($paymentDirection === null || ($date === $line['date'] && D::cmp($line['signed'], '0') === $paymentDirection));

        $advances = [];
        $advanceTypes = $module === 'ar' ? ['203', 'it_DownPayment'] : ['204', 'it_PurchaseDownPayment'];
        if ($paymentDirection !== null) {
            foreach ($doc['PaymentInvoices'] ?? [] as $link) {
                if (in_array((string) ($link['InvoiceType'] ?? ''), $advanceTypes, true) && isset($link['DocEntry'])) {
                    $advances[(string) $link['DocEntry']] = true;
                }
            }
        }

        return ['module' => $module, 'family' => $family, 'source_key' => $key, 'document' => $known ? self::reference($family, $key, $doc['DocNum'] ?? null) : null,
            'partner' => $doc['CardCode'] ?? $line['business_partner'], 'cash_proven' => $cashProven, 'known' => $known, 'advance_keys' => $advances];
    }

    /** Document identities from SAP links. They do not imply a settlement or another cash movement. */
    public function journalTrace(string $journalKey, string $cutoff): array
    {
        $journal = $this->journals[$journalKey] ?? [];
        $family = self::ORIGINS[(string) ($journal['OriginalJournal'] ?? '')] ?? null;
        $key = (string) ($journal['Original'] ?? '');
        $document = $family !== null ? $this->traceDocument($family, $key, $cutoff) : null;
        $references = [];
        if ($document !== null) {
            $references[$family.':'.$key] = self::reference($family, $key, $document['DocNum'] ?? null);
            $invoices = [];
            if (in_array($family, ['Invoices', 'PurchaseInvoices'], true)) {
                $invoices[] = [$family, $document];
            }
            foreach ($document['PaymentInvoices'] ?? [] as $allocation) {
                $type = self::PAYMENT_TARGETS[(string) ($allocation['InvoiceType'] ?? '')] ?? null;
                $entry = (string) ($allocation['DocEntry'] ?? '');
                $target = $type !== null ? $this->traceDocument($type, $entry, $cutoff) : null;
                if ($target === null) {
                    continue;
                }
                try {
                    if (app(ArApplicationDates::class)->date($allocation, $document, $target) > $cutoff) {
                        continue;
                    }
                } catch (DomainException) {
                    continue;
                }
                $references[$type.':'.$entry] = self::reference($type, $entry, $target['DocNum'] ?? null);
                if (in_array($type, ['Invoices', 'PurchaseInvoices'], true)) {
                    $invoices[] = [$type, $target];
                }
            }
            foreach ($invoices as [$type, $invoice]) {
                $advance = $type === 'Invoices' ? 'DownPayments' : 'PurchaseDownPayments';
                foreach ($invoice['DownPaymentsToDraw'] ?? [] as $draw) {
                    $entry = (string) $draw['DocEntry'];
                    $target = $this->traceDocument($advance, $entry, $cutoff);
                    if ($target !== null) {
                        $references[$advance.':'.$entry] = self::reference($advance, $entry, $target['DocNum'] ?? null);
                    }
                }
            }
        }

        return [
            'documents' => array_values(array_column($references, 'label')),
            'lines' => $this->journalLines($journal),
        ];
    }

    private function traceDocument(string $family, string $key, string $cutoff): ?array
    {
        $matches = $this->documents[$family][$key] ?? [];
        if (! $this->visible[self::FAMILIES[$family][0]] || count($matches) !== 1) {
            return null;
        }
        $document = $matches[0];
        $date = substr($document['DocDate'] ?? '', 0, 10);

        return $date !== '' && $date <= $cutoff ? $document : null;
    }

    public function isDirectGl(array $line): bool
    {
        $journal = $this->journals[$line['journal_key']];
        // The candidate graph verifies the opposite amount and currency for a two-line journal.
        if (! $line['relationship_proven'] || $line['counter_account'] === null
            || ($journal['OriginalJournal'] ?? null) !== 'ttJournalEntry'
            || isset($this->invoiceControlAccounts[$line['counter_account']])
            || $line['business_partner'] !== null) {
            return false;
        }

        foreach ($journal['JournalEntryLines'] as $entry) {
            $account = $entry['AccountCode'] ?? null;
            if (! isset($this->accountNames[$account]) || ($entry['ShortName'] ?? null) !== $account) {
                return false;
            }
        }

        return true;
    }

    public function invoiceLinks(array $line, array $detail, array $verified, string $cutoff, string $snapshotDate, ?string $localCurrency): array
    {
        $verifiedByKey = array_column($verified, null, 'key');
        $invoices = array_filter($verifiedByKey, fn ($invoice) => $invoice['sap_status'] === 'OPEN');
        if (! $line['cash_proven']) {
            return array_values($invoices);
        }

        $family = $line['module'] === 'ar' ? 'Invoices' : 'PurchaseInvoices';
        if ($line['family'] === $family && ! isset($verifiedByKey[$line['source_key']])
            && $detail['document'] && $detail['sap_invoice_status'] === 'OPEN') {
            $invoices[$line['source_key']] = $this->nativeInvoice($detail['document'], $snapshotDate, $localCurrency);
        }
        foreach ($detail['references'] as $reference) {
            if ($reference['family'] !== $family || isset($verifiedByKey[$reference['key']])
                || $reference['reference_issue'] !== null || $reference['sap_invoice_status'] !== 'OPEN') {
                continue;
            }
            if ($this->hasPaymentAllocation($reference, $cutoff)) {
                $invoices[$reference['key']] = $this->nativeInvoice($reference, $snapshotDate, $localCurrency);
            }
        }

        return array_values($invoices);
    }

    private function nativeInvoice(array $reference, string $snapshotDate, ?string $localCurrency): array
    {
        $document = ($this->documents[$reference['family']][$reference['key']] ?? [])[0] ?? [];
        $local = $this->currency === $localCurrency;
        $total = $paid = $outstanding = null;
        if ($localCurrency !== null && ($document['DocCurrency'] ?? null) === $this->currency) {
            $total = $this->amount($document[$local ? 'DocTotal' : 'DocTotalFc'] ?? null);
            $paid = $this->amount($document[$local ? 'PaidToDate' : 'PaidToDateFC'] ?? null);
            if (empty($document['bank_invoice_drawn_advance']) && $total !== null && $paid !== null
                && D::cmp($paid, '0') >= 0 && D::cmp($total, $paid) >= 0) {
                $outstanding = D::sub($total, $paid);
            }
        }

        return array_intersect_key($reference, array_flip(['family', 'key', 'module', 'tab', 'label'])) + [
            'sap_status' => 'OPEN',
            'status_date' => $snapshotDate,
            'balance_date' => $snapshotDate,
            'outstanding' => $outstanding,
            'total' => $total,
            'paid' => $paid,
            'cutoff_outstanding' => null,
            'cutoff_date' => null,
            'outstanding_difference' => null,
        ];
    }

    public function missingInvoiceLinks(array $line, array $detail, array $verified, string $cutoff): array
    {
        if (! $line['cash_proven']) {
            return [];
        }

        $verifiedByKey = array_column($verified, null, 'key');
        $family = $line['module'] === 'ar' ? 'Invoices' : 'PurchaseInvoices';
        $missing = [];
        foreach ($detail['references'] as $reference) {
            if ($reference['family'] === $family && $reference['reference_issue'] === 'missing'
                && ! isset($verifiedByKey[$reference['key']]) && $this->hasPaymentAllocation($reference, $cutoff)) {
                $missing[$family.':'.$reference['key']] = true;
            }
        }

        return $missing;
    }

    private function hasPaymentAllocation(array $reference, string $cutoff): bool
    {
        foreach ($reference['allocations'] as $allocation) {
            if ($allocation['date'] !== '' && $allocation['date'] <= $cutoff && $allocation['amount'] !== null
                && D::cmp($allocation['amount'], '0') > 0) {
                return true;
            }
        }

        return false;
    }

    public function fundedAdvance(array $line, string $cutoff, ?string $localCurrency): ?array
    {
        if ($localCurrency === null || ! $line['cash_proven'] || count($line['advance_keys']) !== 1) {
            return null;
        }
        $payment = $this->documents[$line['family']][$line['source_key']][0];
        $allocations = $payment['PaymentInvoices'];
        $ar = $line['module'] === 'ar';
        if (count($allocations) !== 1 || ($payment['DocType'] ?? null) !== ($ar ? 'rCustomer' : 'rSupplier')
            || ! empty($payment['PaymentAccounts']) || empty($payment['CardCode'])) {
            return null;
        }
        $allocation = reset($allocations);
        $key = (string) array_key_first($line['advance_keys']);
        $family = $ar ? 'DownPayments' : 'PurchaseDownPayments';
        $matches = $this->documents[$family][$key] ?? [];
        $advance = count($matches) === 1 ? $matches[0] : null;
        $funders = array_filter($this->advanceFunders[$family][$key] ?? [], fn ($date) => $date <= $cutoff);
        if (count($funders) !== 1 || ! isset($funders[$line['source_key']]) || ! $advance
            || ! in_array($advance['DownPaymentType'] ?? null, ['dptInvoice', 1, '1'], true)
            || ($advance['CardCode'] ?? null) !== $payment['CardCode'] || ($advance['DocCurrency'] ?? null) !== $this->currency
            || app(DocumentSourceFacts::class)->cancellation($advance) !== 'ACTIVE' || empty($advance['TransNum'])) {
            return null;
        }
        try {
            $date = app(ArApplicationDates::class)->date($allocation, $payment, $advance);
            $local = $this->currency === $localCurrency;
            $amount = $line['amount'];
            $cash = app(PaymentInstruments::class)->total($payment, $this->currency, $localCurrency);
            $paid = D::of($advance[$local ? 'PaidToDate' : 'PaidToDateFC'] ?? null, 'sap', false);
            $total = D::of($advance[$local ? 'DocTotal' : 'DocTotalFc'] ?? null, 'sap', false);
            $applied = D::of($allocation[$local ? 'SumApplied' : 'AppliedFC'] ?? null, 'sap', false);
            if ($date > $cutoff || $cash === null || D::cmp($amount, '0') <= 0
                || D::cmp($amount, $cash) !== 0 || D::cmp($amount, $paid) !== 0
                || D::cmp($amount, $total) !== 0 || D::cmp($amount, $applied) !== 0
                || D::cmp(D::of($allocation['DiscountPercent'] ?? null, 'sap'), '0') !== 0
                || D::cmp(D::of($allocation['TotalDiscount'] ?? null, 'sap'), '0') !== 0) {
                return null;
            }

            return ['key' => $key, 'journal' => (string) $advance['TransNum'], 'date' => $date, 'amount' => $amount];
        } catch (DomainException) {
            return null;
        }
    }

    public function detail(array $line, array $verifiedLinks, string $cutoff, ?string $localCurrency, array $advanceLinks = []): array
    {
        $family = $line['family'];
        $key = $line['source_key'];
        $doc = $line['known'] ? ($this->documents[$family][$key][0] ?? null) : null;
        $payment = in_array($family, ['IncomingPayments', 'VendorPayments'], true);
        $partnerType = match ($doc['DocType'] ?? null) {
            'rCustomer' => 'Customer',
            'rSupplier' => 'Supplier',
            default => match ($line['module']) {
                'ar' => 'Customer',
                'ap' => 'Supplier',
                default => null,
            },
        };
        $otherPartnerPayment = (($family === 'VendorPayments' && ($doc['DocType'] ?? null) === 'rCustomer')
            || ($family === 'IncomingPayments' && ($doc['DocType'] ?? null) === 'rSupplier'))
            && ($doc['PaymentInvoices'] ?? null) === [];
        $partner = $doc['CardCode'] ?? $line['business_partner'];
        $name = $doc['CardName'] ?? ($partner === $line['business_partner'] ? $line['business_partner_name'] : null);
        $amount = null;
        if ($doc && $localCurrency !== null) {
            $amount = $payment
                ? app(PaymentInstruments::class)->total($doc, $this->currency, $localCurrency)
                : $this->amount($doc[$this->currency === $localCurrency ? 'DocTotal' : 'DocTotalFc'] ?? null);
        }

        $targets = [];
        foreach ($doc['PaymentInvoices'] ?? [] as $allocation) {
            $type = self::PAYMENT_TARGETS[(string) ($allocation['InvoiceType'] ?? '')] ?? null;
            $entry = (string) ($allocation['DocEntry'] ?? '');
            if ($type === null || self::FAMILIES[$type][0] !== $line['module'] || $entry === '') {
                continue;
            }
            $matches = $this->documents[$type][$entry] ?? [];
            try {
                $date = app(ArApplicationDates::class)->date($allocation, $doc, count($matches) === 1 ? $matches[0] : null);
            } catch (DomainException) {
                continue;
            }
            if ($date > $cutoff) {
                continue;
            }
            $field = $this->currency === $localCurrency ? 'SumApplied' : 'AppliedFC';
            $targets[$type][$entry][] = [
                'date' => $date,
                'amount' => $localCurrency === null ? null : $this->amount($allocation[$field] ?? null),
            ];
        }
        $verified = [];
        foreach ($verifiedLinks as $link) {
            $applications = array_values(array_filter(
                $link['applications'],
                fn ($application) => $application['date'] && $application['date'] <= $cutoff,
            ));
            if ($applications === []) {
                continue;
            }
            $verified[$link['family']][$link['key']] = $applications;
            $targets[$link['family']][$link['key']] ??= [];
        }
        $references = [];
        foreach ($targets as $type => $entries) {
            foreach ($entries as $entry => $allocations) {
                $matches = $this->documents[$type][$entry] ?? [];
                $target = count($matches) === 1 ? $matches[0] : null;
                $date = substr($target['DocDate'] ?? '', 0, 10);
                $referenceIssue = match (true) {
                    $matches === [] => 'missing',
                    count($matches) !== 1 => 'duplicate',
                    ! $partner => 'partner_unknown',
                    ($target['CardCode'] ?? null) !== $partner => 'partner_mismatch',
                    ($target['DocCurrency'] ?? null) !== $this->currency => 'currency_mismatch',
                    $date === '' => 'date_missing',
                    $date > $cutoff => 'after_cutoff',
                    default => null,
                };
                $target = $referenceIssue === null ? $target : null;
                $advance = in_array($type, ['DownPayments', 'PurchaseDownPayments'], true);
                $activeAdvance = $advance && $target && app(DocumentSourceFacts::class)->cancellation($target) === 'ACTIVE';
                $nativeAmount = $localCurrency === null ? null
                    : $this->amount($target[$this->currency === $localCurrency ? 'DocTotal' : 'DocTotalFc'] ?? null);
                $verifiedApplications = $verified[$type][$entry] ?? [];
                $amounts = array_column($verifiedApplications ?: $allocations, 'amount');
                $references[] = self::reference($type, (string) $entry, $target['DocNum'] ?? null) + [
                    'date' => $target ? $date : null,
                    'reference_issue' => $referenceIssue,
                    'sap_invoice_status' => $this->invoiceStatus($type, $target),
                    'allocations' => $allocations,
                    'verified' => isset($verified[$type][$entry]),
                    'verified_applications' => $verifiedApplications,
                    'related_amount' => $amounts && ! in_array(null, $amounts, true) ? D::sum($amounts) : null,
                    'total' => $nativeAmount,
                    'paid_at_snapshot' => $activeAdvance && $localCurrency !== null
                        ? $this->amount($target[$this->currency === $localCurrency ? 'PaidToDate' : 'PaidToDateFC'] ?? null) : null,
                    'draws' => $activeAdvance ? ($advanceLinks[$entry] ?? []) : [],
                ];
            }
        }

        $document = isset(self::FAMILIES[$family]) ? self::reference($family, $key, $doc['DocNum'] ?? null) : null;
        if ($otherPartnerPayment) {
            $document['tab'] = null;
        }
        return [
            'document' => $document,
            'document_date' => $doc ? substr($doc['DocDate'], 0, 10) : null,
            'sap_invoice_status' => $this->invoiceStatus($family, $doc),
            'partner_label' => $partnerType,
            'other_partner_payment' => $otherPartnerPayment,
            'empty_payment_allocations' => $payment && ($doc['PaymentInvoices'] ?? null) === [],
            'partner_code' => $partner,
            'partner_name' => $name !== $partner ? $name : null,
            'total' => $amount,
            'total_label' => $payment ? 'Total payment SAP' : 'Total dokumen SAP',
            'journal_note' => trim($line['description']),
            'journal_reference' => trim($line['reference']),
            'counter_account' => $line['counter_account'],
            'counter_account_name' => $this->accountNames[$line['counter_account'] ?? ''] ?? null,
            'journal_side' => D::cmp($line['signed'], '0') > 0 ? 'Debit' : 'Kredit',
            'journal_currency' => $localCurrency,
            'journal_lines' => $this->journalLines($this->journals[$line['journal_key']] ?? []),
            'references' => $references,
        ];
    }

    private function journalLines(array $journal): array
    {
        return array_map(fn ($row) => [
            'line' => $row['Line_ID'] ?? null,
            'account' => $row['AccountCode'] ?? null,
            'debit' => $this->amount($row['Debit'] ?? null),
            'credit' => $this->amount($row['Credit'] ?? null),
        ], $journal['JournalEntryLines'] ?? []);
    }

    private function invoiceStatus(string $family, ?array $document): ?string
    {
        if ($document === null || ! in_array($family, ['Invoices', 'PurchaseInvoices'], true)
            || app(DocumentSourceFacts::class)->cancellation($document) !== 'ACTIVE') {
            return null;
        }

        return match ($document['DocumentStatus'] ?? null) {
            'bost_Open' => 'OPEN',
            'bost_Close' => 'CLOSED',
            default => null,
        };
    }

    private function amount(mixed $value): ?string
    {
        try {
            return $value === null ? null : D::of($value, 'sap');
        } catch (DomainException) {
            return null;
        }
    }

    public static function reference(string $family, string $key, string|int|null $number): array
    {
        [$module, $label, $tab] = self::FAMILIES[$family];

        $number = trim((string) $number);
        $label .= $number !== '' ? ' #'.$number : ' · DocNum belum tersedia';

        return ['family' => $family, 'module' => $module, 'label' => $label, 'tab' => $tab, 'key' => $key];
    }
}
