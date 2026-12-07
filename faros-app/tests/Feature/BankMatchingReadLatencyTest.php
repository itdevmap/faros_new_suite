<?php

namespace Tests\Feature;

use App\Models\AuditEvent;
use App\Services\AuditTrailService;
use App\Services\Reconciliation\{BankReferenceException, BankMatchingWorkbench, BankWorkspaceSummary};
use DomainException;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\Support\ReconciliationFixture;
use Tests\TestCase;

class BankMatchingReadLatencyTest extends TestCase
{
    use DatabaseTransactions, ReconciliationFixture;

    protected function setUp(): void
    {
        parent::setUp();
        $this->financeFixture();
        config(['v2.matching'=>true, 'v2.matching_workbench'=>true, 'v2.automatic_approval'=>false]);
    }

    public function test_read_only_workbench_and_summary_authenticate_policy_without_exclusive_locks(): void
    {
        app(BankReferenceException::class)->configure($this->admin, true);
        $queries=[];
        DB::listen(function($q)use(&$queries){$queries[]=$q->sql;});
        $transactions=\App\Models\BankTransaction::where('bank_account_id',$this->account->id)->paginate(15);
        $w=app(BankMatchingWorkbench::class)->data($this->maker,$this->account,$this->sap->id,'2026-11-02',$transactions,$transactions->first());
        $summary=app(BankWorkspaceSummary::class)->read($this->maker,$this->account,$this->sap,'2026-11-02');
        $this->assertTrue($w['referenceException']['definition']['enabled']);
        $this->assertTrue($summary['verified']);
        $this->assertSame(2,$summary['counts']['total']);
        $this->assertSame([],array_values(array_filter($queries,fn($q)=>str_contains($q,'for update'))));
        $this->assertSame(0,\App\Models\BankAllocation::where('sap_data_source_id',$this->source->id)->count());
    }

    public function test_financial_current_check_retains_stream_lock_and_rejects_revised_policy(): void
    {
        $service=app(BankReferenceException::class);
        $old=$service->configure($this->admin,true);
        $queries=[];DB::listen(function($q)use(&$queries){$queries[]=$q->sql;});
        $service->assertCurrent($old);
        $this->assertNotEmpty(array_filter($queries,fn($q)=>str_contains($q,'audit_streams')&&str_contains($q,'for update')));
        $this->assertNotEmpty(array_filter($queries,fn($q)=>str_contains($q,'audit_events')&&str_contains($q,'for update')));
        $service->configure($this->admin,false);
        $this->expectExceptionMessage('BANK_REFERENCE_EXCEPTION_CHANGED');
        $service->assertCurrent($old);
    }

    public function test_nonlocking_proof_still_rejects_forged_definition(): void
    {
        $service=app(BankReferenceException::class);$bound=$service->configure($this->admin,true);
        $bound['definition']['enabled']=false;
        $this->expectExceptionMessage('BANK_REFERENCE_EXCEPTION_INTEGRITY');
        $service->verify($bound);
    }

    public function test_audit_takes_foreign_key_locks_before_stream_and_authenticates_result(): void
    {
        $queries=[];DB::listen(function($q)use(&$queries){$queries[]=$q->sql;});
        $audit=app(AuditTrailService::class);
        $id=$audit->append('qa','qa.bank_read_lock_order','qa',actorId:$this->maker->id,companyId:$this->company->id,after:['reason_code'=>'ROLLBACK_ONLY_FK_ORDER_REGRESSION']);
        $positions=[];
        foreach($queries as $i=>$q){foreach(['users','companies','audit_streams'] as $t){if(str_contains($q,'`'.$t.'`')&&(str_contains($q,'lock in share mode')||str_contains($q,'for update')))$positions[$t]??=$i;}}
        $this->assertLessThan($positions['audit_streams'],$positions['users']);
        $this->assertLessThan($positions['audit_streams'],$positions['companies']);
        $this->assertTrue($audit->authenticate($id));
        $this->assertTrue($audit->verify());
        $this->assertSame($this->maker->id,AuditEvent::findOrFail($id)->actor_id);
    }
}
