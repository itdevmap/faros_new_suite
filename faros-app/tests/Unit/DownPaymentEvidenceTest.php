<?php

namespace Tests\Unit;

use App\Services\Reconciliation\DownPaymentEvidence;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class DownPaymentEvidenceTest extends TestCase
{
    public static function domains(): array
    {
        return [['Invoices', 'DownPayments'], ['PurchaseInvoices', 'PurchaseDownPayments']];
    }

    #[DataProvider('domains')]
    public function test_gross_draw_stays_separate_from_native_paid_and_ignores_other_currency_amounts(string $invoice, string $advance): void
    {
        $data = $this->source($invoice, $advance);
        $row = (new DownPaymentEvidence)->byInvoice($data, $invoice, 'USD', 'IDR', '2026-10-02')['8'][0];
        self::assertSame('request', $row['type']);
        self::assertSame('100.0000', $row['total']);
        self::assertSame('60.0000', $row['paid_at_capture']);
        self::assertSame('35.0000', $row['drawn_on_invoice']);
        self::assertArrayNotHasKey('cash_movement', $row);
        self::assertSame([], (new DownPaymentEvidence)->byInvoice($data, $invoice, 'USD', 'IDR', '2026-10-01'));
    }

    #[DataProvider('domains')]
    public function test_duplicate_consumption_missing_gross_and_canceled_advance_stay_unknown(string $invoice, string $advance): void
    {
        $service = new DownPaymentEvidence;
        $data = $this->source($invoice, $advance);
        $data[$invoice][] = array_replace($data[$invoice][0], ['DocEntry' => 9]);
        $result = $service->byInvoice($data, $invoice, 'USD', 'IDR', '2026-10-03');
        self::assertNull($result['8'][0]['drawn_on_invoice']);
        self::assertNull($result['9'][0]['drawn_on_invoice']);

        unset($data[$invoice][0]['DownPaymentsToDraw'][0]['GrossAmountToDrawFC']);
        $row = $service->byInvoice($data, $invoice, 'USD', 'IDR', '2026-10-03')['8'][0];
        self::assertNull($row['drawn_on_invoice']);
        $data[$advance][0]['Cancelled'] = 'tYES';
        $row = $service->byInvoice($data, $invoice, 'USD', 'IDR', '2026-10-03')['8'][0];
        self::assertTrue($row['canceled']);
        self::assertNull($row['paid_at_capture']);
    }

    private function source(string $invoice, string $advance): array
    {
        $partner = ['DocCurrency' => 'USD', 'CardCode' => 'QA', 'Cancelled' => 'tNO'];

        return [
            $invoice => [$partner + ['DocEntry' => 8, 'DocDate' => '2026-10-02', 'DownPaymentsToDraw' => [[
                'DocEntry' => 1, 'AmountToDrawFC' => '30', 'GrossAmountToDrawFC' => '35', 'GrossAmountToDraw' => '525000',
            ]]]],
            $advance => [$partner + ['DocEntry' => 1, 'DocNum' => 4321, 'DocDate' => '2026-10-01', 'DownPaymentType' => 'dptRequest',
                'DocTotalFc' => '100', 'PaidToDateFC' => '60', 'DocTotal' => '1500000', 'PaidToDate' => '900000']],
        ];
    }
}
