<?php

namespace Tests\Feature;

use App\Models\{BankAllocation, BankMatchResult, BankMatchingRun, BankStatement, BankTransaction, ReconciliationCase};
use App\Services\Intake\StatementIntake;
use App\Services\Parsing\{StatementParsing, StatementWorkflow};
use App\Services\Reconciliation\{BankMatchingAutomation, ReconciliationWorkflow, SmartBankMatching};
use App\Services\Sap\SapRegistry;
use DomainException;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Str;
use Tests\Support\ReconciliationFixture;
use Tests\TestCase;

class BankProductionCandidateReadTest extends TestCase
{
    use DatabaseTransactions, ReconciliationFixture;

    protected function setUp(): void
    {
        parent::setUp();
        config(['v2.matching' => true, 'v2.matching_workbench' => true, 'sap.production_enabled' => true]);
        $this->financeFixture();
        $this->source = app(SapRegistry::class)->create($this->admin, ['company_id' => $this->company->id, 'environment' => 'Production', 'company_db' => 'SYNTHETIC_PRODUCTION_BANK', 'base_url' => 'https://erp.example.invalid:50000/b1s/v2'], ['username' => 'synthetic-reader', 'password' => 'synthetic-only']);
        app(SapRegistry::class)->active($this->admin, $this->source->id, true);
        $this->source->refresh();
        config(['sap.local_currencies.'.$this->source->id => 'IDR']);
        foreach ($this->objects['JournalEntries'] as &$journal) {
            $journal += ['OriginalJournal' => 'ttJournalEntry', 'Original' => $journal['JdtNum'], 'UseAutoStorno' => 'tNO', 'StornoDate' => null];
        }
        unset($journal);
        $this->sap = $this->snapshot($this->objects, '2026-10-20', '2026-11-02');
        $this->account = app(StatementIntake::class)->account($this->admin, ['company_id' => $this->company->id, 'sap_data_source_id' => $this->source->id, 'environment' => 'Production', 'bank_code' => 'QA_BANK', 'account_number' => 'QA00001234', 'currency_code' => 'IDR', 'gl_account' => 'BANK_GL']);
        // Exercise the Production contract ONLY in TestDatabaseGuard's isolated
        // database. The existing explicitly-marked Testing fixture remains rejected
        // in Production; this headerless contract has its own QA account/source.
        $contract = tempnam(sys_get_temp_dir(), 'faros-bank-production-contract-');
        file_put_contents($contract, preg_replace('/^#FAROS SYNTHETIC STATEMENT - TEST ONLY\R/', '', file_get_contents(resource_path('fixtures/parsing/statement-valid.csv'))));
        try { $intake = app(StatementIntake::class)->upload($this->maker, $this->account->id, $contract, 'qa-production-contract.csv'); }
        finally { unlink($contract); }
        app(StatementIntake::class)->scan($intake->id);
        $parse = app(StatementParsing::class)->request($this->maker, $intake->id, ['request_key' => (string) Str::uuid()]);
        app(StatementParsing::class)->execute($parse->id);
        $statement = BankStatement::where('statement_parse_run_id', $parse->id)->sole();
        $workflow = app(StatementWorkflow::class);
        $workflow->submit($this->maker, $statement->id, $statement->version); $statement->refresh();
        $workflow->review($this->reviewer, $statement->id, $statement->version); $statement->refresh();
        $workflow->approve($this->approver, $statement->id, $statement->version);
        $this->tx = BankTransaction::where('bank_account_id', $this->account->id)->orderBy('transaction_date')->get()->all();
    }

    private function input(): array
    {
        return ['bank_account_id' => $this->account->id, 'sap_snapshot_id' => $this->sap->id, 'cutoff' => '2026-11-02', 'request_key' => (string) Str::uuid()];
    }

