<?php

namespace App\Support;

/** Presentation only. Inputs must come from the caller's authorized, verified evidence. */
class SapDocumentNumbers
{
    public static function value(mixed $number): ?string
    {
        return (is_string($number) || is_int($number)) && trim((string) $number) !== ''
            ? trim((string) $number) : null;
    }

    public static function label(mixed $number): string
    {
        return self::value($number) ?? 'DocNum belum tersedia';
    }

    public static function reference(mixed $number): string
    {
        $number = self::label($number);

        return $number === 'DocNum belum tersedia' ? $number : 'DocNum '.$number;
    }

    public static function objects(array $objects): array
    {
        $numbers = [];
        foreach ($objects as $family => $documents) {
            foreach ($documents as $document) {
                if (isset($document['DocEntry']) && ($number = self::value($document['DocNum'] ?? null)) !== null) {
                    $numbers[$family][(string) $document['DocEntry']] = $number;
                }
            }
        }

        return $numbers;
    }

    public static function catalog(array $documents): array
    {
        $numbers = [];
        foreach ($documents as $document) {
            if (isset($document['family'], $document['source_key']) && ($number = self::value($document['doc_num'] ?? null)) !== null) {
                $numbers[$document['family']][(string) $document['source_key']] = $number;
            }
        }

        return $numbers;
    }

    public static function invoiceFamily(mixed $type): ?string
    {
        return match ((string) $type) {
            '13', 'it_Invoice' => 'Invoices',
            '18', 'it_PurchaseInvoice' => 'PurchaseInvoices',
            '14', 'it_CredItnote', 'it_CreditNote' => 'CreditNotes',
            '19', 'it_PurchaseCreditNote' => 'PurchaseCreditNotes',
            '203', 'it_DownPayment' => 'DownPayments',
            '204', 'it_PurchaseDownPayment' => 'PurchaseDownPayments',
            default => null,
        };
    }

    public static function paymentLink(array $numbers, array $link): string
    {
        $family = self::invoiceFamily($link['InvoiceType'] ?? null);

        return self::label($link['DocNum'] ?? ($family ? ($numbers[$family][(string) ($link['DocEntry'] ?? '')] ?? null) : null));
    }

    public static function related(array $payload, ?string $family, mixed $key): string
    {
        if ($family === null || $key === null) {
            return self::label(null);
        }
        if (isset($payload['display_doc_nums'][$family][(string) $key])) {
            return self::label($payload['display_doc_nums'][$family][(string) $key]);
        }
        if (($payload['family'] ?? null) === $family && (string) ($payload['source_key'] ?? '') === (string) $key) {
            return self::label($payload['doc_num'] ?? null);
        }
        foreach ($payload['source_links'] ?? [] as $link) {
            if (($link['family'] ?? null) === $family && (string) ($link['source_key'] ?? '') === (string) $key
                && ($number = self::value($link['doc_num'] ?? null)) !== null) {
                return $number;
            }
        }

        return self::label(null);
    }

    public static function applicationFamily(string $module, string $kind): ?string
    {
        return match ($kind) {
            'payment' => $module === 'ar' ? 'IncomingPayments' : 'VendorPayments',
            'credit' => $module === 'ar' ? 'CreditNotes' : 'PurchaseCreditNotes',
            'down_payment' => $module === 'ar' ? 'DownPayments' : 'PurchaseDownPayments',
            default => null,
        };
    }
}
