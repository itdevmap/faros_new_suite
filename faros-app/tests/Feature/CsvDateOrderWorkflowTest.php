<?php

namespace Tests\Feature;

use App\Models\{AuditEvent,BankAccount,BankStatement,Role,StatementParseRun,User};
use App\Services\{AuditTrailService,SecurityAdministration,SecurityCatalog};
use App\Services\Intake\{MalwareScanner,StatementIntake};
use App\Services\Parsing\{StatementEvidence,StatementParsing};
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\{DB,Http,Queue,Storage};
use Illuminate\Support\Str;
use Tests\TestCase;

class CsvDateOrderWorkflowTest extends TestCase
{
    use DatabaseTransactions;
    private User $maker;
    private BankAccount $account;
    private string $importId;

    protected function setUp():void
    {
        parent::setUp();Queue::fake();Http::preventStrayRequests();Storage::fake('statements');config(['v2.inventory'=>true]);
        app(SecurityCatalog::class)->install();
        $admin=User::factory()->create();$this->maker=User::factory()->create();
        foreach([[$admin,'system_admin'],[$this->maker,'finance_staff']] as [$u,$role]){
            DB::table('user_roles')->insert(['user_id'=>$u->id,'role_id'=>Role::where('code',$role)->value('id')]);
        }
        $company=app(SecurityAdministration::class)->company($admin,['company_code'=>'CSV_DATE_QA','company_name'=>'Synthetic CSV date QA']);
        app(SecurityAdministration::class)->grantCompany($admin,$this->maker->id,$company->id,true,false);
        $this->account=app(StatementIntake::class)->account($admin,['company_id'=>$company->id,'environment'=>'Testing','bank_code'=>'QA_BANK','account_number'=>'QA00001234','currency_code'=>'IDR']);
        $this->mock(MalwareScanner::class)->shouldReceive('scan')->andReturn('clean');
        $csv=str_replace(['01/11/2026 - 16/11/2026','02/11','13/11'],['01/12/2026 - 10/12/2026','02/12','09/12'],file_get_contents(resource_path('fixtures/parsing/statement-bca-layout-synthetic.csv')));
        $path=tempnam(sys_get_temp_dir(),'faros-date-workflow-');
        try{file_put_contents($path,$csv);$i=app(StatementIntake::class)->upload($this->maker,$this->account->id,$path,'synthetic.csv');$this->importId=$i->id;app(StatementIntake::class)->scan($i->id);}finally{unlink($path);}
    }

    private function request(?string $key=null):StatementParseRun
    {
        return app(StatementParsing::class)->request($this->maker,$this->importId,['request_key'=>$key??(string)Str::uuid(),'mapping'=>['mode'=>'auto','date_order'=>'dmy']]);
    }

    public function test_organization_default_is_signed_idempotent_and_completes_ambiguous_dates(): void
    {
        $input=['request_key'=>(string)Str::uuid()];
        $svc=app(StatementParsing::class);$r=$svc->request($this->maker,$this->importId,$input);
        $this->assertSame('dmy',$r->mapping['date_order']);
        $this->assertSame($r->id,$svc->request($this->maker,$this->importId,$input)->id);
        $e=AuditEvent::where('entity_id',$r->id)->where('action','parse.date_order_confirmed')->sole();
        $this->assertSame('ORGANIZATION_DATE_POLICY',$e->after_data['reason_code']);
        $this->assertTrue(app(AuditTrailService::class)->authenticate($e->id));
        $svc->execute($r->id);
        $this->assertSame('completed',$r->fresh()->status);
        $s=BankStatement::where('statement_parse_run_id',$r->id)->sole();
        $this->assertTrue(app(StatementEvidence::class)->check($s)['validation']['validated']);
        $this->assertSame('2026-12-10',$s->period_end);
        $this->assertNull($s->approved_at);
    }

    public function test_explicit_auto_keeps_ambiguity_guard_and_actionable_progress(): void
    {
        $svc=app(StatementParsing::class);
        $r=$svc->request($this->maker,$this->importId,['request_key'=>(string)Str::uuid(),'mapping'=>['mode'=>'auto','date_order'=>'auto']]);
        $svc->execute($r->id);$r->refresh();
        $this->assertSame('PARSER_DATE_AMBIGUOUS',$r->error_code);
        $p=app(\App\Services\Parsing\ParsingProgress::class)->forRun($r);
        $this->assertStringContainsString('DD/MM/YYYY',$p['recovery_message']);
        $this->assertSame(0,$p['validation_percent']);
        $this->assertFalse(BankStatement::where('statement_parse_run_id',$r->id)->exists());
    }

    public function test_confirmed_mapping_is_idempotent_signed_and_does_not_approve():void
    {
        $key=(string)Str::uuid();$r=$this->request($key);
        $this->assertSame($r->id,$this->request($key)->id);
        $e=AuditEvent::where('entity_id',$r->id)->where('action','parse.date_order_confirmed')->sole();
        $this->assertTrue(app(AuditTrailService::class)->authenticate($e->id));
        app(StatementParsing::class)->execute($r->id);
        $this->assertSame('completed',$r->fresh()->status,$r->fresh()->error_code??'');
        $s=BankStatement::where('statement_parse_run_id',$r->id)->sole();
        $this->assertSame('2026-12-10',$s->period_end);
        $this->assertTrue(app(StatementEvidence::class)->check($s)['validation']['validated']);
        $this->assertSame('draft',$s->status);$this->assertNull($s->approved_at);
        $progress=view('workspace.operations.parse-progress',['progressRun'=>$r->fresh()])->render();
        $this->assertStringContainsString(route('parsing.inventory',['module'=>'statements','run'=>$r->id]),$progress);
        Http::assertNothingSent();
    }

