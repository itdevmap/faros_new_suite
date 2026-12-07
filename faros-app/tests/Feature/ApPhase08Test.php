<?php

namespace Tests\Feature;

use App\Models\ApSettlement;
use App\Services\Reconciliation\ApReconciliation;
use App\Services\Reconciliation\ReconciliationWorkflow;
use DomainException;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\Support\ApFixture;
use Tests\Support\ReconciliationFixture;
use Tests\TestCase;

class ApPhase08Test extends TestCase
{
    use ApFixture,DatabaseTransactions,ReconciliationFixture;

    protected function setUp(): void
    {
        parent::setUp();
        $this->financeFixture();
    }

    private function analyze(array $o, string $cutoff = '2026-11-02', string $currency = 'IDR'): array
    {
        $this->sap = $this->snapshot($o);

        return app(ApReconciliation::class)->prepare($this->sap->id, $cutoff, $currency, 'AP_GL');
    }

    public function test_drawn_downpayment_net_total_is_quarantined_without_hiding_normal_overapplication(): void
    {
        $o=$this->apObjects();
        $o['PurchaseInvoices'][0]['DocTotal']='0';
        $o['PurchaseInvoices'][0]['DownPaymentsToDraw']=[['DocEntry'=>900,'AmountToDraw'=>'300000']];
        $result=$this->analyze($o);
        $row=$result['rows'][0];
        $this->assertNull($row['document_total']);$this->assertNull($row['open_amount']);$this->assertNull($result['summary']['residual_upper_bound']);
        $this->assertSame('0.0000',$row['source_document_net_total']);
        $this->assertContains('SETTLEMENT_DOWNPAYMENT_CONTRACT_UNVERIFIED',$row['reasons']);
        $this->assertSame('needs_evidence',$result['result']);
    }

    public function test_vendor_application_settles_with_reverse_control_direction_and_zero_gl(): void
    {
        $r = $this->analyze($this->apObjects());
        $this->assertSame('settled_evidenced', $r['rows'][0]['status']);
        $this->assertSame('300000.0000', $r['rows'][0]['known_applied']);
        $this->assertSame('0.0000', $r['summary']['open_amount']);
        $this->assertSame('balanced', $r['gl']['status']);
        $this->assertSame('1_30', $r['rows'][0]['aging_bucket']);
    }

    public function test_exact_open_partial_and_unlinked_debit_capacity_are_distinct(): void
    {
        $r = $this->analyze($this->partialAp($this->apObjects()));
        $this->assertSame('partially_settled', $r['rows'][0]['status']);
        $this->assertSame('200000.0000', $r['rows'][0]['open_amount']);
        $r = $this->analyze($this->unresolvedAp($this->apObjects()));
        $this->assertSame('partial_evidence', $r['rows'][0]['status']);
        $this->assertNull($r['rows'][0]['open_amount']);
        $this->assertNull($r['gl']['difference']);
    }

    public function test_absent_sap_application_never_becomes_paid_from_current_invoice_status(): void
    {
        $o = $this->apObjects();
        $o['VendorPayments'] = [];
        array_splice($o['JournalEntries'], 2, 1);
        $this->sap = $this->snapshot($o);
        $r = app(ApReconciliation::class)->prepare($this->sap->id, '2026-11-02', 'IDR', 'AP_GL');
        $this->assertSame('open_evidenced', $r['rows'][0]['status']);
        $this->assertSame('300000.0000', $r['rows'][0]['open_amount']);
        $this->assertSame('0.0000', $r['rows'][0]['known_applied']);
    }

    public function test_credit_and_automatic_ir_do_not_double_count_outgoing_payment(): void
    {
        $o = $this->creditAp($this->partialAp($this->apObjects()));
        $o['InternalReconciliations'] = [$this->apIr(1), $this->apIr(2, '200000', '19', 300, 300, 0)];
        $r = $this->analyze($o);
        $this->assertSame('300000.0000', $r['summary']['known_applied']);
        $this->assertSame('settled_evidenced', $r['rows'][0]['status']);
        $this->assertCount(2, $r['rows'][0]['applications']);
    }

