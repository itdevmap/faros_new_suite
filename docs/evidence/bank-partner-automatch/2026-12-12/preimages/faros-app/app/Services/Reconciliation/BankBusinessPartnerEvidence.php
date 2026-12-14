<?php

namespace App\Services\Reconciliation;

use App\Models\BankAccount;

/** Pure interpretation of authenticated, same-source documents. No master-data or bank-owner assumption. */
class BankBusinessPartnerEvidence
{
    private const TYPES = ['rCustomer' => 'customer', 'rSupplier' => 'vendor', 'rAccount' => 'account'];
    private const FAMILIES = ['Invoices' => 'customer', 'CreditNotes' => 'customer', 'DownPayments' => 'customer', 'PurchaseInvoices' => 'vendor', 'PurchaseCreditNotes' => 'vendor', 'PurchaseDownPayments' => 'vendor'];

    public function index(array $e, string $cutoff): array
    {
        $index = [];
        foreach (array_merge(array_keys(self::FAMILIES), ['IncomingPayments', 'VendorPayments']) as $family) {
            foreach ($e['objects'][$family] ?? [] as $doc) {
                if (! $this->inPeriod($doc, $cutoff)) { continue; }
                $code = $this->text($doc['CardCode'] ?? null);
                $kind = self::FAMILIES[$family] ?? (self::TYPES[$doc['DocType'] ?? ''] ?? null);
                if (! $code || ! in_array($kind, ['customer', 'vendor'], true)) { continue; }
                $index[$code]['types'][$kind] = true;
                $name = $this->text($doc['CardName'] ?? null);
                if ($name) { $index[$code]['names'][$name] = true; }
            }
        }
        return $index;
    }

    public function document(array $doc, string $family, array $index, string $cutoff): array
    {
        if (! $this->inPeriod($doc, $cutoff)) { return $this->empty('DOCUMENT_AFTER_CUTOFF_OR_DATE_UNPROVEN'); }
        $kind = self::FAMILIES[$family] ?? (self::TYPES[$doc['DocType'] ?? ''] ?? null);
        $code = $this->text($doc['CardCode'] ?? null);
        if ($kind === 'account') {
            return array_replace($this->empty('PAYMENT_TO_GL_ACCOUNT'), ['account_code' => $code, 'origin' => $family, 'status' => 'account_document']);
        }
        if (! $code) { return $this->empty('SAP_PARTNER_CODE_MISSING'); }
        $knownTypes = array_keys($index[$code]['types'] ?? []);
        if ($kind === null && !array_key_exists('DocType', $doc) && count($knownTypes) === 1) { $kind = $knownTypes[0]; }
        $name = $this->text($doc['CardName'] ?? null);
        $names = array_keys($index[$code]['names'] ?? []);
        if (! $name && count($names) === 1) { $name = $names[0]; }
        return ['code' => $code, 'name' => $name, 'type' => $kind ?? 'unknown', 'origin' => $family,
            'status' => $kind === null ? 'type_unproven' : 'document_evidenced', 'reason' => 'SAP_DOCUMENT_CARD_IDENTITY',
            'name_conflict' => count($names) > 1, 'type_conflict' => count($knownTypes) > 1, 'bank_identity_verified' => false];
    }

