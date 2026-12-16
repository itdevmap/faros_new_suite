<?php

namespace Tests\Feature;

use App\Models\ApprovedStatementSnapshot;
use App\Models\BankAllocation;
use App\Models\ReconciliationCase;
use App\Models\ReconciliationSnapshot;
use App\Services\AuditTrailService;
use App\Services\GlobalSourceContext;
use App\Services\Reconciliation\BankReconciliation;
use App\Services\Reconciliation\ReconciliationWorkflow;
use App\Services\Reconciliation\SnapshotEvidence;
use App\Services\SecurityAdministration;
use DomainException;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Support\ReconciliationFixture;
use Tests\TestCase;

class BankPhase06Test extends TestCase
{
    use DatabaseTransactions,ReconciliationFixture;

    protected function setUp(): void
    {
        parent::setUp();
        $this->financeFixture();
    }

    public function test_group_match_does_not_count_supporting_payment_again_and_freezes_snapshot(): void
    {
        $w = app(ReconciliationWorkflow::class);
        $input = $this->bankInput();
        $c = $w->createBank($this->maker, $input);
        $this->assertSame('bank_matched', $c->payload['result']);
        $this->assertSame($c->id, $w->createBank($this->maker, $input)->id);
        $s = $this->approvedCase($c);
        $this->assertSame(2, BankAllocation::where('reconciliation_snapshot_id', $s->id)->count());
        $this->assertSame('500000.0000', BankAllocation::where('reconciliation_snapshot_id', $s->id)->sum('amount'));
        $this->assertSame($s->id, $w->transition($this->approver, $c->id, 'approve', $s->request_version)->id);
        $this->assertTrue(app(AuditTrailService::class)->verify());
        $this->assertArrayNotHasKey('payload', $s->toArray());
        foreach (['reconciliation_snapshots', 'bank_allocations', 'reconciliation_cases'] as $table) {
            try {
                DB::table($table)->where('id', $table === 'bank_allocations' ? BankAllocation::where('reconciliation_snapshot_id', $s->id)->value('id') : ($table === 'reconciliation_cases' ? $c->id : $s->id))->delete();
                $this->fail('Immutable deletion allowed');
            } catch (QueryException $e) {
                $this->assertSame('45000', $e->errorInfo[0]);
            }
        }
    }

    public function test_partial_then_remainder_only_approved_capacity_consumed(): void
    {
        $w = app(ReconciliationWorkflow::class);
        $c = $w->createBank($this->maker, $this->bankInput([['bank_transaction_id' => $this->tx[0]->id, 'gl_key' => '2:0', 'amount' => '75000']]));
        $this->assertSame('partial', $c->payload['result']);
        $this->assertSame('0.0000', app(BankReconciliation::class)->bankConsumed($this->tx[0]->id));
        $this->approvedCase($c);
        $this->assertSame('75000.0000', app(BankReconciliation::class)->bankConsumed($this->tx[0]->id));
        $c = $w->createBank($this->maker, $this->bankInput([['bank_transaction_id' => $this->tx[0]->id, 'gl_key' => '2:0', 'amount' => '125000']]));
        $this->assertSame('bank_matched', $c->payload['result']);
        $this->approvedCase($c);
        $this->assertSame('200000.0000', app(BankReconciliation::class)->bankConsumed($this->tx[0]->id));
        $this->expectExceptionMessage('BANK_CAPACITY_EXCEEDED');
        $w->createBank($this->maker, $this->bankInput([['bank_transaction_id' => $this->tx[0]->id, 'gl_key' => '2:0', 'amount' => '0.0001']]));
    }

