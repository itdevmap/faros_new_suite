<?php

namespace App\Services\Reconciliation;

use DomainException;

/** Retained module evidence only. Every raw source row is still authenticated by SnapshotEvidence. */
class DocumentEvidenceScope
{
    private array $controls = [];
    private array $partners = [];
    private array $journals = [];
    private array $nativeDocuments = [];

    public function __construct(public readonly string $module)
    {
        if (!in_array($module, ['ar', 'ap'], true)) { throw new DomainException('DOCUMENT_EVIDENCE_MODULE'); }
    }

    public function families(): array
    {
        return $this->module === 'ar'
            ? ['Invoices', 'IncomingPayments', 'CreditNotes', 'DownPayments', 'InternalReconciliations', 'JournalEntries', 'ChartOfAccounts']
            : ['PurchaseInvoices', 'VendorPayments', 'PurchaseCreditNotes', 'PurchaseDownPayments', 'InternalReconciliations', 'JournalEntries', 'ChartOfAccounts'];
    }

    /** Analysis partition only. Keep complete control/partner/native journals so
     * ledger proof and malformed/wrong-account source evidence remain checkable.
     * Limits apply to this relevant set; financial read/prepare paths are unchanged.
     */
    public function controlObjects(array $objects, string $control, string $currency, string $cutoff): array
    {
        [$invoices, $payments, $credits] = $this->module === 'ar'
            ? ['Invoices', 'IncomingPayments', 'CreditNotes'] : ['PurchaseInvoices', 'VendorPayments', 'PurchaseCreditNotes'];
        $scoped = $objects;
        $scoped[$invoices] = array_values(array_filter($objects[$invoices], fn ($i) => ($i['ControlAccount'] ?? null) === $control && ($i['DocCurrency'] ?? null) === $currency && substr($i['DocDate'] ?? '', 0, 10) <= $cutoff));
        $ids = array_fill_keys(array_map(fn ($i) => (string) $i['DocEntry'], $scoped[$invoices]), true);
        $partners = array_fill_keys(array_column($scoped[$invoices], 'CardCode'), true);
        $scope = new self($this->module);
        foreach ($scoped[$invoices] as $i) $scope->identify($i, $invoices);
        foreach ([$payments => 'PaymentInvoices', $credits => 'DocumentLines'] as $family => $lines) {
            $scoped[$family] = array_values(array_filter($objects[$family], function ($d) use ($ids, $partners, $lines, $currency, $cutoff) {
                if (($d['DocCurrency'] ?? null) !== $currency || substr($d['DocDate'] ?? '', 0, 10) > $cutoff) return false;
                if (isset($partners[$d['CardCode'] ?? ''])) return true;
                foreach ($d[$lines] ?? [] as $line) if (isset($ids[(string) ($line[$lines === 'PaymentInvoices' ? 'DocEntry' : 'BaseEntry'] ?? '')])) return true;
                return false;
            }));
            foreach ($scoped[$family] as $d) $scope->identify($d, $family);
        }
        $scoped['JournalEntries'] = array_values(array_filter($objects['JournalEntries'], fn ($j) => $scope->keepJournal($j)));
        return $scoped;
    }

    public function identify(array $document, ?string $family = null, bool $retainReferencedJournals = false): void
    {
        $excludedPayment = in_array($family, ['IncomingPayments','VendorPayments'], true) && in_array($document['DocType'] ?? null, ['rAccount', $this->module === 'ar' ? 'rSupplier' : 'rCustomer'], true);
        // Analysis still retains and counts excluded payments, but their GL accounts
        // must not expand the customer/vendor journal scope to unrelated expenses/banks.
        if ($excludedPayment) { return; }
        $type = match ($family) {
            'Invoices'=>'ttARInvoice','IncomingPayments'=>'ttReceipt','CreditNotes'=>'ttARCredItnote','DownPayments'=>'ttDownPayment',
            'PurchaseInvoices'=>'ttAPInvoice','VendorPayments'=>'ttVendorPayment','PurchaseCreditNotes'=>'ttAPCreditNote','PurchaseDownPayments'=>'ttPurchaseDownPayment',default=>null,
        };
        if ($type && !$excludedPayment && isset($document['DocEntry']) && is_scalar($document['DocEntry'])) { $this->nativeDocuments[$type][(string)$document['DocEntry']] = true; }
        foreach (['ControlAccount'=>'controls', 'CardCode'=>'partners', 'TransNum'=>'journals'] as $field=>$set) {
            if ($field === 'CardCode' && $excludedPayment) { continue; }
            if (isset($document[$field]) && is_scalar($document[$field]) && (string)$document[$field] !== '') {
                $this->{$set}[(string)$document[$field]] = true;
            }
        }
        if ($retainReferencedJournals && in_array($family, ['Invoices', 'PurchaseInvoices'], true)) {
            foreach (app(InvoiceSourceReferences::class)->referencedJournals($document) as $key) {
                $this->journals[$key] = true;
            }
        }
    }

    public function keepJournal(array $journal): bool
    {
        $native = $this->module === 'ar'
            ? ['ttARInvoice', 'ttReceipt', 'ttARCredItnote', 'ttDownPayment']
            : ['ttAPInvoice', 'ttVendorPayment', 'ttAPCreditNote', 'ttPurchaseDownPayment'];
        if (isset($this->journals[(string)($journal['JdtNum'] ?? '')])) { return true; }
        if (in_array($journal['OriginalJournal'] ?? null, $native, true)) {
            if (!isset($journal['Original']) || !is_scalar($journal['Original']) || isset($this->nativeDocuments[$journal['OriginalJournal']][(string)$journal['Original']])) { return true; }
        }
        $lines = $journal['JournalEntryLines'] ?? null;
        // Unknown shape cannot establish irrelevance. Keep it for the original validator.
        if (!is_array($lines) || !$lines) { return true; }
        foreach ($lines as $line) {
            if (!is_array($line) || !isset($line['AccountCode']) || !is_scalar($line['AccountCode'])) { return true; }
            if (isset($this->controls[(string)$line['AccountCode']]) || (isset($line['ShortName']) && is_scalar($line['ShortName']) && isset($this->partners[(string)$line['ShortName']]))) { return true; }
        }
        return false;
    }
}
