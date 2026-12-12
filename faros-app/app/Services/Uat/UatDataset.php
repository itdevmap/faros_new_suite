<?php

namespace App\Services\Uat;

use App\Models\FarosUatBatch;
use Carbon\CarbonImmutable;

final class UatDataset
{
    public const ACCOUNT = '0012345678';

    public function __construct(private FarosUatBatch $batch) {}

    public function statement(): string
    {
        $balance = 10000000;
        $rows = ['Date,Reference,Description,Debit,Credit,Balance'];
        foreach ($this->movements() as [$day, $reference, $amount]) {
            $balance += $amount;
            $rows[] = implode(',', [$this->day($day), $reference, 'UAT FAROS '.$reference,
                max(0, -$amount), max(0, $amount), $balance]);
        }

        return implode("\n", [
            '#Account: '.self::ACCOUNT, '#Currency: IDR',
            '#Period Start: '.$this->day(2), '#Period End: '.$this->batch->cutoff->toDateString(),
            '#Opening Balance: 10000000', '#Closing Balance: '.$balance, ...$rows,
        ])."\n";
    }

    public function objects(string $bankCode, bool $advance = false): array
    {
        $objects = array_fill_keys(['ChartOfAccounts', 'JournalEntries', 'Invoices', 'CreditNotes', 'DownPayments',
            'IncomingPayments', 'PurchaseInvoices', 'PurchaseCreditNotes', 'PurchaseDownPayments', 'VendorPayments'], []);
        foreach (['UAT_BANK', 'UAT_AR', 'UAT_AP', 'UAT_REVENUE', 'UAT_EXPENSE', 'UAT_CLEARING', 'UAT_ADVANCE'] as $index => $code) {
            $objects['ChartOfAccounts'][] = [
                'Code' => $code, 'FormatCode' => (string) (110101 + $index),
                'Name' => $code === 'UAT_BANK' ? $bankCode.' '.self::ACCOUNT : 'Synthetic '.$code,
                'ActiveAccount' => 'tYES', 'FrozenFor' => 'tNO', 'CashAccount' => $code === 'UAT_BANK' ? 'tYES' : 'tNO',
                'AcctCurrency' => 'IDR',
            ];
        }
        $objects['JournalEntries'][] = $this->journal(1, 1, 'ttJournalEntry', 'TEST-FAROS-OPEN', [
            $this->line('UAT_BANK', 10000000), $this->line('UAT_CLEARING', -10000000),
        ]);
        foreach ([
            [20, 'BANK-GL-ONLY', 93000], [21, 'BANK-AMOUNT', 102000], [22, 'BANK-DATE', 106000],
            [23, 'SAP-REF-DIFF', 108000], [24, 'BANK-DUP', 109000], [25, 'BANK-DUP', 109000],
            [26, 'SAP-EMPTY', 110000], [27, 'BANK-WRONG-BP', -112000],
        ] as [$id, $ref, $amount]) {
            $objects['JournalEntries'][] = $this->journal($id, $id === 22 ? 19 : 12, 'ttJournalEntry', 'TEST-FAROS-'.$ref, [
                $this->line('UAT_BANK', $amount), $this->line('UAT_CLEARING', -$amount, $id === 27 ? 'UAT_OTHER' : null),
            ]);
        }
        foreach (['AR' => 100, 'AP' => 500] as $side => $base) {
            $ar = $side === 'AR';
            $invoiceFamily = $ar ? 'Invoices' : 'PurchaseInvoices';
            $paymentFamily = $ar ? 'IncomingPayments' : 'VendorPayments';
            $sign = $ar ? 1 : -1;
            $control = 'UAT_'.$side;
            $counter = $ar ? 'UAT_REVENUE' : 'UAT_EXPENSE';
            $totals = [1 => 210000, 2 => 121000, 3 => 113000, 4 => 244000, 5 => 313000, 6 => 155000,
                7 => 161000, 8 => 173000, 9 => 181000, 10 => 191000, 11 => 191000];
            $applied = [1 => 210000, 2 => 121000, 3 => 113000, 4 => 244000, 5 => 143000, 6 => 52000];
            if ($advance) {
                $applied[10] = 191000;
            }
            foreach ($totals as $item => $baseAmount) {
                $amount = $baseAmount + ($ar ? 0 : 40000);
                $paid = isset($applied[$item]) ? $applied[$item] + (! $ar && in_array($item, [1, 2, 3, 4, 10], true) ? 40000 : 0) : 0;
                $bp = 'UAT_'.$side.'_'.match ($item) {
                    2, 3 => 'GROUP', 10, 11 => 'OPEN', default => (string) $item
                };
                $id = $base + $item;
                $invoice = $this->doc($id, 3, $bp, $amount, $paid) + [
                    'ControlAccount' => $control, 'DocDueDate' => $this->day(25), 'WTApplied' => '0',
                ];
                if (in_array($item, [7, 8], true)) {
                    $invoice['DownPaymentsToDraw'] = [['DocEntry' => $base + 70 + $item, 'GrossAmountToDraw' => '41000']];
                }
                $objects[$invoiceFamily][] = $invoice;
                $objects['JournalEntries'][] = $this->journal($id, 3, $ar ? 'ttARInvoice' : 'ttAPInvoice', 'TEST-FAROS-'.$side.'-INV-'.$item, [
                    $this->line($control, $sign * $amount, $bp), $this->line($counter, -$sign * $amount),
                ]);
                if (in_array($item, [6, 8], true)) {
                    $creditId = $base + 60 + $item;
                    $credit = $item === 6 ? 52000 : 33000;
                    $objects[$ar ? 'CreditNotes' : 'PurchaseCreditNotes'][] = $this->doc($creditId, 5, $bp, $credit, 0) + [
                        'ControlAccount' => $control, 'DocumentLines' => [['BaseType' => $ar ? 13 : 18, 'BaseEntry' => $id, 'BaseLine' => 0]],
                    ];
                    $objects['JournalEntries'][] = $this->journal($creditId, 5, $ar ? 'ttARCredItnote' : 'ttAPCreditNote', 'TEST-FAROS-'.$side.'-CM-'.$item, [
                        $this->line($control, -$sign * $credit, $bp), $this->line($counter, $sign * $credit),
                    ]);
                }
                if (in_array($item, [7, 8], true)) {
                    $dpId = $base + 70 + $item;
                    $objects[$ar ? 'DownPayments' : 'PurchaseDownPayments'][] = $this->doc($dpId, 2, $bp, 75000, 75000) + [
                        'DownPaymentType' => 'dptInvoice', 'ControlAccount' => $control, 'WTApplied' => '0',
                    ];
                    $objects['JournalEntries'][] = $this->journal($dpId, 2, $ar ? 'ttARDownPayment' : 'ttAPDownPayment', 'TEST-FAROS-'.$side.'-DP-'.$item, [
                        $this->line('UAT_ADVANCE', $sign * 75000, $bp), $this->line('UAT_CLEARING', -$sign * 75000),
                    ]);
                }
            }
            $payments = [
                [1, 8, 'ONE', [1 => $ar ? 210000 : 250000]],
                [2, 9, 'MULTI', [2 => $ar ? 121000 : 161000, 3 => $ar ? 113000 : 153000]],
                [3, 10, 'SPLIT1', [4 => $ar ? 126000 : 156000]],
                [4, 11, 'SPLIT2', [4 => $ar ? 118000 : 128000]],
                [5, 12, 'PARTIAL', [5 => $ar ? 143000 : 153000]],
            ];
            if ($advance) {
                $payments[] = [6, 16, 'NEW', [10 => $ar ? 191000 : 231000]];
            }
            foreach ($payments as [$number, $day, $label, $allocations]) {
                $paymentId = $base + 30 + $number;
                $invoice = $objects[$invoiceFamily][array_key_first($allocations) - 1];
                $bp = $invoice['CardCode'];
                $total = array_sum($allocations);
                $ref = 'TEST-FAROS-'.$side.'-'.$label;
                $payment = $this->doc($paymentId, $day, $bp, $total, 0) + [
                    'DocType' => $ar ? 'rCustomer' : 'rSupplier',
                    'CashSum' => '0', 'TransferSum' => (string) $total, 'CheckSum' => '0', 'CreditSum' => '0',
                    'TransferAccount' => 'UAT_BANK', 'TransferDate' => $this->day($day), 'TransferReference' => $ref,
                    'JournalRemarks' => $ref, 'PaymentInvoices' => [],
                ];
                foreach ($allocations as $item => $value) {
                    $payment['PaymentInvoices'][] = [
                        'DocEntry' => $base + $item, 'InvoiceType' => $ar ? 'it_Invoice' : 'it_PurchaseInvoice',
                        'SumApplied' => (string) $value, 'LineNum' => count($payment['PaymentInvoices']), 'InstallmentId' => 0,
                        'LinkDate' => $this->day($day), 'DiscountPercent' => '0', 'TotalDiscount' => '0',
                    ];
                }
                $objects[$paymentFamily][] = $payment;
                $objects['JournalEntries'][] = $this->journal($paymentId, $day, $ar ? 'ttReceipt' : 'ttVendorPayment', $ref, [
                    $this->line('UAT_BANK', $sign * $total), $this->line($control, -$sign * $total, $bp),
                ]);
            }
        }

        usort($objects['JournalEntries'], fn ($a, $b) => [$a['ReferenceDate'], $a['JdtNum']] <=> [$b['ReferenceDate'], $b['JdtNum']]);

        return $objects;
    }