    public function test_competing_drafts_cannot_reserve_the_same_bank_or_gl_capacity(): void
    {
        $w = app(ReconciliationWorkflow::class);
        $a = $w->createBank($this->maker, $this->bankInput());
        try {
            $w->createBank($this->maker, $this->bankInput());
            $this->fail('Competing draft reserved the same cash capacity.');
        } catch (DomainException $e) {
            $this->assertSame('BANK_RESERVATION_CAPACITY', $e->getMessage());
        }
        $this->assertSame('draft', $a->fresh()->status);
        $this->assertSame(1, ReconciliationCase::where('company_id', $this->company->id)->count());
        $this->approvedCase($a);
        $this->assertSame(1, ReconciliationSnapshot::where('company_id', $this->company->id)->count());
        $this->assertSame(2, BankAllocation::where('sap_data_source_id', $this->source->id)->count());
    }

    public function test_direction_currency_cutoff_duplicate_payment_keys_and_float_are_rejected(): void
    {
        $w = app(ReconciliationWorkflow::class);
        $matrix = [['3:0', '1', 'BANK_DIRECTION_MISMATCH'], ['IncomingPayments:20', '1', 'BANK_GL_LINE_NOT_FOUND'], ['2:0', 1.5, 'DECIMAL_EXACT_STRING_REQUIRED'], ['2:0', '-1', 'DECIMAL_NEGATIVE_NOT_ALLOWED'], ['2:0', '0', 'BANK_AMOUNT_POSITIVE_REQUIRED']];
        foreach ($matrix as [$key,$amount,$code]) {
            try {
                $w->createBank($this->maker, $this->bankInput([['bank_transaction_id' => $this->tx[0]->id, 'gl_key' => $key, 'amount' => $amount]]));
                $this->fail();
            } catch (DomainException $e) {
                $this->assertSame($code, $e->getMessage());
            }
        }
        $i = $this->bankInput();
        $i['cutoff'] = '2026-11-01';
        try {
            $w->createBank($this->maker, $i);
            $this->fail();
        } catch (DomainException $e) {
            $this->assertSame('BANK_TRANSACTION_AFTER_CUTOFF', $e->getMessage());
        }
        $i = $this->bankInput();
        $i['allocations'][] = $i['allocations'][0];
        $this->expectExceptionMessage('BANK_DUPLICATE_ALLOCATION');
        $w->createBank($this->maker, $i);
    }

    public function test_three_actors_versions_revocation_and_unsigned_draft_changes_block_approval(): void
    {
        $w = app(ReconciliationWorkflow::class);
        $c = $w->createBank($this->maker, $this->bankInput());
        $this->give($this->maker, 'accounting_supervisor');
        $w->transition($this->maker, $c->id, 'submit', 1);
        try {
            $w->transition($this->maker, $c->id, 'review', 2);
            $this->fail();
        } catch (DomainException $e) {
            $this->assertSame('RECON_INDEPENDENCE_REQUIRED', $e->getMessage());
        }
        try {
            $w->transition($this->reviewer, $c->id, 'review', 1);
            $this->fail();
        } catch (DomainException $e) {
            $this->assertSame('RECON_STALE_VERSION', $e->getMessage());
        }
        $w->transition($this->reviewer, $c->id, 'review', 2);
        app(SecurityAdministration::class)->grantCompany($this->admin, $this->reviewer->id, $this->company->id, false, false);
        try {
            $w->transition($this->approver, $c->id, 'approve', 3);
            $this->fail();
        } catch (DomainException $e) {
            $this->assertSame('RECON_REVIEWER_REVOKED', $e->getMessage());
        }
        $p = $c->fresh()->payload;
        $p['allocations'][0]['amount'] = '1.0000';
        DB::table('reconciliation_cases')->where('id', $c->id)->update(['payload' => Crypt::encryptString(json_encode($p, JSON_THROW_ON_ERROR)), 'content_hash' => app(SnapshotEvidence::class)->hash($p)]);
        $this->expectExceptionMessage('RECON_CASE_INTEGRITY');
        $w->transition($this->approver, $c->id, 'approve', 3);
    }

