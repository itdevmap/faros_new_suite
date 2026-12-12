<?php

namespace Tests\Feature;

use App\Models\ArSettlement;
use App\Models\ReconciliationSnapshot;
use App\Services\AuditTrailService;
use App\Services\Reconciliation\ArReconciliation;
use App\Services\Reconciliation\ReconciliationWorkflow;
use App\Services\Reconciliation\SnapshotEvidence;
use DomainException;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\Support\ArFixture;
use Tests\Support\ReconciliationFixture;
use Tests\TestCase;

class ArPhase07Test extends TestCase
{
    use ArFixture,DatabaseTransactions,ReconciliationFixture;

    protected function setUp(): void
    {
        parent::setUp();
        $this->financeFixture();
    }

    private function analyze(array $o, string $cutoff = '2026-11-02', string $currency = 'IDR'): array
    {
        $this->sap = $this->snapshot($o);

        return app(ArReconciliation::class)->prepare($this->sap->id, $cutoff, $currency, 'AR_GL');
    }

    public function test_actual_payment_evidence_settles_and_ignores_current_paid_status_fields(): void
    {
        $r = $this->analyze($this->arObjects());
        $this->assertSame('settled_evidenced', $r['rows'][0]['status']);
        $this->assertSame('200000.0000', $r['summary']['known_applied']);
        $this->assertSame('0.0000', $r['rows'][0]['open_amount']);
        $this->assertSame('1_30', $r['rows'][0]['aging_bucket']);
        $this->assertSame('balanced', $r['gl']['status']);
        $this->assertSame('0.0000', $r['payments'][0]['unapplied']);
        $this->assertFalse($r['coverage']['internal_reconciliation_exhaustive']);
    }

    public function test_real_sap_account_currency_field_and_conflict_are_checked(): void
    {
        $o = $this->arObjects();
        foreach ($o['ChartOfAccounts'] as &$coa) {
            $coa['AcctCurrency'] = $coa['Currency'];
            unset($coa['Currency']);
        }
        unset($coa);
        $r = $this->analyze($o);
        $this->assertSame('settled_evidenced', $r['rows'][0]['status']);
        foreach ($o['ChartOfAccounts'] as &$coa) {
            $coa['Currency'] = 'USD';
        }
        unset($coa);
        $this->expectExceptionMessage('SETTLEMENT_CONTROL_CURRENCY');
        $this->analyze($o);
    }

    public function test_incomplete_real_evidence_preview_explains_next_step_without_claiming_completion(): void
    {
        $this->sap = $this->snapshot($this->unresolvedAr($this->arObjects()));
        $this->actingAs($this->maker)->post('/context/source', ['source_choice' => 'sap:'.$this->source->id]);
        $this->get('/workspace/ar?cutoff=2026-11-02')->assertOk()
            ->assertSee('Periode, sumber')
            ->assertViewHas('targets', fn ($targets) => ($targets[0]['snapshot']->id ?? null) === $this->sap->id);
        $engine = app(ArReconciliation::class);
        $evidence = app(SnapshotEvidence::class)->readFinancial($this->sap->id, $engine->requiredObjects(), '2026-11-02');
        $analysis = $engine->previewVerified($evidence, '2026-11-02', 'IDR', 'AR_GL');
        $this->assertSame('needs_evidence', $analysis['result']);
        $this->assertNull($analysis['summary']['open_amount']);
    }

    public function test_default_currency_prefers_confirmed_local_currency_and_uses_its_control_accounts(): void
    {
        $o = $this->arObjects();
        $foreign = $o['Invoices'][0];
        $foreign['DocEntry'] = 99;
        $foreign['DocCurrency'] = 'CNY';
        $foreign['ControlAccount'] = 'A_CNY';
        $o['Invoices'][] = $foreign;
        $o['ChartOfAccounts'][] = ['Code' => 'A_CNY', 'AcctCurrency' => 'CNY'];
        $this->sap = $this->snapshot($o);
        $this->actingAs($this->maker)->post('/context/source', ['source_choice' => 'sap:'.$this->source->id]);
        $this->get('/workspace/ar')->assertOk()->assertViewHas('currency', 'IDR')
            ->assertViewHas('targets', fn ($targets) => ($targets[0]['snapshot']->id ?? null) === $this->sap->id);
        $engine = app(ArReconciliation::class);
        $evidence = app(SnapshotEvidence::class)->readFinancial($this->sap->id, $engine->requiredObjects(), '2026-11-02');
        $analysis = $engine->previewVerified($evidence, '2026-11-02', 'IDR', 'AR_GL');
        $this->assertSame(1, $analysis['summary']['documents']);
    }