    public function journal(array $journal, ?array $payment, ?string $family, array $index, string $cutoff): array
    {
        if ($payment !== null && $family !== null) { return $this->document($payment, $family, $index, $cutoff); }
        if (! $this->inPeriod(['DocDate' => $journal['ReferenceDate'] ?? null], $cutoff)) { return $this->empty('DOCUMENT_AFTER_CUTOFF_OR_DATE_UNPROVEN'); }
        $codes = [];
        foreach ($journal['JournalEntryLines'] ?? [] as $line) {
            $short = $this->text($line['ShortName'] ?? null);
            // A GL account repeated as ShortName is not a business partner.
            if ($short && $short !== ($line['AccountCode'] ?? null) && isset($index[$short])) { $codes[$short] = true; }
        }
        if (count($codes) !== 1) { return $this->empty($codes ? 'MULTIPLE_JOURNAL_BUSINESS_PARTNERS' : 'SAP_PARTNER_NOT_PROVEN'); }
        $code = array_key_first($codes); $known = $index[$code];
        $names = array_keys($known['names'] ?? []); $types = array_keys($known['types'] ?? []);
        return ['code' => $code, 'name' => count($names) === 1 ? $names[0] : null, 'type' => count($types) === 1 ? $types[0] : 'unknown',
            'origin' => 'JournalEntries.ShortName', 'status' => 'journal_evidenced', 'reason' => 'UNIQUE_JOURNAL_BP_WITH_SOURCE_DOCUMENT',
            'name_conflict' => count($names) > 1, 'type_conflict' => count($types) > 1, 'bank_identity_verified' => false];
    }

    public function forLines(array $e, BankAccount $account, array $lines, string $cutoff): array
    {
        app(BankReconciliation::class)->account($account->id, $e);
        $index = $this->index($e, $cutoff); $journals = []; $payments = [];
        foreach ($e['objects']['JournalEntries'] ?? [] as $je) { $journals[(string) $je['JdtNum']] = $je; }
        foreach (['IncomingPayments' => 'ttReceipt', 'VendorPayments' => 'ttVendorPayment'] as $family => $type) {
            foreach ($e['objects'][$family] ?? [] as $doc) { $payments[$type.':'.(string) $doc['DocEntry']][] = [$family, $doc]; }
        }
        $out = [];
        foreach ($lines as $key => $line) {
            $je = $journals[$line['journal_key']] ?? [];
            $linked = $payments[($je['OriginalJournal'] ?? '').':'.(string) ($je['Original'] ?? '')] ?? [];
            $out[$key] = count($linked) > 1 ? $this->empty('PAYMENT_JOURNAL_IDENTITY_AMBIGUOUS')
                : $this->journal($je, $linked[0][1] ?? null, $linked[0][0] ?? null, $index, $cutoff);
        }
        return $out;
    }

    public function label(array $evidence): string
    {
        if (($evidence['reason'] ?? null) === 'PAYMENT_TO_GL_ACCOUNT') { return 'Akun GL · '.($evidence['account_code'] ?? 'Belum tersedia'); }
        $type = match ($evidence['type'] ?? null) { 'customer' => 'Customer', 'vendor' => 'Vendor', default => 'Pihak SAP' };
        if (empty($evidence['code'])) { return ($evidence['status'] ?? null) === 'ambiguous' ? 'Beberapa mitra bisnis · perlu review' : 'Mitra bisnis belum terbukti'; }
        return $type.' · '.($evidence['name'] ?? $evidence['code']).(!empty($evidence['name']) ? ' ('.$evidence['code'].')' : '');
    }

    private function empty(string $reason): array
    {
        return ['code' => null, 'name' => null, 'type' => $reason === 'PAYMENT_TO_GL_ACCOUNT' ? 'account' : 'unknown', 'origin' => null,
            'status' => in_array($reason, ['MULTIPLE_JOURNAL_BUSINESS_PARTNERS', 'PAYMENT_JOURNAL_IDENTITY_AMBIGUOUS'], true) ? 'ambiguous' : 'unproven',
            'reason' => $reason, 'name_conflict' => false, 'type_conflict' => false, 'bank_identity_verified' => false];
    }

    private function inPeriod(array $doc, string $cutoff): bool
    {
        $date = substr($doc['DocDate'] ?? '', 0, 10);
        $parsed = \DateTimeImmutable::createFromFormat('!Y-m-d', $date);
        return $parsed && $parsed->format('Y-m-d') === $date && $date <= $cutoff;
    }

    private function text(mixed $value): ?string
    {
        return is_string($value) && trim($value) !== '' ? trim($value) : null;
    }
}
