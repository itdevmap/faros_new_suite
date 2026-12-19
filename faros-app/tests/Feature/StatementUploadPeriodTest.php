<?php
namespace Tests\Feature;

use App\Jobs\{ParseStatement,ScanStatement};
use App\Models\{AuditEvent,BankAccount,BankStatement,Role,StatementParseRun,User};
use App\Services\{AuditTrailService,SecurityAdministration,SecurityCatalog};
use App\Services\Intake\{MalwareScanner,StatementIntake};
use App\Services\Parsing\{StatementEvidence,StatementParsing,StatementUploadPeriod};
use DomainException;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\{DB,Http,Queue,Storage};
use Illuminate\Support\Str;
use Tests\TestCase;

class StatementUploadPeriodTest extends TestCase
{
    use DatabaseTransactions;
    private User $maker;
    private BankAccount $account;

    protected function setUp(): void
    {
        parent::setUp();Queue::fake();Http::preventStrayRequests();Storage::fake('statements');config(['v2.inventory'=>true]);
        app(SecurityCatalog::class)->install();$admin=User::factory()->create();$this->maker=User::factory()->create();
        foreach([[$admin,'system_admin'],[$this->maker,'finance_staff']] as [$u,$role])DB::table('user_roles')->insert(['user_id'=>$u->id,'role_id'=>Role::where('code',$role)->value('id')]);
        $c=app(SecurityAdministration::class)->company($admin,['company_code'=>'UPLOAD_PERIOD_QA','company_name'=>'Synthetic upload period QA']);
        app(SecurityAdministration::class)->grantCompany($admin,$this->maker->id,$c->id,true,false);
        $this->account=app(StatementIntake::class)->account($admin,['company_id'=>$c->id,'environment'=>'Testing','bank_code'=>'QA','account_number'=>'QA00001234','currency_code'=>'IDR']);
        $this->mock(MalwareScanner::class)->shouldReceive('scan')->andReturn('clean');
    }

    private function upload(bool $missing=true,array $period=['start'=>'2026-11-01','end'=>'2026-11-02']): \App\Models\StatementImport
    {
        $csv=file_get_contents(base_path('tests/Fixtures/bank-documents/parsing/statement-valid.csv'));
        if($missing)$csv=preg_replace('/^#Period (?:Start|End):[^\r\n]*\R/m','',$csv);
        $path=tempnam(sys_get_temp_dir(),'faros-upload-period-');
        try{file_put_contents($path,$csv);return app(StatementIntake::class)->upload($this->maker,$this->account->id,$path,'synthetic.csv',period:$period);}
        finally{unlink($path);}
    }

    private function execute(\App\Models\StatementImport $i): array
    {
        (new ScanStatement($i->id))->handle();$run=StatementParseRun::where('statement_import_id',$i->id)->latest()->firstOrFail();
        (new ParseStatement($run->id))->handle();$run->refresh();
        $this->assertSame('completed',$run->status,$run->error_code??'');
        return [$run,BankStatement::where('statement_parse_run_id',$run->id)->sole()];
    }

    public function test_upload_period_flows_through_scan_worker_to_signed_complete_source_and_ui(): void
    {
        $i=$this->upload();$p=app(StatementUploadPeriod::class)->read($i);
        $this->assertTrue(app(AuditTrailService::class)->authenticate($p['event_id']));
        [$run,$s]=$this->execute($i);$proof=app(StatementEvidence::class)->check($s);
        $this->assertTrue($proof['validation']['validated']);$this->assertSame('2026-11-02',$s->period_end);
        $this->assertSame($p['event_id'],$run->mapping['upload_period']['event_id']);
        $this->assertSame($run->id,app(StatementParsing::class)->request($this->maker,$i->id,['request_key'=>(string)\Ramsey\Uuid\Uuid::uuid5(\Ramsey\Uuid\Uuid::NAMESPACE_URL,'faros:auto-parse:'.$i->id)])->id);
        $this->assertNull($proof['result']['upload_period']['source_period']['start']);
        $this->assertSame('submitted',$s->status);$this->assertNull($s->approved_at);
        $this->actingAs($this->maker)->get('/workspace/statements?'.http_build_query(['mode'=>'operational','tab'=>'Spreadsheet Mapping','environment'=>'Testing','import_id'=>$i->id]))
            ->assertOk()->assertSee('Periode upload: 2026-11-01')->assertSee('Validasi: 100%');
        Http::assertNothingSent();
    }

    public function test_different_source_period_is_preserved_and_never_silently_validated(): void
    {
        $i=$this->upload(false,['start'=>'2026-11-01','end'=>'2026-11-03']);
        [$run,$s]=$this->execute($i);$proof=app(StatementEvidence::class)->check($s);
        $this->assertFalse($proof['validation']['checks']['period']);$this->assertSame('2026-11-02',$s->period_end);
        $this->assertSame('2026-11-03',$proof['result']['upload_period']['end']);$this->assertTrue($proof['result']['upload_period']['conflict']);
        $this->assertSame('draft',$s->status);
        $this->actingAs($this->maker)->get('/workspace/statements?'.http_build_query(['mode'=>'operational','tab'=>'Spreadsheet Mapping','environment'=>'Testing','import_id'=>$i->id]))
            ->assertOk()->assertSee('data-upload-period-conflict',false);
    }