    public function test_source_scope_stale_snapshot_and_capacity_identity_survive_resync(): void
    {
        $w = app(ReconciliationWorkflow::class);
        $old = $this->sap;
        $c = $w->createBank($this->maker, $this->bankInput());
        $new = $this->snapshot();
        try {
            $w->transition($this->maker, $c->id, 'submit', 1);
            $this->fail();
        } catch (DomainException $e) {
            $this->assertSame('RECON_SNAPSHOT_STALE', $e->getMessage());
        }
        $this->actingAs($this->maker)->post('/context/source', ['source_choice' => 'sap:'.$this->source->id])->assertRedirect();
        $this->post("/bank/cases/{$c->id}/withdraw", ['version' => $c->version,
            '_source_revision' => session(GlobalSourceContext::KEY)['revision']])->assertRedirect();
        $this->assertSame('rejected', $c->fresh()->status);
        $this->assertDatabaseHas('audit_events', ['action' => 'recon.withdrawn', 'entity_id' => $c->id, 'actor_id' => $this->maker->id]);
        $this->sap = $new;
        $this->approvedCase($w->createBank($this->maker, $this->bankInput()));
        $this->sap = $this->snapshot();
        $this->expectExceptionMessage('BANK_CAPACITY_EXCEEDED');
        $w->createBank($this->maker, $this->bankInput());
    }

    public function test_bank_to_gl_uses_proven_history_and_missing_baseline_remains_unknown(): void
    {
        $service = app(BankReconciliation::class);
        $snap = ApprovedStatementSnapshot::where('bank_statement_id', $this->statement->id)->sole();
        $r = $service->compare($this->account->id, $this->sap->id, $snap->id, '2026-11-02');
        $this->assertSame('900000.0000', $r['gl_closing']);
        $this->assertSame('0.0000', $r['closing_difference']);
        $this->assertSame('0.0000', $r['movement_difference']);
        $o = $this->objects;
        $o['JournalEntries'] = array_slice($o['JournalEntries'], 1);
        $s = $this->snapshot($o, '2026-11-01');
        $r = $service->compare($this->account->id, $s->id, $snap->id, '2026-11-02');
        $this->assertNull($r['gl_closing']);
        $this->assertNull($r['closing_difference']);
        $this->assertSame('baseline_missing', $r['status']);
        $this->assertSame('0.0000', $r['movement_difference']);
    }

    public function test_admin_or_unscoped_finance_cannot_create_and_audit_failure_is_atomic(): void
    {
        $w = app(ReconciliationWorkflow::class);
        foreach ([$this->admin, $this->actor('finance_staff')] as $actor) {
            try {
                $w->createBank($actor, $this->bankInput());
                $this->fail();
            } catch (AuthorizationException) {
                $this->addToAssertionCount(1);
            }
        }
        $c = $w->createBank($this->maker, $this->bankInput());
        $w->transition($this->maker, $c->id, 'submit', 1);
        $w->transition($this->reviewer, $c->id, 'review', 2);
        $audit = $this->mock(AuditTrailService::class)->makePartial();
        $audit->shouldReceive('verify')->andReturn(true);
        $audit->shouldReceive('append')->andThrow(new \RuntimeException('QA_AUDIT_FAILURE'));
        try {
            $w->transition($this->approver, $c->id, 'approve', 3);
            $this->fail();
        } catch (\RuntimeException $e) {
            $this->assertSame('QA_AUDIT_FAILURE', $e->getMessage());
        }$this->assertSame('reviewed', $c->fresh()->status);
        $this->assertSame(0, ReconciliationSnapshot::where('reconciliation_case_id', $c->id)->count());
        $this->assertSame(0, BankAllocation::where('sap_data_source_id', $this->source->id)->count());
    }