    public function test_partial_remainder_with_incomplete_ir_coverage_remains_null_not_verified_open(): void
    {
        $r = $this->analyze($this->unresolvedAr($this->arObjects()));
        $this->assertSame('partial_evidence', $r['rows'][0]['status']);
        $this->assertSame('100000.0000', $r['rows'][0]['residual_upper_bound']);
        $this->assertNull($r['rows'][0]['open_amount']);
        $this->assertNull($r['gl']['difference']);
        $this->assertSame('needs_evidence', $r['result']);
    }

    public function test_complete_ledger_capacity_can_prove_exact_open_and_partial_without_ir_enumeration(): void
    {
        $r = $this->analyze($this->partialAr($this->arObjects()));
        $this->assertSame('partially_settled', $r['rows'][0]['status']);
        $this->assertSame('100000.0000', $r['rows'][0]['open_amount']);
        $this->assertTrue($r['rows'][0]['ledger_capacity_complete']);
        $this->assertSame('0.0000', $r['gl']['difference']);
        $o = $this->arObjects();
        $o['IncomingPayments'] = [];
        array_splice($o['JournalEntries'], 1, 1);
        $r = $this->analyze($o);
        $this->assertSame('open_evidenced', $r['rows'][0]['status']);
        $this->assertSame('200000.0000', $r['rows'][0]['open_amount']);
    }

    public function test_gl_net_equality_alone_cannot_hide_unused_credit_and_extra_debit(): void
    {
        $o = $this->unresolvedAr($this->arObjects());
        $o['JournalEntries'][] = ['JdtNum' => 51, 'ReferenceDate' => '2026-11-01', 'OriginalJournal' => 'ttJournalEntry', 'Original' => 51, 'JournalEntryLines' => [['Line_ID' => 0, 'AccountCode' => 'AR_GL', 'ShortName' => 'TEST_CUSTOMER', 'Debit' => '50000', 'Credit' => '0'], ['Line_ID' => 1, 'AccountCode' => 'OTHER', 'Debit' => '0', 'Credit' => '50000']]];
        $r = $this->analyze($o);
        $this->assertSame('100000.0000', $r['gl']['gl_balance']);
        $this->assertSame('100000.0000', $r['rows'][0]['residual_upper_bound']);
        $this->assertNull($r['rows'][0]['open_amount']);
        $this->assertFalse($r['rows'][0]['ledger_capacity_complete']);
        $this->assertNull($r['gl']['difference']);
    }

    public function test_one_payment_multiple_invoices_uses_each_source_application_once(): void
    {
        $o = $this->arObjects();
        $invoice = $o['Invoices'][0];
        $invoice['DocEntry'] = 11;
        $invoice['TransNum'] = 11;
        $invoice['DocTotal'] = '100000';
        $o['Invoices'][] = $invoice;
        $je = $o['JournalEntries'][3];
        $je['JdtNum'] = 11;
        $je['Original'] = 11;
        $je['JournalEntryLines'][0]['Debit'] = '100000';
        $je['JournalEntryLines'][1]['Credit'] = '100000';
        $o['JournalEntries'][] = $je;
        $line = $o['IncomingPayments'][0]['PaymentInvoices'][0];
        $line['DocEntry'] = 11;
        $line['LineNum'] = 1;
        $line['SumApplied'] = '100000';
        $o['IncomingPayments'][0]['PaymentInvoices'][] = $line;
        $o['IncomingPayments'][0]['CashSum'] = '300000';
        $o['JournalEntries'][1]['JournalEntryLines'][0]['Debit'] = '300000';
        $o['JournalEntries'][1]['JournalEntryLines'][1]['Credit'] = '300000';
        $r = $this->analyze($o);
        $this->assertSame(2, $r['summary']['settled_evidenced']);
        $this->assertSame('300000.0000', $r['summary']['known_applied']);
        $this->assertSame('0.0000', $r['payments'][0]['unapplied']);
        $this->assertCount(2, $r['payments'][0]['links']);
    }

