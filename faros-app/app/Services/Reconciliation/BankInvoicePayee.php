<?php

namespace App\Services\Reconciliation;

use App\Models\BankTransaction;
use App\Support\Decimal as D;
use DomainException;
use Illuminate\Support\Str;

/** Prove a Cash supplier's actual beneficiary without retaining SAP account details. */
class BankInvoicePayee
{
    public function project(array $invoice): ?array
    {
        $comments = $invoice['Comments'] ?? null;
        if (($invoice['DocType'] ?? null) !== 'dDocument_Service' || ! $this->cashSupplier($invoice)
            || ! is_string($comments) || strlen($comments) > 4096) {
            return null;
        }
        // Require the explicit destination of a bank transfer, not any name in the notes.
        $pattern = '/\b(?:ditransfer|transfer)\s+ke\s+(?:rekening|rek\.?)\s+[^\r\n;]{0,90}?\b(?:atas\s+nama|a\.?\s*n\.?)\s+([\p{L}][\p{L}\h\x{2019}\x{27}-]{2,75})(?=\h*(?:[.,;\r\n]|$))/iu';
        if (preg_match_all($pattern, $comments, $matches) !== 1) {
            return null;
        }
        $name = $this->normalize($matches[1][0]);
        $count = count(explode(' ', $name));
        if ($count < 2 || $count > 7 || strlen(str_replace(' ', '', $name)) < 8) {
            return null;
        }

        // Some e-banking narratives cut the final one or two letters of the
        // beneficiary. Keep complete keyed digests of these bounded source
        // spellings; never export the invoice note, account or plaintext name.
        $tokens = explode(' ', $name);
        $last = array_pop($tokens);
        $truncated = [];
        for ($missing = 1; $missing <= 2 && strlen($last) - $missing >= 5; $missing++) {
            $truncated[] = $this->hash(implode(' ', [...$tokens, substr($last, 0, -$missing)]));
        }

        return ['name_hash' => $this->hash($name), 'tokens' => $count, 'truncated_name_hashes' => $truncated];
    }

    public function forPayment(array $line, array $payment, array $invoices, string $bankGl): ?array
    {
        $links = $payment['PaymentInvoices'] ?? [];
        if (! $line['relationship_proven'] || $line['document_type'] !== 'VendorPayments'
            || ($payment['DocType'] ?? null) !== 'rSupplier' || ($payment['TransferAccount'] ?? null) !== $bankGl
            || ! $this->cashSupplier($payment) || count($links) !== 1) {
            return null;
        }
        $link = reset($links);
        $matches = $invoices[(string) ($link['DocEntry'] ?? '')] ?? [];
        $invoice = count($matches) === 1 ? $matches[0] : null;
        if (! in_array((string) ($link['InvoiceType'] ?? ''), ['18', 'it_PurchaseInvoice'], true)
            || ! isset($invoice['bank_payee'], $invoice['CardCode'], $payment['CardCode'])
            || $invoice['CardCode'] !== $payment['CardCode'] || ($invoice['DocCurrency'] ?? null) !== $line['currency']
            || app(DocumentSourceFacts::class)->cancellation($invoice) !== 'ACTIVE') {
            return null;
        }
        $local = $line['amount_basis'] === 'local';
        try {
            $date = app(ArApplicationDates::class)->date($link, $payment, $invoice);
            $allocated = D::of($link[$local ? 'SumApplied' : 'AppliedFC'] ?? null, 'sap', false);
            $total = D::of($invoice[$local ? 'DocTotal' : 'DocTotalFc'] ?? null, 'sap', false);
        } catch (DomainException) {
            return null;
        }
        if ($date !== $line['date'] || D::cmp($allocated, $line['amount']) !== 0 || D::cmp($allocated, $total) !== 0) {
            return null;
        }

        return $invoice['bank_payee'] + ['invoice_entry' => $invoice['DocEntry'], 'invoice_number' => $invoice['DocNum'] ?? null];
    }

    public function matches(BankTransaction $transaction, array $line, ?array $resolution): bool
    {
        return $this->method($transaction, $line, $resolution) !== null;
    }

    public function method(BankTransaction $transaction, array $line, ?array $resolution): ?string
    {
        $payee = $line['invoice_payee'] ?? null;
        if (! $payee || $transaction->transaction_date !== $line['date'] || ($resolution['status'] ?? null) === 'ambiguous'
            || ! is_string($transaction->description) || strlen($transaction->description) > 2000) {
            return null;
        }
        $tokens = explode(' ', $this->normalize($transaction->description));
        $name = implode(' ', array_slice($tokens, -$payee['tokens']));

        if (count($tokens) < $payee['tokens']) {
            return null;
        }
        $hash = $this->hash($name);
        if (hash_equals($payee['name_hash'], $hash)) {
            return 'sap_invoice_payee';
        }
        // Accept bounded truncation only for this known transfer narrative.
        // Amount, date, namespace, capacity and candidate uniqueness remain
        // independent mandatory checks in the graph and assignment engine.
        if (! preg_match('/^TRSF E BANKING DB\b/', $this->normalize($transaction->description))) {
            return null;
        }
        foreach ($payee['truncated_name_hashes'] ?? [] as $truncated) {
            if (hash_equals($truncated, $hash)) {
                return 'sap_invoice_payee_truncated';
            }
        }

        return null;
    }

    private function cashSupplier(array $document): bool
    {
        return $this->normalize((string) ($document['CardName'] ?? '')) === 'CASH';
    }

    private function normalize(string $text): string
    {
        return trim(preg_replace('/[^A-Z0-9]+/', ' ', strtoupper(Str::ascii($text))));
    }

    private function hash(string $name): string
    {
        return hash_hmac('sha256', 'faros-bank-payee:'.$name, config('intake.account_hash_key'));
    }
}
