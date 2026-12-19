<?php

namespace Tests\Feature;

use App\Models\BankAllocation;
use App\Models\BankStatement;
use App\Models\BankTransaction;
use App\Models\ReconciliationCase;
use App\Services\Intake\StatementIntake;
use App\Services\Parsing\StatementParsing;
use App\Services\Parsing\StatementWorkflow;
use App\Services\Reconciliation\BankReconciliation;
use App\Services\Reconciliation\ReconciliationWorkflow;
use App\Services\Sap\SapRegistry;
use App\Services\SecurityAdministration;
use DomainException;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Support\ReconciliationFixture;
use Tests\TestCase;

class BankTransferPhase06Test extends TestCase
{
    use DatabaseTransactions,ReconciliationFixture;

    private ?string $otherSap = null;

    protected function setUp(): void
    {
        parent::setUp();
        $this->financeFixture();
    }

    private function secondLeg(bool $crossCompany = false): BankTransaction
    {
        $primaryCompany = $this->company;
        $primarySource = $this->source;
        $primaryObjects = $this->objects;
        $primarySap = $this->sap;
        if ($crossCompany) {
            $this->company = app(SecurityAdministration::class)->company($this->admin, ['company_code' => 'TRANSFER_OTHER', 'company_name' => 'Synthetic second company']);
            foreach ([$this->maker, $this->reviewer, $this->approver] as $u) {
                app(SecurityAdministration::class)->grantCompany($this->admin, $u->id, $this->company->id, true, $u->id === $this->approver->id);
            }$this->source = app(SapRegistry::class)->create($this->admin, ['company_id' => $this->company->id, 'environment' => 'Testing', 'company_db' => 'SYNTHETIC_OTHER', 'base_url' => 'https://erp.example.invalid:50000/b1s/v2', 'credential_reference' => 'TRANSFER_OTHER']);
            app(SapRegistry::class)->credentials($this->admin, $this->source->id, 'synthetic-reader', 'synthetic-contract-only');
            $this->source->refresh();
            config(['sap.local_currencies.'.$this->source->id => 'IDR']);
        }
        $account = app(StatementIntake::class)->account($this->admin, ['company_id' => $this->company->id, 'sap_data_source_id' => $this->source->id, 'environment' => 'Testing', 'bank_code' => 'QA_SECOND', 'account_number' => 'QA00005678', 'currency_code' => 'IDR', 'gl_account' => 'BANK_SECOND']);
        $bytes = "#FAROS QA STATEMENT\n#Account: QA00005678\n#Currency: IDR\n#Period Start: 2026-11-01\n#Period End: 2026-11-02\n#Opening Balance: 500000\n#Closing Balance: 300000\ndate,reference,description,debit,credit,balance\n2026-11-01,TRANSFER02,TEST TRANSFER,200000,0,300000\n";
        $path = tempnam(sys_get_temp_dir(), 'faros-transfer-');
        file_put_contents($path, $bytes);
        try {
            $i = app(StatementIntake::class)->upload($this->maker, $account->id, $path, 'synthetic.csv');
        } finally {
            unlink($path);
        }app(StatementIntake::class)->scan($i->id);
        $r = app(StatementParsing::class)->request($this->maker, $i->id, ['request_key' => (string) Str::uuid()]);
        app(StatementParsing::class)->execute($r->id);
        $s = BankStatement::where('statement_parse_run_id', $r->id)->sole();
        app(StatementWorkflow::class)->submit($this->maker, $s->id, 1);
        app(StatementWorkflow::class)->review($this->reviewer, $s->id, 2);
        app(StatementWorkflow::class)->approve($this->approver, $s->id, 3);
        $o = $this->objects;
        $o['ChartOfAccounts'][] = ['Code' => 'BANK_SECOND', 'Currency' => 'IDR'];
        $o['JournalEntries'][] = ['JdtNum' => 4, 'ReferenceDate' => '2026-11-01', 'Reference' => 'TRANSFER02', 'JournalEntryLines' => [['Line_ID' => 0, 'AccountCode' => 'BANK_SECOND', 'Debit' => '0', 'Credit' => '200000'], ['Line_ID' => 1, 'AccountCode' => 'CLEARING', 'Debit' => '200000', 'Credit' => '0']]];
        $this->sap = $this->snapshot($o);
        $this->otherSap = $this->sap->id;
        if ($crossCompany) {
            $this->company = $primaryCompany;
            $this->source = $primarySource;
            $this->objects = $primaryObjects;
            $this->sap = $primarySap;
        }

        return BankTransaction::where('bank_account_id', $account->id)->sole();
    }