    public function test_matching_source_period_is_valid_and_upload_choice_is_primary(): void
    {
        $i=$this->upload(false);[$run,$s]=$this->execute($i);$p=app(StatementEvidence::class)->check($s);
        $this->assertTrue($p['validation']['validated']);$this->assertFalse($p['result']['upload_period']['conflict']);
        $this->assertSame('2026-11-01',$p['result']['upload_period']['source_period']['start']);
    }

    public function test_revision_is_idempotent_preserves_pinned_old_run_and_approved_import_is_locked(): void
    {
        $i=$this->upload();[$run,$s]=$this->execute($i);$svc=app(StatementUploadPeriod::class);$original=$svc->read($i);
        $this->assertSame($original,$svc->record($this->maker,$i,['start'=>'2026-11-01','end'=>'2026-11-02']));
        $next=$svc->record($this->maker,$i,['start'=>'2026-11-01','end'=>'2026-11-03']);$this->assertSame(2,$next['version']);
        $this->assertTrue(app(StatementEvidence::class)->check($s)['validation']['validated']);
        $s->update(['approved_import_id'=>$i->id]); // Isolated conservative lock fixture; no claimed business approval.
        $this->expectExceptionMessage('PARSER_APPROVED_SOURCE_LOCKED');$svc->record($this->maker,$i,['start'=>'2026-11-01','end'=>'2026-11-04']);
    }

    public function test_pending_job_and_unauthorized_actor_cannot_change_period(): void
    {
        $i=$this->upload();(new ScanStatement($i->id))->handle();$svc=app(StatementUploadPeriod::class);
        try{$svc->record($this->maker,$i,['start'=>'2026-11-01','end'=>'2026-11-03']);$this->fail('Pending selection changed');}
        catch(DomainException $e){$this->assertSame('PARSER_ALREADY_PENDING',$e->getMessage());}
        $this->expectException(\Illuminate\Auth\Access\AuthorizationException::class);
        $svc->record(User::factory()->create(),$i,['start'=>'2026-11-01','end'=>'2026-11-02']);
    }

    public function test_tampered_pinned_selection_is_rejected_and_bad_range_never_queues(): void
    {
        $i=$this->upload();(new ScanStatement($i->id))->handle();$run=StatementParseRun::where('statement_import_id',$i->id)->sole();
        $map=$run->mapping;$map['upload_period']['end']='2026-11-03';$run->update(['mapping'=>$map]);
        app(StatementParsing::class)->execute($run->id);
        $this->assertSame('failed',$run->fresh()->status);$this->assertFalse(BankStatement::where('statement_parse_run_id',$run->id)->exists());
        $this->expectException(\Illuminate\Validation\ValidationException::class);
        app(StatementUploadPeriod::class)->record($this->maker,$i,['start'=>'2026-11-03','end'=>'2026-11-01']);
    }

    public function test_upload_form_requires_visible_period_controls(): void
    {
        $this->actingAs($this->maker)->get('/workspace/statements?mode=operational&tab=Upload+Manual&environment=Testing')
            ->assertOk()->assertSee('name="period_start"',false)->assertSee('name="period_end"',false)->assertSee('data-upload-period',false);
    }

    public function test_http_upload_passes_period_to_quarantine_and_rejects_incomplete_range(): void
    {
        $input=['bank_account_id'=>$this->account->id,'file'=>new \Illuminate\Http\UploadedFile(base_path('tests/Fixtures/bank-documents/parsing/statement-valid.csv'),'synthetic.csv',null,null,true),
            'period_start'=>'2026-11-01','period_end'=>'2026-11-02'];
        $this->actingAs($this->maker)->postJson(route('intake.upload'),$input)->assertCreated();
        $i=\App\Models\StatementImport::where('bank_account_id',$this->account->id)->sole();
        $this->assertSame('2026-11-02',app(StatementUploadPeriod::class)->read($i)['end']);
        $this->assertSame('quarantined',$i->status);
        unset($input['period_end']);$this->postJson(route('intake.upload'),$input)->assertUnprocessable()->assertJsonValidationErrors('period_end');
    }

    public function test_upload_from_inbox_links_back_to_the_selected_document(): void
    {
        $response = $this->actingAs($this->maker)->postJson(route('intake.document.upload'), [
            'document_type' => 'bank_statement',
            'inbox' => '1',
            'bank_account_id' => $this->account->id,
            'file' => new \Illuminate\Http\UploadedFile(base_path('tests/Fixtures/bank-documents/parsing/statement-valid.csv'), 'synthetic.csv', null, null, true),
            'period_start' => '2026-11-01',
            'period_end' => '2026-11-02',
        ])->assertCreated();

        $this->get($response->json('url'))->assertOk()
            ->assertViewHas('tab', 'Email Inbox')
            ->assertViewHas('selectedImport', fn ($import) => $import->id === $response->json('id'));
    }
}