    public function test_future_payment_and_future_link_do_not_settle_historical_cutoff(): void
    {
        $o = $this->arObjects();
        $o['IncomingPayments'][0]['PaymentInvoices'][0]['LinkDate'] = '2026-11-02';
        $r = $this->analyze($o, '2026-11-01');
        $this->assertSame('0.0000', $r['rows'][0]['known_applied']);
        $this->assertNull($r['rows'][0]['open_amount']);
        $this->assertSame('current', $r['rows'][0]['aging_bucket']);
        $o['IncomingPayments'][0]['DocDate'] = '2026-11-02';
        $o['JournalEntries'][1]['ReferenceDate'] = '2026-11-02';
        $r = $this->analyze($o, '2026-11-01');
        $this->assertSame('0.0000', $r['rows'][0]['known_applied']);
        $this->assertSame('200000.0000', $r['rows'][0]['open_amount']);
    }

    public function test_credit_memo_and_direct_payment_are_not_counted_again_via_automatic_ir(): void
    {
        $o = $this->creditAr($this->partialAr($this->arObjects()));
        $o['InternalReconciliations'] = [$this->arIr(1), $this->arIr(2, '100000', '14', 30, 30, 0)];
        $r = $this->analyze($o);
        $this->assertSame('200000.0000', $r['rows'][0]['known_applied']);
        $this->assertCount(2, $r['rows'][0]['applications']);
        $this->assertSame('settled_evidenced', $r['rows'][0]['status']);
        $this->assertCount(2, $r['internal_reconciliations']);
    }

    public function test_manual_ir_needs_correct_journal_origin_bp_line_and_capacity(): void
    {
        $o = $this->partialAr($this->arObjects());
        $o['JournalEntries'][] = ['JdtNum' => 40, 'ReferenceDate' => '2026-11-02', 'OriginalJournal' => 'ttJournalEntry', 'Original' => 40, 'UseAutoStorno' => 'tNO', 'StornoDate' => null, 'JournalEntryLines' => [['Line_ID' => 0, 'AccountCode' => 'AR_GL', 'ShortName' => 'TEST_CUSTOMER', 'Debit' => '0', 'Credit' => '100000'], ['Line_ID' => 1, 'AccountCode' => 'CLEARING', 'Debit' => '100000', 'Credit' => '0']]];
        $o['InternalReconciliations'] = [$this->arIr(1, '100000', '30', 40, 40, 0)];
        $r = $this->analyze($o);
        $this->assertSame('settled_evidenced', $r['rows'][0]['status']);
        $this->assertSame('manual_ir', $r['rows'][0]['applications'][0]['kind']);
        $o['JournalEntries'][count($o['JournalEntries']) - 1]['OriginalJournal'] = 'ttReceipt';
        $r = $this->analyze($o);
        $this->assertNull($r['rows'][0]['open_amount']);
        $this->assertContains('IR_MANUAL_OR_REVERSAL_UNPROVEN', $r['rows'][0]['reasons']);
    }

