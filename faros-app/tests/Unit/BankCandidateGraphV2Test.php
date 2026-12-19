<?php

namespace Tests\Unit;

use App\Models\BankAccount;
use App\Models\BankTransaction;
use App\Models\SapDataSource;
use App\Models\SapSnapshot;
use App\Services\Reconciliation\BankCandidateGraph;
use DomainException;
use Tests\TestCase;

class BankCandidateGraphV2Test extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        // These pure graph tests use nonpersistent models. Integration tests
        // exercise real partner evidence and the database-backed account guard.
        $this->partialMock(\App\Services\Reconciliation\BankReconciliation::class)
            ->shouldReceive('account')->with(7, \Mockery::type('array'))
            ->andReturn((new BankAccount)->forceFill(['id'=>7]));
    }

    private function scenario(): array
    {
        $account = (new BankAccount)->forceFill(['id' => 7, 'company_id' => 2, 'sap_data_source_id' => 9, 'environment' => 'Testing', 'currency_code' => 'IDR', 'gl_account' => 'BANK']);
        $source = (new SapDataSource)->forceFill(['id' => 9, 'company_id' => 2, 'company_db' => 'SYNTHETIC_MATCHING', 'environment' => 'Testing']);
        $snapshot = new SapSnapshot(['company_id' => 2, 'sap_data_source_id' => 9, 'company_db' => $source->company_db, 'environment' => 'Testing', 'period_start' => '2026-10-01', 'period_end' => '2026-10-31']);
        config(['sap.local_currencies.9' => 'IDR']);
        $e = ['source' => $source, 'objects' => ['ChartOfAccounts' => [['Code' => 'BANK', 'AcctCurrency' => 'IDR']], 'JournalEntries' => [['JdtNum' => 30, 'ReferenceDate' => '2026-10-08', 'Reference' => 'REF-ONE', 'OriginalJournal' => 'ttReceipt', 'Original' => 20, 'UseAutoStorno' => 'tNO', 'StornoDate' => null, 'JournalEntryLines' => [['Line_ID' => 0, 'AccountCode' => 'BANK', 'Debit' => '100', 'Credit' => '0']]]], 'IncomingPayments' => [['DocEntry' => 20, 'DocNum' => 200, 'DocDate' => '2026-10-08', 'DocCurrency' => 'IDR', 'Cancelled' => 'tNO', 'TransferAccount' => 'BANK', 'TransferSum' => '100', 'TransferReference' => 'REF-ONE', 'PaymentInvoices' => [['InvoiceType' => 'it_Invoice', 'DocEntry' => 50, 'SumApplied' => '100']]]]]];
        $e['snapshot'] = new \App\Models\SapSnapshot(['period_start'=>'2026-10-01','period_end'=>'2026-10-31']);
        $tx = new BankTransaction(['id' => 'synthetic', 'currency_code' => 'IDR', 'transaction_date' => '2026-10-01', 'credit_amount' => '100', 'debit_amount' => '0', 'reference' => 'REF-ONE']);
        return [$account, $e + ['snapshot' => $snapshot], $tx];
    }

    public function test_missing_snapshot_cannot_generate_candidates(): void
    {
        [$account, $e] = $this->scenario();
        unset($e['snapshot']);

        $this->expectException(DomainException::class);
        $this->expectExceptionMessage('RECON_ACTIVITY_COVERAGE');
        app(BankCandidateGraph::class)->index($e, $account, '2026-10-31');
    }

    public function test_payment_and_journal_are_one_economic_candidate_and_day_seven_is_eligible(): void
    {
        [$account, $e, $tx] = $this->scenario();
        $graph = app(BankCandidateGraph::class);
        $index = $graph->index($e, $account, '2026-10-31');
        $this->assertCount(1, $index);
        $candidate = $graph->evaluate($tx, $index['30:0'], '100', '100', '2026-10-31', true);
        $this->assertTrue($candidate['eligible']);
        $this->assertSame('9:30:0', $candidate['economic_key']);
        $this->assertSame('IncomingPayments', $candidate['document_type']);
        $this->assertSame(0, $candidate['confidence']['components']['business_partner']);

        $this->assertFalse($graph->evaluate($tx, $index['30:0'], '100', '100', '2026-10-31', true, dateTolerance: 6)['eligible']);
        $tx->transaction_date = '2026-10-08';
        $sameDay = $graph->evaluate($tx, $index['30:0'], '100', '100', '2026-10-31', true, dateTolerance: 0);
        $this->assertTrue($sameDay['eligible']);
        $this->assertSame(10, $sameDay['confidence']['components']['date']);
    }

    public function test_cash_labels_are_limited_to_proven_counter_accounts_and_explicit_payment_types(): void
    {
        [$account, $e] = $this->scenario();
        $graph = app(BankCandidateGraph::class);
        $e['objects']['JournalEntries'][0]['JournalEntryLines'][] = [
            'Line_ID' => 1, 'AccountCode' => 'INTEREST', 'Debit' => '0', 'Credit' => '100',
        ];
        config(['sap.bank_counter_categories' => [9 => ['INTEREST' => 'interest_income']]]);
        $candidate = $graph->index($e, $account, '2026-10-31')['30:0'];
        $this->assertSame('INTEREST', $candidate['counter_account']);
        $this->assertSame('interest_income', $candidate['cash_classification']);

        $e['objects']['JournalEntries'][0]['JournalEntryLines'][1]['Credit'] = '90';
        $candidate = $graph->index($e, $account, '2026-10-31')['30:0'];
        $this->assertNull($candidate['counter_account']);
        $this->assertNull($candidate['cash_classification']);

        $e['objects']['IncomingPayments'][0]['DocType'] = 'rCustomer';
        $this->assertNull($graph->index($e, $account, '2026-10-31')['30:0']['cash_classification']);
        $e['objects']['IncomingPayments'][0]['PaymentInvoices'] = [];
        $this->assertNull($graph->index($e, $account, '2026-10-31')['30:0']['cash_classification']);
        $e['objects']['IncomingPayments'][0]['PaymentAccounts'] = [];
        $this->assertSame('customer_payment_on_account', $graph->index($e, $account, '2026-10-31')['30:0']['cash_classification']);
        $e['objects']['IncomingPayments'][0]['DocType'] = 'rAccount';
        $this->assertSame('account_payment', $graph->index($e, $account, '2026-10-31')['30:0']['cash_classification']);
        $e['objects']['IncomingPayments'][0]['Cancelled'] = 'tYES';
        $this->assertNull($graph->index($e, $account, '2026-10-31')['30:0']['cash_classification']);
    }

    public function test_day_eight_after_cutoff_or_incomplete_coverage_never_auto_matches(): void
    {
        [$account, $e, $tx] = $this->scenario();
        $graph = app(BankCandidateGraph::class);
        $candidate = $graph->index($e, $account, '2026-10-31')['30:0'];
        $candidate['date'] = '2026-10-09';
        $this->assertFalse($graph->evaluate($tx, $candidate, '100', '100', '2026-10-31', true)['eligible']);
        $candidate['date'] = '2026-10-08';
        $this->assertFalse($graph->evaluate($tx, $candidate, '100', '100', '2026-10-07', true)['eligible']);
        $this->assertFalse($graph->evaluate($tx, $candidate, '100', '100', '2026-10-31', false)['eligible']);
    }

    public function test_credit_context_without_cash_link_and_missing_cancellation_is_recommendation_only(): void
    {
        [$account, $e, $tx] = $this->scenario();
        $e['objects']['IncomingPayments'][0]['PaymentInvoices'][0]['InvoiceType'] = 'it_CreditNote';
        unset($e['objects']['IncomingPayments'][0]['Cancelled']);
        $graph = app(BankCandidateGraph::class);
        $candidate = $graph->index($e, $account, '2026-10-31')['30:0'];
        $this->assertFalse($candidate['relationship_proven']);
        $this->assertFalse($graph->evaluate($tx, $candidate, '100', '100', '2026-10-31', true)['eligible']);
        $this->assertCount(1, $candidate['document_links']);
    }

    public function test_wrong_direction_currency_reference_and_exhausted_capacity_fail_hard_gates(): void
    {
        [$account, $e, $tx] = $this->scenario();
        $graph = app(BankCandidateGraph::class);
        $candidate = $graph->index($e, $account, '2026-10-31')['30:0'];
        foreach (['currency' => 'USD', 'signed' => '-100', 'references' => ['OTHER']] as $field => $value) {
            $copy = $candidate;
            $copy[$field] = $value;
            $this->assertFalse($graph->evaluate($tx, $copy, '100', '100', '2026-10-31', true)['eligible']);
        }
        $this->assertFalse($graph->evaluate($tx, $candidate, '100', '0', '2026-10-31', true)['eligible']);
    }

    public function test_absent_reversal_field_is_unknown_and_never_exact_auto_match(): void
    {
        [$account,$e,$tx]=$this->scenario();unset($e['objects']['JournalEntries'][0]['StornoDate']);
        $graph=app(BankCandidateGraph::class);$candidate=$graph->index($e,$account,'2026-10-31')['30:0'];
        $this->assertFalse($candidate['relationship_proven']);
        $this->assertFalse($graph->evaluate($tx,$candidate,'100','100','2026-10-31',true)['eligible']);
    }

    public function test_exact_group_is_manual_and_does_not_hide_incomplete_relationship():void
    {
        [$account,$e,$tx]=$this->scenario();$graph=app(BankCandidateGraph::class);$line=$graph->index($e,$account,'2026-10-31')['30:0'];
        $a=$graph->evaluate($tx,$line,'100','40','2026-10-31',true);
        $line['key']='31:0';$line['economic_key']='9:31:0';$line['amount']='60';
        $b=$graph->evaluate($tx,$line,'100','60','2026-10-31',true);
        $group=$graph->groupProposal($tx,[$a,$b],'100',2);$this->assertNotNull($group);$this->assertFalse($group['eligible']);$this->assertSame('GROUP_PROPOSAL',$group['document_type']);$this->assertCount(2,$group['group_allocations']);
        $this->assertNull($graph->groupProposal($tx, [$a, $b], '100', 1));
        $b['hard_constraints']['verified_relationship']=false;$this->assertNull($graph->groupProposal($tx,[$a,$b],'100',2));
    }
}
