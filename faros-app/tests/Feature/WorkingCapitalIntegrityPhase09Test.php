<?php

namespace Tests\Feature;

use App\Models\CashWorkflow;
use App\Services\Intake\StatementIntake;
use App\Services\WorkingCapital\CashEvidence;
use App\Services\WorkingCapital\CashReportService;
use App\Services\WorkingCapital\CashWorkflowService;
use Carbon\CarbonImmutable;
use DomainException;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Support\ApFixture;
use Tests\Support\ArFixture;
use Tests\Support\ReconciliationFixture;
use Tests\Support\WorkingCapitalFixture;
use Tests\TestCase;

class WorkingCapitalIntegrityPhase09Test extends TestCase
{
    use ApFixture, ArFixture, DatabaseTransactions, ReconciliationFixture, WorkingCapitalFixture;

    protected function setUp(): void
    {
        parent::setUp();
        CarbonImmutable::setTestNow('2026-11-09 10:00:00 Asia/Jakarta');
        $this->cashFixture();
    }

    protected function tearDown(): void
    {
        CarbonImmutable::setTestNow();
        parent::tearDown();
    }

    public function test_reclassification_keeps_both_immutable_versions_but_counts_one_latest(): void
    {
        $svc = app(CashWorkflowService::class);
        $d = ['bank_account_id' => $this->account->id, 'cutoff' => '2026-11-08', 'bank_transaction_id' => $this->tx[1]->id, 'category' => 'ap', 'reason' => 'SYNTHETIC CASH REVIEW', 'request_key' => (string) Str::uuid()];
        $original = $this->cashApprove($svc->create($this->maker, 'classification', $d));
        $d['category'] = 'other_payment';
        $d['request_key'] = (string) Str::uuid();
        $correction = $this->cashApprove($svc->create($this->maker, 'classification', $d));
        $count = 0;
        $r = app(CashReportService::class)->actual($this->account, '2026-11-02', '2026-11-08', '2026-11-09', $count);
        $this->assertTrue($r['complete']);
        $this->assertSame('0.0000', $r['ap']);
        $this->assertSame('-300000.0000', $r['other_net']);
        $this->assertSame(2, DB::table('cash_actual_classifications')->where('bank_transaction_id', $this->tx[1]->id)->count());
        $this->assertSame($original->cash_workflow_id, $correction->payload['input']['namespace']['revision_of_id']);
    }

    public function test_genuine_empty_closed_week_is_zero_and_resync_preserves_unchanged_bank_proof(): void
    {
        $this->cashApprove(app(CashWorkflowService::class)->create($this->maker, 'budget', $this->cashInput()));
        CarbonImmutable::setTestNow('2026-11-16 10:00:00 Asia/Jakarta');
        $this->sap = $this->snapshot($this->objects, '2026-10-31', '2026-11-15');
        $this->cashStatement("#FAROS QA STATEMENT\n#Account: QA00001234\n#Currency: IDR\n#Period Start: 2026-11-09\n#Period End: 2026-11-15\n#Opening Balance: 900000\n#Closing Balance: 900000\n#No Transactions: true\nDate,Reference,Description,Debit,Credit,Balance\n");
        $svc = app(CashReportService::class);
        $r = $svc->calculate($svc->parameters($this->maker, $this->cashParameters(['as_of' => '2026-11-16', 'weeks' => 1])));
        $a = $r['rows'][0]['actual'];
        $this->assertTrue($a['complete']);
        $this->assertSame('0.0000', $a['ar']);
        $this->assertSame('0.0000', $a['ap']);
        $this->assertSame('900000.0000', $r['rows'][0]['ending']);
        $this->assertSame('200000.0000', app(CashEvidence::class)->matched($this->tx[0], '2026-11-15')['amount']);
    }

    public function test_duplicate_bank_gl_mapping_cannot_double_group_cash(): void
    {
        $data = ['company_id' => $this->company->id, 'sap_data_source_id' => $this->source->id, 'environment' => 'Testing',
            'bank_code' => 'QA_COPY', 'account_number' => 'QA99999999', 'currency_code' => 'IDR', 'gl_account' => 'BANK_GL'];
        try {
            app(StatementIntake::class)->account($this->admin, $data);
            $this->fail('Intake allowed a second active account for the same GL.');
        } catch (DomainException $error) {
            $this->assertSame('INTAKE_ACTIVE_GL_DUPLICATE', $error->getMessage());
        }
        $legacy = $this->account->replicate()->forceFill($data + [
            'last_four' => '9999', 'account_hash' => StatementIntake::accountHash($data),
        ]);
        $legacy->save();
        $cut = app(CashEvidence::class)->cutoff($this->account->id, '2026-11-08');
        $this->assertSame('INVALID_MASTER', $cut['quality']);
        $this->assertNull($cut['balance']);
        $this->assertSame('CASH_BANK_GL_MAPPING_AMBIGUOUS', $cut['reason']);
    }

    public function test_raw_reviewer_state_tampering_and_source_version_changes_are_rejected(): void
    {
        $svc = app(CashWorkflowService::class);
        $w = $svc->create($this->maker, 'budget', $this->cashInput());
        $svc->transition($this->maker, $w->id, 'submit', 1);
        $svc->transition($this->reviewer, $w->id, 'review', 2);
        DB::table('cash_workflows')->where('id', $w->id)->update(['reviewer_id' => $this->approver->id]);
        try {
            app(CashEvidence::class)->workflow($w->fresh());
            $this->fail('Forged reviewer accepted');
        } catch (DomainException $e) {
            $this->assertSame('CASH_WORKFLOW_ACTOR_INTEGRITY', $e->getMessage());
        }
        $other = $svc->create($this->maker, 'budget', $this->cashInput(['week_start' => '2026-11-16']));
        $this->source->increment('version');
        try {
            $svc->transition($this->maker, $other->id, 'submit', 1);
            $this->fail('Stale source accepted');
        } catch (DomainException $e) {
            $this->assertSame('CASH_MASTER_CHANGED', $e->getMessage());
        }
    }

    public function test_unproven_invoice_and_exact_money_precision_cannot_be_approved(): void
    {
        $svc = app(CashWorkflowService::class);
        $line = $this->cashLine();
        $line['invoice_key'] = '10';
        try {
            $svc->create($this->maker, 'budget', $this->cashInput(['lines' => [$line]]));
            $this->fail('Settled invoice planned');
        } catch (DomainException $e) {
            $this->assertSame('CASH_PLAN_OUTSTANDING_UNKNOWN', $e->getMessage());
        }
        foreach (['-1', '0.00001', '10000000000000000', '1e4'] as $money) {
            try {
                $svc->create($this->maker, 'budget', $this->cashInput(['budget_ar' => $money]));
                $this->fail('Invalid money accepted');
            } catch (DomainException) {
                $this->assertTrue(true);
            }
        }
        $this->assertSame(0, CashWorkflow::where('company_id', $this->company->id)->count());
    }

    public function test_large_plan_input_is_bounded_before_nested_validation_or_database_work(): void
    {
        foreach ([1000, 10000, 100000] as $count) {
            try {
                app(CashWorkflowService::class)->create($this->maker, 'budget', $this->cashInput(['lines' => array_fill(0, $count, [])]));
                $this->fail('Unbounded plan input accepted');
            } catch (DomainException $ex) {
                $this->assertSame('CASH_PLAN_LINE_LIMIT', $ex->getMessage());
            }
        }
        $this->assertSame(0, CashWorkflow::where('company_id', $this->company->id)->count());
    }
}