    public function test_cancelled_unknown_discount_withholding_and_wrong_bp_never_become_settled(): void
    {
        $cases = [];
        $o = $this->arObjects();
        $o['IncomingPayments'][0]['Cancelled'] = 'tYES';
        $cases[] = $o;
        $o = $this->arObjects();
        $o['Invoices'][0]['Cancelled'] = 'tYES';
        $cases[] = $o;
        $o = $this->arObjects();
        $o['IncomingPayments'][0]['PaymentInvoices'][0]['LinkDate'] = 'invalid';
        $cases[] = $o;
        $o = $this->arObjects();
        $o['IncomingPayments'][0]['PaymentInvoices'][0]['TotalDiscount'] = '1';
        $cases[] = $o;
        $o = $this->arObjects();
        $o['Invoices'][0]['WTApplied'] = '1';
        $cases[] = $o;
        $o = $this->arObjects();
        $o['IncomingPayments'][0]['CardCode'] = 'OTHER_BP';
        $cases[] = $o;
        foreach ($cases as $o) {
            $r = $this->analyze($o);
            $this->assertNotSame('settled_evidenced', $r['rows'][0]['status']);
            $this->assertNull($r['rows'][0]['open_amount']);
        }
    }

    public function test_duplicate_installment_overapplied_and_duplicate_ir_capacity_are_rejected(): void
    {
        $o = $this->arObjects();
        $line = $o['IncomingPayments'][0]['PaymentInvoices'][0];
        $line['LineNum'] = 1;
        $o['IncomingPayments'][0]['PaymentInvoices'][] = $line;
        try {
            $this->analyze($o);
            $this->fail();
        } catch (DomainException $e) {
            $this->assertSame('SETTLEMENT_DUPLICATE_APPLICATION', $e->getMessage());
        }
        $o = $this->creditAr($this->arObjects());
        try {
            $this->analyze($o);
            $this->fail();
        } catch (DomainException $e) {
            $this->assertSame('SETTLEMENT_OVERAPPLIED', $e->getMessage());
        }
        $o = $this->partialAr($this->arObjects());
        $o['InternalReconciliations'] = [$this->arIr(1), $this->arIr(2)];
        $this->expectExceptionMessage('SETTLEMENT_IR_DUPLICATE_CAPACITY');
        $this->analyze($o);
    }

    public function test_foreign_currency_uses_doc_and_application_fc_values_and_not_local_amount(): void
    {
        $o = $this->arObjects();
        $o['ChartOfAccounts'][1]['Currency'] = 'USD';
        $o['Invoices'][0]['DocCurrency'] = 'USD';
        $o['Invoices'][0]['DocTotalFc'] = '7.25';
        $o['IncomingPayments'][0]['DocCurrency'] = 'USD';
        $o['IncomingPayments'][0]['PaymentInvoices'][0]['AppliedFC'] = '7.25';
        $o['IncomingPayments'][0] += ['CashSumFC' => '7.25', 'TransferSumFC' => '0', 'CheckSumFC' => '0', 'CreditSumFC' => '0'];
        foreach ($o['JournalEntries'] as &$je) {
            foreach ($je['JournalEntryLines'] as &$line) {
                if (($line['AccountCode'] ?? null) === 'AR_GL') {
                    $line['FCCurrency'] = 'USD';
                    $line['FCDebit'] = $line['Debit'] === '0' ? '0' : '7.25';
                    $line['FCCredit'] = $line['Credit'] === '0' ? '0' : '7.25';
                }
            }
        }unset($line,$je);
        $r = $this->analyze($o, currency: 'USD');
        $this->assertSame('7.2500', $r['rows'][0]['document_total']);
        $this->assertSame('7.2500', $r['rows'][0]['known_applied']);
        $this->assertSame('settled_evidenced', $r['rows'][0]['status']);
    }

    public function test_future_or_missing_invoice_update_date_does_not_invent_historical_aging(): void
    {
        $o = $this->arObjects();
        $o['Invoices'][0]['UpdateDate'] = '2026-11-03';
        $r = $this->analyze($o);
        $this->assertNull($r['rows'][0]['due_date']);
        $this->assertSame('unknown', $r['rows'][0]['aging_bucket']);
        $this->assertSame('settled_evidenced', $r['rows'][0]['status']);
        unset($o['Invoices'][0]['UpdateDate']);
        $r = $this->analyze($o);
        $this->assertNull($r['rows'][0]['due_date']);
    }