    public function test_future_link_current_paid_status_cancellation_and_wrong_bp_fail_closed(): void
    {
        $o = $this->apObjects();
        $r = $this->analyze($o, '2026-11-01');
        $this->assertSame('300000.0000', $r['rows'][0]['open_amount']);
        $this->assertSame('0.0000', $r['rows'][0]['known_applied']);
        foreach (['cancel', 'bp', 'discount', 'withholding'] as $kind) {
            $o = $this->apObjects();
            if ($kind === 'cancel') {
                $o['VendorPayments'][0]['Cancelled'] = 'tYES';
            }if ($kind === 'bp') {
                $o['VendorPayments'][0]['CardCode'] = 'OTHER_VENDOR';
            }if ($kind === 'discount') {
                $o['VendorPayments'][0]['PaymentInvoices'][0]['TotalDiscount'] = '1';
            }if ($kind === 'withholding') {
                $o['PurchaseInvoices'][0]['WTApplied'] = '1';
            }$r = $this->analyze($o);
            $this->assertNull($r['rows'][0]['open_amount']);
            $this->assertNotSame('settled_evidenced', $r['rows'][0]['status']);
        }
    }

    public function test_duplicate_and_overapplied_ap_sources_are_rejected(): void
    {
        $o = $this->apObjects();
        $line = $o['VendorPayments'][0]['PaymentInvoices'][0];
        $line['LineNum'] = 1;
        $o['VendorPayments'][0]['PaymentInvoices'][] = $line;
        try {
            $this->analyze($o);
            $this->fail();
        } catch (DomainException $e) {
            $this->assertSame('SETTLEMENT_DUPLICATE_APPLICATION', $e->getMessage());
        }$this->expectExceptionMessage('SETTLEMENT_OVERAPPLIED');
        $this->analyze($this->creditAp($this->apObjects()));
    }

    public function test_foreign_currency_ap_uses_fc_not_local_money(): void
    {
        $o = $this->apObjects();
        $o['ChartOfAccounts'][2]['Currency'] = 'USD';
        $o['PurchaseInvoices'][0]['DocCurrency'] = 'USD';
        $o['PurchaseInvoices'][0]['DocTotalFc'] = '20.25';
        $o['VendorPayments'][0]['DocCurrency'] = 'USD';
        $o['VendorPayments'][0]['PaymentInvoices'][0]['AppliedFC'] = '20.25';
        $o['VendorPayments'][0] += ['CashSumFC' => '20.25', 'TransferSumFC' => '0', 'CheckSumFC' => '0', 'CreditSumFC' => '0'];
        foreach ($o['JournalEntries'] as &$je) {
            foreach ($je['JournalEntryLines'] as &$line) {
                if (($line['AccountCode'] ?? null) === 'AP_GL') {
                    $line['FCCurrency'] = 'USD';
                    $line['FCDebit'] = $line['Debit'] === '0' ? '0' : '20.25';
                    $line['FCCredit'] = $line['Credit'] === '0' ? '0' : '20.25';
                }
            }
        }unset($je,$line);
        $r = $this->analyze($o, currency: 'USD');
        $this->assertSame('20.2500', $r['rows'][0]['known_applied']);
        $this->assertSame('0.0000', $r['rows'][0]['open_amount']);
    }

    public function test_approved_partial_review_remains_unknown_and_result_is_immutable(): void
    {
        $this->sap = $this->snapshot($this->unresolvedAp($this->apObjects()));
        $c = app(ReconciliationWorkflow::class)->createDocument($this->maker, 'ap', $this->apInput());
        $s = $this->approvedCase($c);
        $row = ApSettlement::where('reconciliation_snapshot_id', $s->id)->sole();
        $this->assertNull($row->open_amount);
        $this->assertSame('partial_evidence', $row->status);
        $this->assertSame('needs_evidence', $s->payload['result']);
        try {
            DB::table('ap_settlements')->where('id', $row->id)->update(['status' => 'paid', 'open_amount' => '0']);
            $this->fail();
        } catch (QueryException $e) {
            $this->assertSame('45000', $e->errorInfo[0]);
        }
    }
}
