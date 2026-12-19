<?php

namespace App\Services\Reconciliation;

use App\Support\Decimal as D;
use DomainException;

/** Prove the cash and withholding components of a domestic SAP supplier payment. */
class ApPaymentWithholding
{
    public const UNPROVEN = 'PAYMENT_WITHHOLDING_UNPROVEN';

    public function proofs(array $payments, array $invoices, array $paymentJournals, string $currency, string $local, string $cutoff): array
    {
        $invoices = array_column($invoices, null, 'DocEntry');
        $proofs = [];
        $invoiceTax = [];
        foreach ($payments as $payment) {
            if (($payment['DocCurrency'] ?? null) !== $currency
                || substr($payment['DocDate'] ?? '', 0, 10) > $cutoff
                || ! $this->hasWithholding($payment, $invoices)) {
                continue;
            }

            $id = (string) $payment['DocEntry'];
            $proofs[$id] = null;
            try {
                $lines = $this->payment($payment, $invoices, $paymentJournals['ttVendorPayment:'.$id] ?? [], $currency, $local, $cutoff);
                $proofs[$id] = $lines;
                foreach ($lines as $line) {
                    $target = $line['invoice'];
                    $invoiceTax[$target] = D::add($invoiceTax[$target] ?? '0', $line['withholding_amount']);
                }
            } catch (DomainException) {
                // Keep this payment closed to allocation when any part of its proof is missing.
            }
        }

        foreach ($proofs as $id => $lines) {
            foreach ($lines ?? [] as $line) {
                $target = $line['invoice'];
                if (D::cmp($invoiceTax[$target], $line['invoice_withholding']) !== 0) {
                    $proofs[$id] = null;
                    break;
                }
            }
        }

        return $proofs;
    }

    private function hasWithholding(array $payment, array $invoices): bool
    {
        foreach ($payment['PaymentInvoices'] ?? [] as $line) {
            $invoice = $invoices[(string) ($line['DocEntry'] ?? '')] ?? [];
            foreach ([$line['WitholdingTaxApplied'] ?? '0', $invoice['WTApplied'] ?? '0'] as $amount) {
                try {
                    if (D::cmp(D::of($amount, 'sap'), '0') !== 0) {
                        return true;
                    }
                } catch (DomainException) {
                    return true;
                }
            }
        }

        return false;
    }