    public function test_unapplied_is_unknown_when_payment_also_targets_an_invoice_outside_scope(): void
    {
        $o = $this->arObjects();
        $line = $o['IncomingPayments'][0]['PaymentInvoices'][0];
        $line['DocEntry'] = 999;
        $line['LineNum'] = 1;
        $line['SumApplied'] = '50000';
        $o['IncomingPayments'][0]['PaymentInvoices'][] = $line;
        $o['IncomingPayments'][0]['CashSum'] = '250000';
        $o['JournalEntries'][1]['JournalEntryLines'][0]['Debit'] = '250000';
        $o['JournalEntries'][1]['JournalEntryLines'][1]['Credit'] = '250000';
        $r = $this->analyze($o);
        $this->assertNull($r['payments'][0]['unapplied']);
    }

    public function test_review_approval_publishes_immutable_ar_results_and_unknown_stays_unknown(): void
    {
        $this->sap = $this->snapshot($this->unresolvedAr($this->arObjects()));
        $w = app(ReconciliationWorkflow::class);
        $input = $this->arInput();
        $c = $w->createDocument($this->maker, 'ar', $input);
        $this->assertSame($c->id, $w->createDocument($this->maker, 'ar', $input)->id);
        $s = $this->approvedCase($c);
        $row = ArSettlement::where('reconciliation_snapshot_id', $s->id)->sole();
        $this->assertNull($row->open_amount);
        $this->assertSame('partial_evidence', $row->status);
        $this->assertSame('needs_evidence', $s->payload['result']);
        $this->assertTrue(app(AuditTrailService::class)->verify());
        try {
            DB::table('ar_settlements')->where('id', $row->id)->update(['open_amount' => '0']);
            $this->fail();
        } catch (QueryException $e) {
            $this->assertSame('45000', $e->errorInfo[0]);
        }$this->assertArrayNotHasKey('card_code', $row->toArray());
    }

    public function test_permissions_stale_versions_and_audit_failure_do_not_publish_ar_results(): void
    {
        $this->sap = $this->snapshot($this->arObjects());
        $w = app(ReconciliationWorkflow::class);
        try {
            $w->createDocument($this->admin, 'ar', $this->arInput());
            $this->fail();
        } catch (AuthorizationException) {
            $this->addToAssertionCount(1);
        }$c = $w->createDocument($this->maker, 'ar', $this->arInput());
        $w->transition($this->maker, $c->id, 'submit', 1);
        $w->transition($this->reviewer, $c->id, 'review', 2);
        try {
            $w->transition($this->approver, $c->id, 'approve', 1);
            $this->fail();
        } catch (DomainException $e) {
            $this->assertSame('RECON_STALE_VERSION', $e->getMessage());
        }
        $audit = $this->mock(AuditTrailService::class)->makePartial();
        $audit->shouldReceive('verify')->andReturn(true);
        $audit->shouldReceive('append')->andThrow(new \RuntimeException('QA_AUDIT_FAILURE'));
        try {
            $w->transition($this->approver, $c->id, 'approve', 3);
            $this->fail();
        } catch (\RuntimeException $e) {
            $this->assertSame('QA_AUDIT_FAILURE', $e->getMessage());
        }$this->assertSame('reviewed', $c->fresh()->status);
        $this->assertSame(0, ArSettlement::where('company_id', $this->company->id)->count());
        $this->assertSame(0, ReconciliationSnapshot::where('reconciliation_case_id', $c->id)->count());
    }

    public function test_missing_source_amount_remains_null_in_rows_totals_and_aging(): void
    {
        $o = $this->arObjects();
        unset($o['Invoices'][0]['DocTotal']);
        $r = $this->analyze($o);
        $this->assertNull($r['rows'][0]['document_total']);
        $this->assertNull($r['summary']['document_total']);
        $this->assertNull($r['summary']['residual_upper_bound']);
        $this->assertNull($r['summary']['open_amount']);
        $this->assertNull($r['summary']['aging_upper_bounds']['unknown']);
    }
}
