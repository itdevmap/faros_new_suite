<?php
namespace Tests\Feature;
use App\Models\{BankMatchCurrent,BankAllocation,AuditEvent};
use App\Services\Reconciliation\BankMatchingState;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\{Artisan,DB};
use Tests\Support\ReconciliationFixture;
use Tests\TestCase;
class LegacyCurrentInitializationV2Test extends TestCase {
    use DatabaseTransactions,ReconciliationFixture;
    public function test_system_initialization_is_scoped_idempotent_unmatched_and_cannot_modify_existing_state():void {
        config(['v2.matching'=>false]);$this->financeFixture();$this->assertSame(0,BankMatchCurrent::where('company_id',$this->company->id)->count());
        $this->assertSame(0,Artisan::call('faros:v2:initialize-current',['--company'=>(string)$this->company->id]));
        $this->assertSame(2,BankMatchCurrent::where('company_id',$this->company->id)->where('matching_status','UNMATCHED')->count());
        $this->assertSame(0,Artisan::call('faros:v2:initialize-current',['--company'=>(string)$this->company->id]));
        $this->assertSame(2,BankMatchCurrent::where('company_id',$this->company->id)->count());
        $this->assertSame(0,BankAllocation::where('sap_data_source_id',$this->source->id)->count());
        foreach(BankMatchCurrent::where('company_id',$this->company->id)->get() as $state){app(BankMatchingState::class)->verify($state);$this->assertNull(AuditEvent::where('action','matching.state_changed')->where('entity_id',$state->bank_transaction_id)->latest('sequence')->first()->actor_id);}
        $this->expectExceptionMessage('BANK_MATCH_SYSTEM_INIT_ONLY');DB::transaction(fn()=>app(BankMatchingState::class)->save(null,$this->tx[0],['matching_status'=>'MATCHED']));
    }
}
