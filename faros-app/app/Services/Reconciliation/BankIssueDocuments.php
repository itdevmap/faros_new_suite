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

    public function __construct(
        array $objects,
        private readonly array $visible,
        private readonly string $currency,
    ) {
        foreach ($objects['JournalEntries'] as $journal) {
            $this->journals[(string) $journal['JdtNum']] = $journal;
        }
        foreach (array_intersect_key($objects, self::FAMILIES) as $family => $rows) {
            foreach ($rows as $document) {
                $this->documents[$family][(string) $document['DocEntry']][] = $document;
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

        return ['module' => $module, 'family' => $family, 'source_key' => $key, 'document' => $known ? self::reference($family, $key, $doc['DocNum'] ?? $key) : null,
            'partner' => $doc['CardCode'] ?? $line['business_partner'], 'cash_proven' => $cashProven, 'known' => $known, 'advance_keys' => $advances];
    }

    public function detail(array $line, array $verifiedLinks, string $cutoff, ?string $localCurrency): array
    {
        $family = $line['family'];
        $key = $line['source_key'];
        $doc = $line['known'] ? ($this->documents[$family][$key][0] ?? null) : null;
        $payment = in_array($family, ['IncomingPayments', 'VendorPayments'], true);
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
            $type = self::PAYMENT_TARGETS[$allocation['InvoiceType'] ?? ''] ?? null;
            $entry = (string) ($allocation['DocEntry'] ?? '');
            $date = substr($allocation['LinkDate'] ?? '', 0, 10);
            if ($type === null || self::FAMILIES[$type][0] !== $line['module'] || $entry === '' || $date > $cutoff) {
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
            $verified[$link['family']][$link['key']] = true;
            $targets[$link['family']][$link['key']] ??= [];
        }
        $references = [];
        foreach ($targets as $type => $entries) {
            foreach ($entries as $entry => $allocations) {
                $matches = $this->documents[$type][$entry] ?? [];
                $target = count($matches) === 1 ? $matches[0] : null;
                $date = substr($target['DocDate'] ?? '', 0, 10);
                if (! $partner || ($target['CardCode'] ?? null) !== $partner || ($target['DocCurrency'] ?? null) !== $this->currency
                    || $date === '' || $date > $cutoff) {
                    $target = null;
                }
                $references[] = self::reference($type, (string) $entry, $target['DocNum'] ?? null) + [
                    'date' => $target ? $date : null,
                    'allocations' => $allocations,
                    'verified' => isset($verified[$type][$entry]),
                ];
            }
        }

        return [
            'document' => isset(self::FAMILIES[$family]) ? self::reference($family, $key, $doc['DocNum'] ?? null) : null,
            'document_date' => $doc ? substr($doc['DocDate'], 0, 10) : null,
            'partner_label' => $line['module'] === 'ar' ? 'Customer' : 'Supplier',
            'partner_code' => $partner,
            'partner_name' => $name !== $partner ? $name : null,
            'total' => $amount,
            'total_label' => $payment ? 'Total payment SAP' : 'Total dokumen SAP',
            'journal_note' => trim($line['description']),
            'journal_reference' => trim($line['reference']),
            'journal_side' => D::cmp($line['signed'], '0') > 0 ? 'Debit' : 'Kredit',
            'references' => $references,
        ];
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
        $label .= $number !== '' ? ' #'.$number : ' · DocEntry '.$key;

        return ['family' => $family, 'module' => $module, 'label' => $label, 'tab' => $tab, 'key' => $key];
    }
}
