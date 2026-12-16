<?php

namespace Tests\Feature;

use App\Models\{BankAllocation, BankMatchCandidate, BankMatchResult, ReconciliationCase, StatementParseRun};
use App\Services\AuditTrailService;
use App\Services\Reconciliation\SmartBankMatching;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Http;
use Illuminate\Http\Client\Factory;
use Tests\Support\ReconciliationFixture;
use Tests\TestCase;

class BankAccountCurrencyMatchingTest extends TestCase
{
    use DatabaseTransactions, ReconciliationFixture;

    public function test_matching_uses_registered_currency_without_duplicate_source_currency_configuration(): void
    {
        config(['v2.matching'=>true]);
        $this->financeFixture();
        $this->objects['JournalEntries'][1] += ['OriginalJournal'=>'ttReceipt','Original'=>20,'UseAutoStorno'=>'tNO','StornoDate'=>null];
        $this->objects['IncomingPayments'][0] += ['TransferAccount'=>'BANK_GL','TransferSum'=>'200000','TransferSumFC'=>'0'];
        $this->sap=$this->snapshot($this->objects,'2026-10-20','2026-11-02');
        config(['sap.local_currencies.'.$this->source->id=>null]);
        Http::swap(new Factory);
        Http::preventStrayRequests();
        $engine=app(SmartBankMatching::class);
        $input=['bank_account_id'=>$this->account->id,'sap_snapshot_id'=>$this->sap->id,'cutoff'=>'2026-11-02'];
        $run=$engine->refresh($this->maker,$input);
        $this->assertSame($run->id,$engine->refresh($this->maker,$input)->id);
        $engine->execute($run->id);
        $run->refresh();
        $this->assertSame('completed',$run->status,$run->error_code??'');
        $this->assertSame(2,$run->processed);
        $this->assertSame(2,$run->total);
        $results=BankMatchResult::where('bank_matching_run_id',$run->id)->get();
        $this->assertCount(2,$results);
        foreach($results as $result) $this->assertSame($this->source->id,$engine->resultIntegrity($result)['source_id']);
        $details=BankMatchCandidate::whereIn('bank_match_result_id',$results->pluck('id'))->get()->map(fn($c)=>array_intersect_key($c->payload,array_flip(['hard_constraints','relationship_reasons','amount_basis'])))->all();
        $this->assertSame(1,$results->where('reason_code','UNIQUE_EXACT_PROVISIONAL')->count(),json_encode(['reasons'=>$results->pluck('reason_code')->all(),'candidates'=>$details]));
        $candidate=BankMatchCandidate::whereIn('bank_match_result_id',$results->pluck('id'))->where('eligible',true)->sole();
        $this->assertSame('IDR',$candidate->payload['currency']);
        $this->assertSame('local',$candidate->payload['amount_basis']);
        $this->assertTrue($candidate->payload['relationship_proven']);
        $this->assertSame(0,BankAllocation::where('sap_data_source_id',$this->source->id)->count());
        $this->assertSame(0,ReconciliationCase::where('bank_account_id',$this->account->id)->count());
        $this->assertTrue(app(AuditTrailService::class)->verify());
        // Fixtures fake SAP registration; matching reads retained evidence only.
        $this->assertSame('IDR',$this->account->currency_code);
        Http::assertNothingSent();
        // File metadata is cross-checked against identity and cannot overwrite it.
        $parsed=StatementParseRun::findOrFail($this->statement->statement_parse_run_id)->result;
        $parsed['metadata']['currency']='USD';
        $validation=app(\App\Services\Parsing\StatementValidation::class)->check($this->account,$parsed,$parsed['rows']);
        $this->assertFalse($validation['checks']['currency']);
        $this->assertFalse($validation['validated']);
        $this->assertSame('IDR',$this->account->fresh()->currency_code);
    }
}