    private function movements(): array
    {
        return [
            [8, 'TEST-FAROS-AR-ONE', 210000], [8, 'TEST-FAROS-AP-ONE', -250000],
            [9, 'TEST-FAROS-AR-MULTI', 234000], [9, 'TEST-FAROS-AP-MULTI', -314000],
            [10, 'TEST-FAROS-AR-SPLIT1', 126000], [10, 'TEST-FAROS-AP-SPLIT1', -156000],
            [11, 'TEST-FAROS-AR-SPLIT2', 118000], [11, 'TEST-FAROS-AP-SPLIT2', -128000],
            [12, 'TEST-FAROS-AR-PARTIAL', 143000], [12, 'TEST-FAROS-AP-PARTIAL', -153000],
            [12, 'TEST-FAROS-BANK-AMOUNT', 101000], [12, 'TEST-FAROS-BANK-DATE', 106000],
            [12, 'TEST-FAROS-BANK-REF-DIFF', 108000], [12, 'TEST-FAROS-BANK-DUP', 109000],
            [12, '', 110000], [12, 'TEST-FAROS-BANK-WRONG-BP', -112000],
            [16, 'TEST-FAROS-AR-NEW', 191000], [16, 'TEST-FAROS-AP-NEW', -231000],
            [17, 'TEST-FAROS-AR-NONE', 52000], [17, 'TEST-FAROS-AP-NONE', -57000],
            [18, 'TEST-FAROS-AR-OVER', 390000], [18, 'TEST-FAROS-AP-OVER', -420000],
        ];
    }

