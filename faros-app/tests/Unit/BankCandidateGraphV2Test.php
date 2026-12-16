<?php

namespace Tests\Unit;

use App\Models\BankAccount;
use App\Models\BankTransaction;
use App\Models\SapDataSource;
use App\Services\Reconciliation\BankCandidateGraph;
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
        $source = (new SapDataSource)->forceFill(['id' => 9]);
        config(['sap.local_currencies.9' => 'IDR']);
        $e = ['source' => $source, 'objects' => ['ChartOfAccounts' => [['Code' => 'BANK', 'AcctCurrency' => 'IDR']], 'JournalEntries' => [['JdtNum' => 30, 'ReferenceDate' => '2026-10-08', 'Reference' => 'REF-ONE', 'OriginalJournal' => 'ttReceipt', 'Original' => 20, 'UseAutoStorno' => 'tNO', 'StornoDate' => null, 'JournalEntryLines' => [['Line_ID' => 0, 'AccountCode' => 'BANK', 'Debit' => '100', 'Credit' => '0']]]], 'IncomingPayments' => [['DocEntry' => 20, 'DocNum' => 200, 'DocDate' => '2026-10-08', 'DocCurrency' => 'IDR', 'Cancelled' => 'tNO', 'TransferAccount' => 'BANK', 'TransferSum' => '100', 'TransferReference' => 'REF-ONE', 'PaymentInvoices' => [['InvoiceType' => 'it_Invoice', 'DocEntry' => 50, 'SumApplied' => '100']]]]]];
        $e['snapshot'] = new \App\Models\SapSnapshot(['period_start'=>'2026-10-01','period_end'=>'2026-10-31']);
        $tx = new BankTransaction(['id' => 'synthetic', 'currency_code' => 'IDR', 'transaction_date' => '2026-10-01', 'credit_amount' => '100', 'debit_amount' => '0', 'reference' => 'REF-ONE']);
        return [$account, $e, $tx];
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
        $group=$graph->groupProposal($tx,[$a,$b],'100');$this->assertNotNull($group);$this->assertFalse($group['eligible']);$this->assertSame('GROUP_PROPOSAL',$group['document_type']);$this->assertCount(2,$group['group_allocations']);
        $b['hard_constraints']['verified_relationship']=false;$this->assertNull($graph->groupProposal($tx,[$a,$b],'100'));
    }
}