    public function test_transfer_links_two_fully_matched_sides_without_counting_money_again(): void
    {
        $other = $this->secondLeg();
        $w = app(ReconciliationWorkflow::class);
        $this->approvedCase($w->createBank($this->maker, $this->bankInput([['bank_transaction_id' => $this->tx[0]->id, 'gl_key' => '2:0', 'amount' => '200000']])));
        $right = $this->bankInput([['bank_transaction_id' => $other->id, 'gl_key' => '4:0', 'amount' => '200000']]);
        $right['bank_account_id'] = $other->bank_account_id;
        $this->approvedCase($w->createBank($this->maker, $right));
        $input = $this->bankInput();
        unset($input['allocations']);
        $input['kind'] = 'transfer';
        $input['left'] = $this->tx[0]->id;
        $input['right'] = $other->id;
        $this->actingAs($this->maker)->post('/context/source', ['source_choice' => 'sap:'.$this->source->id])->assertRedirect('/context');
        $url = route('workspace.show', [
            'module' => 'bank', 'tab' => 'Bank-to-GL', 'account_id' => $input['bank_account_id'],
            'snapshot_id' => $input['sap_snapshot_id'], 'cutoff' => $input['cutoff'],
        ]);
        $page = $this->get($url)->assertOk();
        $form = \Dom\HTMLDocument::createFromString($page->getContent(), LIBXML_NOERROR, 'UTF-8');
        $revision = $form->querySelector('#bank-transfer input[name="_source_revision"]');
        $this->assertNotEmpty($revision?->getAttribute('value'));
        $input['_source_revision'] = $revision->getAttribute('value');
        $this->from($url)->post(route('bank.create'), array_replace($input, ['right' => $input['left']]))
            ->assertRedirect($url)->assertSessionHas('control_error')->assertSessionHasInput('left', $input['left']);
        $failedPage = $this->get($url)->assertOk()->assertSee('data-bank-transfer-retry', false);
        $failedForm = \Dom\HTMLDocument::createFromString($failedPage->getContent(), LIBXML_NOERROR, 'UTF-8');
        $this->assertSame($input['left'], $failedForm->querySelector('#bank-transfer input[name="right"]')?->getAttribute('value'));
        $this->assertFalse(ReconciliationCase::where('request_key', hash('sha256', $input['request_key']))->exists());
        $response = $this->post(route('bank.create'), $input)->assertSessionHas('status');
        $c = ReconciliationCase::where('request_key', hash('sha256', $input['request_key']))->sole();
        $response->assertRedirect(route('workspace.show', ['module' => 'bank', 'mode' => 'operational',
            'tab' => 'Bank-to-GL', 'case_id' => $c->id, 'account_id' => $c->bank_account_id,
            'snapshot_id' => $c->sap_snapshot_id, 'cutoff' => $c->cutoff, 'environment' => $c->environment]).'#bank-review-approval');
        $this->get($response->headers->get('Location'))->assertOk()
            ->assertSee('id="bank-transfer"', false)->assertSee('id="bank-review-approval"', false);
        $this->assertSame('paired_transfer', $c->payload['result']);
        $s = $this->approvedCase($c);
        $this->assertSame(2, DB::table('bank_transfer_legs')->where('reconciliation_snapshot_id', $s->id)->count());
        $this->assertSame(0, BankAllocation::where('reconciliation_snapshot_id', $s->id)->count());
        $this->assertSame('200000.0000', app(BankReconciliation::class)->bankConsumed($this->tx[0]->id));
        $this->expectExceptionMessage('BANK_TRANSFER_ALREADY_LINKED');
        app(BankReconciliation::class)->transfer($other->id, $this->tx[0]->id, '2026-11-02');
    }

    public function test_unmatched_same_side_and_wrong_amount_do_not_create_transfer(): void
    {
        $other = $this->secondLeg();
        $service = app(BankReconciliation::class);
        try {
            $service->transfer($this->tx[0]->id, $this->tx[0]->id, '2026-11-02');
            $this->fail();
        } catch (DomainException $e) {
            $this->assertSame('BANK_TRANSFER_DISTINCT_LEGS', $e->getMessage());
        }
        try {
            $service->transfer($this->tx[0]->id, $other->id, '2026-11-02');
            $this->fail();
        } catch (DomainException $e) {
            $this->assertSame('BANK_TRANSFER_UNMATCHED_LEG', $e->getMessage());
        }
        $w = app(ReconciliationWorkflow::class);
        $this->approvedCase($w->createBank($this->maker, $this->bankInput()));
        try {
            $service->transfer($this->tx[0]->id, $this->tx[1]->id, '2026-11-02');
            $this->fail();
        } catch (DomainException $e) {
            $this->assertSame('BANK_TRANSFER_OPPOSITE_CURRENCY_AMOUNT', $e->getMessage());
        }
        $this->assertSame(0, DB::table('bank_transfer_legs')->whereIn('bank_transaction_id', [$this->tx[0]->id, $this->tx[1]->id, $other->id])->count());
    }

    public function test_cross_company_transfer_requires_rights_for_both_companies_at_approval(): void
    {
        $other = $this->secondLeg(true);
        $w = app(ReconciliationWorkflow::class);
        $this->approvedCase($w->createBank($this->maker, $this->bankInput([['bank_transaction_id' => $this->tx[0]->id, 'gl_key' => '2:0', 'amount' => '200000']])));
        $right = $this->bankInput([['bank_transaction_id' => $other->id, 'gl_key' => '4:0', 'amount' => '200000']]);
        $right['bank_account_id'] = $other->bank_account_id;
        $right['sap_snapshot_id'] = $this->otherSap;
        $this->approvedCase($w->createBank($this->maker, $right));
        $input = $this->bankInput();
        unset($input['allocations']);
        $input['kind'] = 'transfer';
        $input['left'] = $this->tx[0]->id;
        $input['right'] = $other->id;
        $c = $w->createBank($this->maker, $input);
        $this->assertCount(2, $c->payload['company_ids']);
        $w->transition($this->maker, $c->id, 'submit', 1);
        $w->transition($this->reviewer, $c->id, 'review', 2);
        app(SecurityAdministration::class)->grantCompany($this->admin, $this->approver->id, $other->company_id, true, false);
        try {
            $w->transition($this->approver, $c->id, 'approve', 3);
            $this->fail();
        } catch (AuthorizationException) {
            $this->addToAssertionCount(1);
        }$this->assertSame('reviewed', $c->fresh()->status);
        app(SecurityAdministration::class)->grantCompany($this->admin, $this->approver->id, $other->company_id, true, true);
        $s = $w->transition($this->approver, $c->id, 'approve', 3);
        $this->assertSame(2, DB::table('bank_transfer_legs')->where('reconciliation_snapshot_id', $s->id)->count());
    }
}