    private function doc(int $id, int $day, string $bp, int $total, int $paid): array
    {
        return [
            'DocEntry' => $id, 'DocNum' => 9000 + $id, 'TransNum' => $id, 'DocDate' => $this->day($day),
            'UpdateDate' => $this->batch->cutoff->toDateString(), 'DocCurrency' => 'IDR', 'CardCode' => $bp, 'CardName' => 'Synthetic '.$bp,
            'DocTotal' => (string) $total, 'PaidToDate' => (string) $paid,
            'Cancelled' => 'tNO', 'DocumentStatus' => $total === $paid ? 'bost_Close' : 'bost_Open',
        ];
    }

    private function journal(int $id, int $day, string $type, string $reference, array $lines): array
    {
        foreach ($lines as $index => &$line) {
            $line['Line_ID'] = $index;
        }
        unset($line);

        return ['JdtNum' => $id, 'Original' => $id, 'OriginalJournal' => $type, 'ReferenceDate' => $this->day($day),
            'Reference' => $reference, 'Reference2' => $reference, 'UseAutoStorno' => 'tNO', 'StornoDate' => null,
            'JournalEntryLines' => $lines];
    }

    private function line(string $code, int $signed, ?string $bp = null): array
    {
        return ['AccountCode' => $code, 'ShortName' => $bp ?? $code, 'Debit' => (string) max(0, $signed), 'Credit' => (string) max(0, -$signed)];
    }

    private function day(int $day): string
    {
        return CarbonImmutable::parse($this->batch->period_start)->day($day)->toDateString();
    }
}