    public function test_production_candidates_are_provisional_and_cannot_bypass_independent_review(): void
    {
        $cases = ReconciliationCase::count(); $allocations = BankAllocation::count();
        $engine = app(SmartBankMatching::class); $input = $this->input();
        $run = $engine->request($this->maker, $input);
        $this->assertSame($run->id, $engine->request($this->maker, $input)->id);
        $engine->execute($run->id);
        $this->assertSame('completed', $run->fresh()->status, $run->fresh()->error_code ?? '');
        $this->assertSame(2, BankMatchResult::where('bank_matching_run_id', $run->id)->count());
        $this->assertSame($cases, ReconciliationCase::count());
        $this->assertSame($allocations, BankAllocation::count());
        $this->assertFalse(app(BankMatchingAutomation::class)->available($this->source->id));
        $result = BankMatchResult::where('bank_matching_run_id', $run->id)->where('reason_code', 'UNIQUE_EXACT_PROVISIONAL')->firstOrFail();
        $case = $engine->accept($this->maker, [$result->id], (string) Str::uuid());
        $workflow = app(ReconciliationWorkflow::class);
        $workflow->transition($this->maker, $case->id, 'submit', $case->version); $case->refresh();
        $this->give($this->maker, 'finance_supervisor');
        $this->expectExceptionMessage('RECON_INDEPENDENCE_REQUIRED');
        $workflow->transition($this->maker, $case->id, 'review', $case->version);
    }

    public function test_disabled_production_refuses_candidate_request(): void
    {
        foreach ([false, 'true', 'false', 1, null] as $value) {
            config(['sap.production_enabled' => $value]);
            try {
                app(SmartBankMatching::class)->request($this->maker, $this->input());
                $this->fail('Disabled or malformed Production switch must reject candidate creation.');
            } catch (DomainException $e) {
                $this->assertSame('BANK_MATCH_NAMESPACE_OR_CUTOFF', $e->getMessage());
            }
        }
    }

    public function test_publication_can_match_production_without_requesting_single_actor_financial_approval():void
    {
        config(['v2.automatic_approval'=>true]);$this->give($this->maker,'system_admin');
        $automation=app(BankMatchingAutomation::class);$automation->configure($this->maker,true);
        $this->assertFalse($automation->available($this->source->id));
        $automation->published($this->source->id,$this->account->id);
        $run=BankMatchingRun::where('bank_account_id',$this->account->id)->sole();
        app(SmartBankMatching::class)->execute($run->id);$this->assertSame('completed',$run->fresh()->status);
        $this->assertDatabaseMissing('audit_events',['action'=>'matching.automation_requested','entity_id'=>$run->id]);
        $this->assertSame(0,ReconciliationCase::where('sap_data_source_id',$this->source->id)->count());
        $this->assertSame(0,BankAllocation::where('sap_data_source_id',$this->source->id)->count());
    }

    public function test_disabling_production_after_enqueue_refuses_execution(): void
    {
        $engine = app(SmartBankMatching::class);
        $run = $engine->request($this->maker, $this->input());
        config(['sap.production_enabled' => false]);
        $engine->execute($run->id);
        $this->assertSame('failed', $run->fresh()->status);
        $this->assertSame('BANK_MATCH_SOURCE_CHANGED', $run->fresh()->error_code);
        $this->assertSame(0, BankMatchResult::where('bank_matching_run_id', $run->id)->count());
    }

    public function test_production_workbench_offers_candidate_analysis_without_autoapproval_or_get_mutation(): void
    {
        $this->actingAs($this->maker)->post('/context/source', ['source_choice' => 'sap:'.$this->source->id]);
        $count = \Illuminate\Support\Facades\DB::table('bank_matching_runs')->where('sap_data_source_id', $this->source->id)->count();
        $url = '/workspace/bank?'.http_build_query(['mode' => 'operational', 'tab' => 'Matching', 'account_id' => $this->account->id, 'snapshot_id' => $this->sap->id, 'cutoff' => '2026-11-02']);
        $this->get($url)->assertOk()->assertSee('Analisis Kandidat SAP')->assertSee('Belum dianalisis')->assertSee('data-auto-enabled="0"', false);
        $this->assertSame($count, \Illuminate\Support\Facades\DB::table('bank_matching_runs')->where('sap_data_source_id', $this->source->id)->count());
    }
}
