<?php
namespace App\Services\Reconciliation;

use DomainException;

/** Original SAP PaymentInvoices allocation: standard posting date; explicit link dates retain cut-off. */
class ArApplicationDates
{
    public function date(array $line, array $payment, ?array $invoice = null): string
    {
        $posting = $this->iso($payment['DocDate'] ?? null);
        $date = $this->iso($line['LinkDate'] ?? $payment['DocDate'] ?? null);
        if ($date < $posting || ($invoice && $date < $this->iso($invoice['DocDate'] ?? null))) {
            throw new DomainException('PAYMENT_LINK_DATE_CONFLICT');
        }
        return $date;
    }

    private function iso(mixed $value): string
    {
        $s = is_string($value) ? substr($value, 0, 10) : '';
        $date = \DateTimeImmutable::createFromFormat('!Y-m-d', $s);
        if (!$date || $date->format('Y-m-d') !== $s) {
            throw new DomainException('SETTLEMENT_DATE_UNPROVEN');
        }
        return $s;
    }
}