    private function payment(array $payment, array $invoices, array $journals, string $currency, string $local, string $cutoff): array
    {
        $partner = $payment['CardCode'] ?? '';
        if ($currency !== $local || $partner === '' || ($payment['DocType'] ?? null) !== 'rSupplier'
            || ($payment['Cancelled'] ?? null) !== 'tNO' || ($payment['PaymentAccounts'] ?? null) !== []
            || count($journals) !== 1) {
            throw new DomainException(self::UNPROVEN);
        }

        $journal = $journals[0];
        if (empty($journal['JdtNum']) || substr($journal['ReferenceDate'] ?? '', 0, 10) !== substr($payment['DocDate'] ?? '', 0, 10)
            || ($journal['UseAutoStorno'] ?? null) !== 'tNO' || ! array_key_exists('StornoDate', $journal)
            || ! empty($journal['StornoDate'])) {
            throw new DomainException(self::UNPROVEN);
        }

        $lines = $controls = $seen = [];
        $cash = $withholding = '0.0000';
        $dates = app(ArApplicationDates::class);
        foreach ($payment['PaymentInvoices'] ?? [] as $position => $source) {
            $key = (string) ($source['DocEntry'] ?? '');
            $invoice = $invoices[$key] ?? [];
            $control = $invoice['ControlAccount'] ?? '';
            $identity = $key.':'.(string) ($source['InstallmentId'] ?? 0);
            if (! in_array((string) ($source['InvoiceType'] ?? ''), ['18', 'it_PurchaseInvoice'], true)
                || $control === '' || ($invoice['CardCode'] ?? null) !== $partner
                || ($invoice['DocCurrency'] ?? null) !== $currency || ($invoice['Cancelled'] ?? null) !== 'tNO'
                || app(DocumentSourceFacts::class)->excluded($invoice) || isset($seen[$identity])
                || D::cmp(D::of($source['DiscountPercent'] ?? null, 'sap'), '0') !== 0
                || D::cmp(D::of($source['TotalDiscount'] ?? null, 'sap'), '0') !== 0) {
                throw new DomainException(self::UNPROVEN);
            }
            $date = $dates->date($source, $payment, $invoice);
            if ($date > $cutoff) {
                throw new DomainException(self::UNPROVEN);
            }
            $net = D::of($source['SumApplied'] ?? null, 'sap', false);
            $tax = D::of($source['WitholdingTaxApplied'] ?? null, 'sap', false);
            $gross = D::add($net, $tax);
            if (D::cmp($gross, '0') <= 0) {
                throw new DomainException(self::UNPROVEN);
            }
            $seen[$identity] = true;
            $cash = D::add($cash, $net);
            $withholding = D::add($withholding, $tax);
            $controls[$control] = D::add($controls[$control] ?? '0', $gross);
            $lines[$position] = [
                'invoice' => $key,
                'invoice_withholding' => D::of($invoice['WTApplied'] ?? null, 'sap', false),
                'amount' => $gross,
                'date' => $date,
                'cash_amount' => $net,
                'withholding_amount' => $tax,
            ];
        }

        $nativeCash = app(PaymentInstruments::class)->total($payment, $currency, $local);
        $cashAccounts = [];
        foreach (['CashSum' => 'CashAccount', 'TransferSum' => 'TransferAccount'] as $field => $accountField) {
            $amount = D::of($payment[$field] ?? null, 'sap', false);
            if (D::cmp($amount, '0') === 0) {
                continue;
            }
            $account = $payment[$accountField] ?? '';
            if ($account === '' || isset($controls[$account])) {
                throw new DomainException(self::UNPROVEN);
            }
            $cashAccounts[$account] = D::add($cashAccounts[$account] ?? '0', $amount);
        }
        if ($nativeCash === null || ! $cashAccounts || D::cmp($cash, $nativeCash) !== 0
            || D::cmp($cash, D::sum($cashAccounts)) !== 0) {
            throw new DomainException(self::UNPROVEN);
        }
        $this->journal($journal, $partner, $controls, $cashAccounts, $withholding);

        return $lines;
    }

    private function journal(array $journal, string $partner, array $controls, array $cashAccounts, string $withholding): void
    {
        $taxCredit = '0.0000';
        $seen = [];
        foreach ($journal['JournalEntryLines'] ?? [] as $line) {
            $account = $line['AccountCode'] ?? '';
            $lineId = $line['Line_ID'] ?? null;
            if ($account === '' || $lineId === null || isset($seen[$lineId])) {
                throw new DomainException(self::UNPROVEN);
            }
            $seen[$lineId] = true;
            $debit = D::of($line['Debit'] ?? null, 'sap', false);
            $credit = D::of($line['Credit'] ?? null, 'sap', false);
            if (D::cmp($debit, '0') === 0 && D::cmp($credit, '0') === 0) {
                continue;
            }
            if (($line['ShortName'] ?? null) === $partner && isset($controls[$account]) && D::cmp($credit, '0') === 0) {
                $controls[$account] = D::sub($controls[$account], $debit);
            } elseif (($line['ShortName'] ?? null) === $partner || isset($controls[$account]) || D::cmp($debit, '0') !== 0) {
                throw new DomainException(self::UNPROVEN);
            } elseif (isset($cashAccounts[$account])) {
                $cashAccounts[$account] = D::sub($cashAccounts[$account], $credit);
            } else {
                $taxCredit = D::add($taxCredit, $credit);
            }
        }
        foreach ([...array_values($controls), ...array_values($cashAccounts), D::sub($withholding, $taxCredit)] as $remaining) {
            if (D::cmp($remaining, '0') !== 0) {
                throw new DomainException(self::UNPROVEN);
            }
        }
    }
}