    public function test_registered_fixed_currency_needs_no_duplicate_config_but_multicurrency_and_fc_remain_guarded(): void
    {
        $e = app(SnapshotEvidence::class)->read($this->sap->id, ['JournalEntries', 'ChartOfAccounts'], '2026-11-02');
        config(['sap.local_currencies.'.$this->source->id => null]);
        $this->assertNotEmpty(app(BankReconciliation::class)->lines($e, $this->account, '2026-11-02'));
        $e['objects']['ChartOfAccounts'][0]['Currency'] = '##';
        try {
            app(BankReconciliation::class)->lines($e, $this->account, '2026-11-02');
            $this->fail();
        } catch (DomainException $error) {
            $this->assertSame('BANK_GL_CURRENCY_UNPROVEN', $error->getMessage());
        }
        $a = clone $this->account;
        $a->currency_code = 'USD';
        $e['objects']['ChartOfAccounts'][0]['Currency'] = 'USD';
        $e['objects']['JournalEntries'] = [['JdtNum' => 9, 'ReferenceDate' => '2026-11-01', 'JournalEntryLines' => [['Line_ID' => 0, 'AccountCode' => 'BANK_GL', 'Debit' => '999999', 'Credit' => '0', 'FCCurrency' => 'USD', 'FCDebit' => '7.25', 'FCCredit' => '0']]]];
        $lines = app(BankReconciliation::class)->lines($e, $a, '2026-11-02');
        $this->assertSame('7.2500', $lines['9:0']['amount']);
        $e['objects']['JournalEntries'][0]['JournalEntryLines'][0]['FCCurrency'] = 'EUR';
        $this->expectExceptionMessage('BANK_GL_CURRENCY_UNPROVEN');
        app(BankReconciliation::class)->lines($e, $a, '2026-11-02');
    }

    public function test_gl_capacity_is_independent_from_bank_capacity_and_stable_after_partial(): void
    {
        $o = $this->objects;
        $o['JournalEntries'][] = ['JdtNum' => 4, 'ReferenceDate' => '2026-11-01', 'JournalEntryLines' => [['Line_ID' => 0, 'AccountCode' => 'BANK_GL', 'Debit' => '100000', 'Credit' => '0'], ['Line_ID' => 1, 'AccountCode' => 'CLEARING', 'Debit' => '0', 'Credit' => '100000']]];
        $this->sap = $this->snapshot($o);
        $w = app(ReconciliationWorkflow::class);
        $this->approvedCase($w->createBank($this->maker, $this->bankInput([['bank_transaction_id' => $this->tx[0]->id, 'gl_key' => '4:0', 'amount' => '75000']])));
        $this->assertSame('75000.0000', app(BankReconciliation::class)->bankConsumed($this->tx[0]->id));
        $this->expectExceptionMessage('BANK_GL_CAPACITY_EXCEEDED');
        $w->createBank($this->maker, $this->bankInput([['bank_transaction_id' => $this->tx[0]->id, 'gl_key' => '4:0', 'amount' => '50000']]));
    }

    public function test_currency_namespace_and_forged_inserted_allocation_fail_closed(): void
    {
        $o = $this->objects;
        $o['ChartOfAccounts'][0]['Currency'] = 'USD';
        $this->sap = $this->snapshot($o);
        try {
            app(ReconciliationWorkflow::class)->createBank($this->maker, $this->bankInput());
            $this->fail();
        } catch (DomainException $e) {
            $this->assertSame('BANK_GL_CURRENCY_UNPROVEN', $e->getMessage());
        }
        $this->sap = $this->snapshot();
        $c = app(ReconciliationWorkflow::class)->createBank($this->maker, $this->bankInput([['bank_transaction_id' => $this->tx[0]->id, 'gl_key' => '2:0', 'amount' => '100000']]));
        $s = $this->approvedCase($c);
        BankAllocation::create(['id' => (string) Str::uuid(), 'reconciliation_snapshot_id' => $s->id, 'bank_transaction_id' => $this->tx[1]->id, 'sap_data_source_id' => $this->source->id, 'journal_key' => '3', 'line_id' => 0, 'currency_code' => 'IDR', 'amount' => '300000']);
        $this->expectExceptionMessage('BANK_ALLOCATION_INTEGRITY');
        app(BankReconciliation::class)->bankConsumed($this->tx[1]->id);
    }
}
