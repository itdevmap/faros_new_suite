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

    public function identify(array $document, ?string $family = null): void
    {
        $excludedPayment = in_array($family, ['IncomingPayments','VendorPayments'], true) && in_array($document['DocType'] ?? null, ['rAccount', $this->module === 'ar' ? 'rSupplier' : 'rCustomer'], true);
        // Analysis still retains and counts excluded payments, but their GL accounts
        // must not expand the customer/vendor journal scope to unrelated expenses/banks.
        if ($excludedPayment) { return; }
        $type = match ($family) {
            'Invoices'=>'ttARInvoice','IncomingPayments'=>'ttReceipt','CreditNotes'=>'ttARCreditNote','DownPayments'=>'ttARDownPayment',
            'PurchaseInvoices'=>'ttAPInvoice','VendorPayments'=>'ttVendorPayment','PurchaseCreditNotes'=>'ttAPCreditNote','PurchaseDownPayments'=>'ttAPDownPayment',default=>null,
        };
        if ($type && !$excludedPayment && isset($document['DocEntry']) && is_scalar($document['DocEntry'])) { $this->nativeDocuments[$type][(string)$document['DocEntry']] = true; }
        foreach (['ControlAccount'=>'controls', 'CardCode'=>'partners', 'TransNum'=>'journals'] as $field=>$set) {
            if ($field === 'CardCode' && $excludedPayment) { continue; }
            if (isset($document[$field]) && is_scalar($document[$field]) && (string)$document[$field] !== '') {
                $this->{$set}[(string)$document[$field]] = true;
            }
        }
    }

    public function keepJournal(array $journal): bool
    {
        $native = $this->module === 'ar'
            ? ['ttARInvoice', 'ttReceipt', 'ttARCreditNote', 'ttARDownPayment']
            : ['ttAPInvoice', 'ttVendorPayment', 'ttAPCreditNote', 'ttAPDownPayment'];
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
