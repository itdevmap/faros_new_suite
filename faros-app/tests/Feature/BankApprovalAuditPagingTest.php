<?php

namespace Tests\Feature;

use App\Services\AuditTrailService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class BankApprovalAuditPagingTest extends TestCase
{
    use DatabaseTransactions;

    public function test_complete_approval_audit_rejects_a_forged_event_beyond_the_first_page(): void
    {
        $audit=app(AuditTrailService::class);
        while(DB::table('audit_events')->count()<1001){$audit->append('qa','qa.audit_page_boundary','audit_probe',after:['reason_code'=>'SYNTHETIC_ROLLBACK_ONLY']);}
        $this->assertTrue($audit->verify());
        $row=(array)DB::table('audit_events')->orderByDesc('sequence')->first();
        $row['id']=(string)Str::uuid();$row['sequence']++;$row['prev_hash']=$row['event_hash'];$row['action']='qa.forged_tail';$row['event_hash']=str_repeat('f',64);
        DB::table('audit_events')->insert($row);
        DB::table('audit_streams')->where('id',1)->update(['sequence'=>$row['sequence'],'head_hash'=>$row['event_hash']]);
        $this->assertFalse($audit->verify(),'A matching head cannot hide an invalid late-page signature.');
    }
}
