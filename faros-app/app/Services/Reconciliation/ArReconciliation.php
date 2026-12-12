<?php

namespace App\Services\Reconciliation;

use App\Models\ArSettlement;
use App\Support\Decimal as D;
use DomainException;

class ArReconciliation extends DocumentSettlement
{
    protected function validatePaymentTotal(array $payment, string $sum, ?string $capacity): void
    {
        if(in_array($payment['DocType']??null,['rAccount','rSupplier'],true)&&!empty($payment['PaymentInvoices']))throw new \DomainException('PAYMENT_DOC_TYPE_CONFLICT');
        if(($payment['Cancelled']??null)!=='tNO') return;
        if ($capacity !== null && D::cmp($sum, $capacity) > 0) {
            throw new DomainException('SETTLEMENT_PAYMENT_CAPACITY');
        }
    }

    /** A receipt's bank charge can clear AR only when the native receipt and journal agree. */
    public function paymentAllocationCapacity(array $payment, ?string $cash, string $currency, string $lc, array $journals): ?string
    {
        $bank = $payment['TransferAccount'] ?? null;
        $customer = $payment['CardCode'] ?? null;
        if ($cash === null || D::cmp($cash, '0') <= 0 || !$bank || !$customer
            || ($payment['Cancelled'] ?? null) !== 'tNO' || ($payment['DocType'] ?? null) !== 'rCustomer'
            || ($payment['PaymentAccounts'] ?? null) !== [] || count($journals) !== 1) {
            return $cash;
        }
        $journal = $journals[0];
        if (($journal['OriginalJournal'] ?? null) !== 'ttReceipt'
            || (string) ($journal['Original'] ?? '') !== (string) $payment['DocEntry']
            || substr($journal['ReferenceDate'] ?? '', 0, 10) !== substr($payment['DocDate'], 0, 10)
            || ($journal['UseAutoStorno'] ?? null) !== 'tNO' || !array_key_exists('StornoDate', $journal) || !empty($journal['StornoDate'])) {
            return $cash;
        }

        try {
            $charge = D::of($payment[$currency === $lc ? 'BankChargeAmount' : 'BankChargeAmountInFC'] ?? null, 'sap', false);
            $transfer = D::of($payment[$currency === $lc ? 'TransferSum' : 'TransferSumFC'] ?? null, 'sap', false);
            if (D::cmp($charge, '0') <= 0 || D::cmp($transfer, $cash) !== 0) {
                return $cash;
            }
            $gross = D::add($cash, $charge);
            $allocated = '0.0000';
            foreach ($payment['PaymentInvoices'] ?? [] as $line) {
                if (!in_array((string) ($line['InvoiceType'] ?? ''), ['13', 'it_Invoice'], true)) {
                    return $cash;
                }
                $allocated = D::add($allocated, D::of($line[$currency === $lc ? 'SumApplied' : 'AppliedFC'] ?? null, 'sap', false));
            }
            if (D::cmp($allocated, $gross) !== 0) {
                return $cash;
            }

            $bankDebit = $feeDebit = $customerCredit = '0.0000';
            $feeLines = 0;
            foreach ($journal['JournalEntryLines'] ?? [] as $line) {
                $account = $line['AccountCode'] ?? null;
                $partner = $line['ShortName'] ?? null;
                $signed = $this->lineSigned($line, $currency, $lc);
                if (D::cmp($signed, '0') === 0) {
                    continue;
                }
                if ($partner === $customer && $account && $account !== $bank && D::cmp($signed, '0') < 0) {
                    $customerCredit = D::sub($customerCredit, $signed);
                } elseif ($account && $partner === $account && D::cmp($signed, '0') > 0) {
                    if ($account === $bank) {
                        $bankDebit = D::add($bankDebit, $signed);
                    } else {
                        $feeDebit = D::add($feeDebit, $signed);
                        $feeLines++;
                    }
                } else {
                    return $cash;
                }
            }
            if ($feeLines === 1 && D::cmp($bankDebit, $cash) === 0 && D::cmp($feeDebit, $charge) === 0 && D::cmp($customerCredit, $gross) === 0) {
                return $gross;
            }
        } catch (DomainException) {
            return $cash;
        }

        return $cash;
    }

    protected function paymentCapacityInScope(array $line, array $invoices): bool
    {
        return isset($invoices[(string) ($line['DocEntry'] ?? '')]);
    }
    protected function paymentLinkDate(array $line, array $payment, ?array $invoice = null): string
    {
        return app(ArApplicationDates::class)->date($line, $payment, $invoice);
    }

    protected function policy(): array
    {
        return ['module' => 'ar', 'invoices' => 'Invoices', 'payments' => 'IncomingPayments', 'credits' => 'CreditNotes', 'invoice_type' => '13', 'payment_type' => '24', 'credit_type' => '14', 'invoice_enum' => 'it_Invoice', 'invoice_journal' => 'ttARInvoice', 'payment_journal' => 'ttReceipt', 'credit_journal' => 'ttARCredItnote', 'direction' => 1, 'advances' => 'DownPayments', 'advance_types' => ['203', 'it_DownPayment'], 'advance_journals' => ['ttDownPayment', 'ttARDownPayment', '203'], 'partner_type' => 'rCustomer', 'model' => ArSettlement::class];
    }
}
