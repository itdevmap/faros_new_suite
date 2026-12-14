<?php
namespace Tests\Feature;

use App\Jobs\ParseStatement;
use App\Models\{AuditEvent,BankStatement,Role,User};
use App\Services\{AuditTrailService,SecurityAdministration,SecurityCatalog};
use App\Services\Intake\{MalwareScanner,StatementIntake};
use App\Services\Parsing\{MaybankCsvLayout,StatementEvidence,StatementParsing,RowInventory};
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\{DB,Http,Queue,Storage};
use Illuminate\Support\Str;
use Tests\TestCase;

class MaybankLayoutWorkflowTest extends TestCase
{
    use DatabaseTransactions;
    private User $maker; private $account; private $import;
    protected function setUp(): void
    {
        parent::setUp();Queue::fake();Storage::fake('statements');Http::preventStrayRequests();config(['v2.inventory'=>true]);
        app(SecurityCatalog::class)->install();$admin=User::factory()->create();$this->maker=User::factory()->create();
        foreach([[$admin,'system_admin'],[$this->maker,'finance_staff']] as [$u,$role])DB::table('user_roles')->insert(['user_id'=>$u->id,'role_id'=>Role::where('code',$role)->value('id')]);
        $c=app(SecurityAdministration::class)->company($admin,['company_code'=>'MAYBANK_LAYOUT_QA','company_name'=>'Synthetic Maybank layout']);
        app(SecurityAdministration::class)->grantCompany($admin,$this->maker->id,$c->id,true,false);
        $this->account=app(StatementIntake::class)->account($admin,['company_id'=>$c->id,'environment'=>'Testing','bank_code'=>'MAYBANK','account_number'=>'1234567890','currency_code'=>'IDR']);
        $this->mock(MalwareScanner::class)->shouldReceive('scan')->andReturn('clean');$path=tempnam(sys_get_temp_dir(),'maybank-workflow-');
        try{file_put_contents($path,MaybankHeaderlessParsingTest::csv([MaybankHeaderlessParsingTest::cells()]));$this->import=app(StatementIntake::class)->upload($this->maker,$this->account->id,$path,'synthetic-maybank.csv');}finally{unlink($path);}
        app(StatementIntake::class)->scan($this->import->id);
    }
    private function input(): array {return ['request_key'=>(string)Str::uuid(),'mapping'=>['mode'=>'auto','layout'=>MaybankCsvLayout::NAME,'layout_confirmed'=>true]];}
    public function test_confirmed_mapping_is_signed_repeat_safe_inventory_complete_and_auto_submitted_only(): void
    {
        $input=$this->input();$p=app(StatementParsing::class);$r=$p->request($this->maker,$this->import->id,$input);
        $this->assertSame($r->id,$p->request($this->maker,$this->import->id,$input)->id);
        $event=AuditEvent::where('entity_id',$r->id)->where('action','parse.layout_confirmed')->sole();
        $this->assertTrue(app(AuditTrailService::class)->authenticate($event->id));(new ParseStatement($r->id))->handle();
        $this->assertSame('completed',$r->fresh()->status);$s=BankStatement::where('statement_parse_run_id',$r->id)->sole();
        $this->assertTrue(app(StatementEvidence::class)->check($s)['validation']['validated']);$this->assertSame('submitted',$s->status);$this->assertNull($s->approved_at);
        $counts=app(RowInventory::class)->counts($r->id);$this->assertSame(1,$counts['ACCEPTED']??$counts['accepted']??null);
        $url='/workspace/statements?'.http_build_query(['mode'=>'operational','environment'=>'Testing','tab'=>'Review & Approval','statement_id'=>$s->id]);
        $this->actingAs($this->maker)->get($url)->assertOk()->assertSee('data-layout-provenance',false);
        Http::assertNothingSent();
    }
    public function test_missing_confirmation_is_rejected_before_dispatch(): void
    {
        $input=$this->input();unset($input['mapping']['layout_confirmed']);$this->expectException(\Illuminate\Validation\ValidationException::class);
        app(StatementParsing::class)->request($this->maker,$this->import->id,$input);
    }
    public function test_wrong_bank_cannot_opt_into_layout(): void
    {
        $this->account->update(['bank_code'=>'OTHER_BANK']);$this->expectException(\Illuminate\Validation\ValidationException::class);
        app(StatementParsing::class)->request($this->maker,$this->import->id,$this->input());
    }
    public function test_forged_layout_audit_does_not_pass_evidence(): void
    {
        $r=app(StatementParsing::class)->request($this->maker,$this->import->id,$this->input());
        $event=AuditEvent::where('entity_id',$r->id)->where('action','parse.layout_confirmed')->sole();
        $this->partialMock(AuditTrailService::class)->shouldReceive('authenticate')->with($event->id)->andReturn(false);
        $this->expectExceptionMessage('PARSER_LAYOUT_EVIDENCE_INVALID');app(MaybankCsvLayout::class)->assertEvidence($r);
    }
}