    public function test_tampered_pending_mapping_cannot_be_executed_as_confirmed():void
    {
        $r=$this->request();$mapping=$r->mapping;$mapping['date_order']='mdy';$r->update(['mapping'=>$mapping]);
        app(StatementParsing::class)->execute($r->id);
        $this->assertSame('failed',$r->fresh()->status);
        $this->assertSame('PARSER_DATE_ORDER_EVIDENCE_INVALID',$r->fresh()->error_code);
        $this->assertFalse(BankStatement::where('statement_parse_run_id',$r->id)->exists());
    }

    public function test_completed_mapping_is_immutable_and_forged_mapping_fails_confirmation_proof():void
    {
        $r=$this->request();app(StatementParsing::class)->execute($r->id);$r->refresh();
        $s=BankStatement::where('statement_parse_run_id',$r->id)->sole();
        $mapping=$r->mapping;unset($mapping['date_order']);
        try {
            $r->update(['mapping'=>$mapping]);$this->fail('Completed mapping must be immutable');
        } catch(\Illuminate\Database\QueryException $error) {
            $this->assertStringContainsString('Completed parsing evidence is immutable',$error->getMessage());
        }
        $this->assertTrue(app(StatementEvidence::class)->check($s)['validation']['validated']);
        $copy=clone $r;$copy->mapping=$mapping;
        $this->expectExceptionMessage('PARSER_DATE_ORDER_EVIDENCE_INVALID');
        app(StatementParsing::class)->assertDateOrderEvidence($copy);
    }

    public function test_invalid_format_is_rejected_before_queueing():void
    {
        $this->expectException(\Illuminate\Validation\ValidationException::class);
        app(StatementParsing::class)->request($this->maker,$this->importId,['request_key'=>(string)Str::uuid(),'mapping'=>['mode'=>'auto','date_order'=>'guess']]);
    }

    public function test_unauthorized_actor_cannot_confirm_dates_or_request_parsing():void
    {
        $other=User::factory()->create();
        $this->expectException(\Illuminate\Auth\Access\AuthorizationException::class);
        app(StatementParsing::class)->request($other,$this->importId,['request_key'=>(string)Str::uuid(),'mapping'=>['mode'=>'auto','date_order'=>'dmy']]);
    }

    public function test_manual_mapping_cannot_claim_automatic_date_confirmation():void
    {
        $this->expectException(\Illuminate\Validation\ValidationException::class);
        app(StatementParsing::class)->request($this->maker,$this->importId,['request_key'=>(string)Str::uuid(),'mapping'=>['mode'=>'manual','date_order'=>'dmy']]);
    }

    public function test_legacy_mapping_without_confirmation_needs_no_new_confirmation_evidence():void
    {
        $legacy=(new StatementParseRun)->forceFill(['id'=>(string)Str::uuid(),'mapping'=>[]]);
        app(StatementParsing::class)->assertDateOrderEvidence($legacy);
        $this->assertSame([],$legacy->mapping);
    }

    public function test_jatim_totals_footer_is_signed_context_and_only_real_rows_are_accepted():void
    {
        $i=app(StatementIntake::class)->upload($this->maker,$this->account->id,resource_path('fixtures/parsing/statement-jatim-layout-synthetic.csv'),'jatim-synthetic.csv');
        app(StatementIntake::class)->scan($i->id);
        $r=app(StatementParsing::class)->request($this->maker,$i->id,['request_key'=>(string)Str::uuid(),'mapping'=>['mode'=>'auto','date_order'=>'dmy']]);
        app(StatementParsing::class)->execute($r->id);
        $this->assertSame('completed',$r->fresh()->status,$r->fresh()->error_code??'');
        $s=BankStatement::where('statement_parse_run_id',$r->id)->sole();
        $this->assertTrue(app(StatementEvidence::class)->check($s)['validation']['validated']);
        $inventory=app(\App\Services\Parsing\RowInventory::class);
        $counts=$inventory->counts($r->id);
        $this->assertSame(2,$counts['identified']);$this->assertSame(2,$counts['accepted']);
        $this->assertSame(0,$counts['rejected']);$this->assertSame(0,$counts['unresolved']);
        $footer=\App\Models\StatementImportRow::where('statement_parse_run_id',$r->id)->where('source_row',11)->sole();
        $this->assertSame('CONTEXT',$footer->record_kind);$this->assertSame('NON_TRANSACTION',$footer->disposition);
        $this->assertSame('200.00',$footer->payload['raw_cells'][7]);
        $this->assertSame(11,$inventory->view($this->maker,$r->id)['rows']->total());
        $this->assertSame('draft',$s->status);$this->assertNull($s->approved_at);
        Http::assertNothingSent();
    }
}
