<?php

namespace Tests\Feature;

use App\Jobs\ParseStatement;
use App\Models\{AuditEvent,BankAccount,BankStatement,BankTransaction,Role,StatementImport,StatementParseRun,User};
use App\Services\{AuditTrailService,SecurityAdministration,SecurityCatalog};
use App\Services\Intake\{MalwareScanner,StatementIntake};
use App\Services\Parsing\{CsvPeriodConfirmation,ParsingProgress,StatementEvidence,StatementParsing};
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\{DB,Http,Queue,Storage};
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class CsvPeriodConfirmationTest extends TestCase
{
    use DatabaseTransactions;
    private User $maker;
    private BankAccount $account;

    protected function setUp(): void
    {
        parent::setUp();
        Queue::fake(); Http::preventStrayRequests(); Storage::fake('statements');
        config(['v2.inventory'=>true]);
        app(SecurityCatalog::class)->install();
        $admin=User::factory()->create(); $this->maker=User::factory()->create();
        foreach ([[$admin,'system_admin'],[$this->maker,'finance_staff']] as [$u,$role]) {
            DB::table('user_roles')->insert(['user_id'=>$u->id,'role_id'=>Role::where('code',$role)->value('id')]);
        }
        $c=app(SecurityAdministration::class)->company($admin,['company_code'=>'CSV_PERIOD_QA','company_name'=>'Synthetic period QA']);
        app(SecurityAdministration::class)->grantCompany($admin,$this->maker->id,$c->id,true,false);
        $this->account=app(StatementIntake::class)->account($admin,['company_id'=>$c->id,'environment'=>'Testing','bank_code'=>'QA','account_number'=>'QA00001234','currency_code'=>'IDR']);
        $this->mock(MalwareScanner::class)->shouldReceive('scan')->andReturn('clean');
    }

    private function source(bool $missing=true, bool $badBalance=false): StatementImport
    {
        $csv=file_get_contents(resource_path('fixtures/parsing/statement-valid.csv'));
        if ($missing) { $csv=preg_replace('/^#Period (?:Start|End):[^\r\n]*\R/m','',$csv); }
        if ($badBalance) { $csv=str_replace('#Closing Balance: 900000','#Closing Balance: 999999',$csv); }
        $path=tempnam(sys_get_temp_dir(),'csv-period-');
        try {
            file_put_contents($path,$csv);
            $i=app(StatementIntake::class)->upload($this->maker,$this->account->id,$path,'synthetic.csv');
            app(StatementIntake::class)->scan($i->id);
            return $i->fresh();
        } finally { unlink($path); }
    }

    public function test_excel_missing_period_uses_same_signed_confirmation_and_keeps_approval_separate(): void
    {
        foreach(['xlsx','xls'] as $format){
            $book=new \PhpOffice\PhpSpreadsheet\Spreadsheet;$path=tempnam(sys_get_temp_dir(),'faros-excel-period-');
            try {
                $rows=[['FAROS SYNTHETIC TEST ONLY'],['Account: QA00001234'],['Currency: IDR'],['Opening Balance: 1000'],['Closing Balance: 1500'],
                    ['date','description','debit','credit','balance'],['2026-11-01','QA debit','200','0','800'],['2026-11-02','QA credit','0','700','1500']];
                $book->getActiveSheet()->fromArray($rows);
                $writer=$format==='xlsx'?new \PhpOffice\PhpSpreadsheet\Writer\Xlsx($book):new \PhpOffice\PhpSpreadsheet\Writer\Xls($book);
                $writer->save($path);
                $i=app(StatementIntake::class)->upload($this->maker,$this->account->id,$path,'synthetic.'.$format);
                app(StatementIntake::class)->scan($i->id);
                $r=app(StatementParsing::class)->request($this->maker,$i->id,$this->input());
                (new ParseStatement($r->id))->handle();
                $this->assertSame('completed',$r->fresh()->status,$r->fresh()->error_code??'');
                $s=BankStatement::where('statement_parse_run_id',$r->id)->sole();
                $proof=app(StatementEvidence::class)->check($s);
                $this->assertTrue($proof['validation']['validated']);
                $this->assertSame('user_confirmed_bank_download',$proof['result']['period_confirmation']['basis']);
                $this->assertSame('submitted',$s->status);$this->assertNull($s->approved_at);
                $event=AuditEvent::where('entity_id',$r->id)->where('action','parse.period_confirmed')->sole();
                $this->assertTrue(app(AuditTrailService::class)->authenticate($event->id));
                $this->assertSame(2,app(\App\Services\Parsing\RowInventory::class)->counts($r->id)['accepted']);
            } finally {$book->disconnectWorksheets();unlink($path);}
        }
        Http::assertNothingSent();
    }

    private function input(array $period=[], ?string $key=null): array
    {
        return ['request_key'=>$key??(string)Str::uuid(),'mapping'=>['mode'=>'auto','period'=>$period?:['start'=>'2026-11-01','end'=>'2026-11-02','confirmed'=>true]]];
    }

    public function test_confirmation_completes_validation_with_signed_provenance_and_preserves_original_history(): void
    {
        $i=$this->source(); $svc=app(StatementParsing::class);
        $old=$svc->request($this->maker,$i->id,['request_key'=>(string)Str::uuid()]);
        (new ParseStatement($old->id))->handle();
        $this->assertSame(92,app(ParsingProgress::class)->forRun($old->fresh())['validation_percent']);
        $input=$this->input();
        $r=$svc->request($this->maker,$i->id,$input);
        $this->assertSame($r->id,$svc->request($this->maker,$i->id,$input)->id);
        (new ParseStatement($r->id))->handle();
        $s=BankStatement::where('statement_parse_run_id',$r->id)->sole();
        $this->assertSame('completed',$r->fresh()->status,$r->fresh()->error_code??'');
        $proof=app(StatementEvidence::class)->check($s);
        $this->assertTrue($proof['validation']['validated']);
        $this->assertSame('user_confirmed_bank_download',$proof['result']['period_confirmation']['basis']);
        $this->assertSame('2026-11-01',$s->period_start);
        $this->assertSame('submitted',$s->status); $this->assertNull($s->approved_at);
        $this->assertSame('superseded',BankStatement::where('statement_parse_run_id',$old->id)->sole()->status);
        $this->assertSame($i->checksum,hash_file('sha256',Storage::disk('statements')->path($i->private_path)));
        $this->assertSame(0,BankTransaction::where('bank_account_id',$this->account->id)->count());
        $e=AuditEvent::where('entity_id',$r->id)->where('action','parse.period_confirmed')->sole();
        $this->assertTrue(app(AuditTrailService::class)->authenticate($e->id));
        $this->actingAs($this->maker)->get('/parsing/runs/'.$r->id)->assertOk()->assertJson(['validation_percent'=>100,'content_state'=>'Valid','period_state'=>'Konfirmasi periode unduhan tercatat']);
        Http::assertNothingSent();
    }

    public function test_invalid_unconfirmed_partial_future_and_excessive_periods_are_rejected_before_queue(): void
    {
        $i=$this->source();
        $invalid=[[],['start'=>'2026-11-01'],['start'=>'2026-11-01','end'=>'2026-11-02'],
            ['start'=>'2026-11-01','end'=>'2026-11-02','confirmed'=>false],
            ['start'=>'2026-11-03','end'=>'2026-11-02','confirmed'=>true],
            ['start'=>'2026-02-30','end'=>'2026-03-02','confirmed'=>true],
            ['start'=>'2026-11-01','end'=>now('Asia/Jakarta')->addDay()->toDateString(),'confirmed'=>true],
            ['start'=>'2024-01-01','end'=>'2026-11-02','confirmed'=>true],
            ['start'=>'2026-11-01','end'=>'2026-11-02','confirmed'=>true,'override'=>true]];
        foreach ($invalid as $period) {
            $input=$this->input(); $input['mapping']['period']=$period;
            try { app(StatementParsing::class)->request($this->maker,$i->id,$input); $this->fail('Invalid period accepted'); }
            catch (ValidationException $e) { $this->assertNotEmpty($e->errors()); }
        }
        $this->assertSame(0,StatementParseRun::where('statement_import_id',$i->id)->count());
    }

    public function test_out_of_period_transactions_and_wrong_balance_still_block_submission(): void
    {
        foreach ([false,true] as $badBalance) {
            $i=$this->source(badBalance:$badBalance);
            $input=$badBalance?$this->input():$this->input(['start'=>'2026-11-02','end'=>'2026-11-02','confirmed'=>true]);
            $r=app(StatementParsing::class)->request($this->maker,$i->id,$input);
            (new ParseStatement($r->id))->handle();
            $s=BankStatement::where('statement_parse_run_id',$r->id)->sole();
            $this->assertSame('draft',$s->status);
            $checks=app(StatementEvidence::class)->check($s)['validation']['checks'];
            $this->assertTrue($checks['period']);
            $this->assertFalse($checks[$badBalance?'closing_equation':'row_values']);
        }
    }

    public function test_confirmation_cannot_override_period_present_in_original(): void
    {
        $i=$this->source(false); $r=app(StatementParsing::class)->request($this->maker,$i->id,$this->input());
        app(StatementParsing::class)->execute($r->id);
        $this->assertSame('failed',$r->fresh()->status);
        $this->assertSame('PARSER_PERIOD_SOURCE_PRESENT',$r->fresh()->error_code);
        $this->assertFalse(BankStatement::where('statement_parse_run_id',$r->id)->exists());
    }

    public function test_tampered_pending_confirmation_is_denied_even_without_date_order_evidence(): void
    {
        $i=$this->source(); $input=$this->input();$input['mapping']['date_order']='auto';
        $r=app(StatementParsing::class)->request($this->maker,$i->id,$input);
        $m=$r->mapping; $m['period']['end']='2026-11-03'; $r->update(['mapping'=>$m]);
        app(StatementParsing::class)->execute($r->id);
        $this->assertSame('PARSER_PERIOD_EVIDENCE_INVALID',$r->fresh()->error_code);
        $this->assertFalse(BankStatement::where('statement_parse_run_id',$r->id)->exists());
    }

    public function test_removed_confirmation_or_forged_result_is_denied_on_evidence_read(): void
    {
        $i=$this->source(); $r=app(StatementParsing::class)->request($this->maker,$i->id,$this->input());
        app(StatementParsing::class)->execute($r->id); $r->refresh();
        $copy=clone $r; $mapping=$r->mapping; unset($mapping['period']); $copy->mapping=$mapping;
        try { app(CsvPeriodConfirmation::class)->assertMapping($copy); $this->fail('Removed confirmation accepted'); }
        catch (\DomainException $e) { $this->assertSame('PARSER_PERIOD_EVIDENCE_INVALID',$e->getMessage()); }
        $result=$r->result; $result['metadata']['period_end']='2026-11-03';
        $this->expectExceptionMessage('PARSER_PERIOD_EVIDENCE_INVALID');
        app(CsvPeriodConfirmation::class)->verify($r,$result);
    }

    public function test_confirmation_cannot_expand_beyond_explicit_source_month(): void
    {
        $i=$this->source();$r=app(StatementParsing::class)->request($this->maker,$i->id,$this->input());
        app(StatementParsing::class)->execute($r->id);$r->refresh();$result=$r->result;
        $svc=app(CsvPeriodConfirmation::class);$result['coverage_month']='2026-11';
        $svc->verify($r,$result);$this->assertTrue(true);
        $result['coverage_month']='2026-12';
        try{$svc->verify($r,$result);$this->fail('Conflicting source month accepted');}
        catch(\DomainException $e){$this->assertSame('PARSER_PERIOD_SOURCE_CONFLICT',$e->getMessage());}
        $result['metadata']['period_start']=$result['metadata']['period_end']=null;
        $this->expectExceptionMessage('PARSER_PERIOD_SOURCE_CONFLICT');$svc->apply($r,$result);
    }

    public function test_company_permission_and_manual_mapping_cannot_be_bypassed(): void
    {
        $i=$this->source(); $input=$this->input();
        try { app(StatementParsing::class)->request(User::factory()->create(),$i->id,$input); $this->fail('Missing permission accepted'); }
        catch (\Illuminate\Auth\Access\AuthorizationException $e) { $this->assertTrue(true); }
        $input['mapping']['mode']='manual';
        $this->expectException(ValidationException::class);
        app(StatementParsing::class)->request($this->maker,$i->id,$input);
    }

    public function test_missing_period_ui_explains_completeness_and_shows_empty_confirmation_form(): void
    {
        $i=$this->source(); $r=app(StatementParsing::class)->request($this->maker,$i->id,['request_key'=>(string)Str::uuid()]);
        app(StatementParsing::class)->execute($r->id);
        $this->actingAs($this->maker)->get('/workspace/statements?'.http_build_query(['mode'=>'operational','tab'=>'Spreadsheet Mapping','environment'=>'Testing','import_id'=>$i->id]))
            ->assertOk()->assertSee('Validasi: 92%')->assertSee('Isi transaksi: Valid')->assertSee('Lengkapi periode unduhan')
            ->assertSee('data-csv-period-confirmation',false)->assertSee('name="mapping[period][start]" value=""',false);
    }

    public function test_existing_http_form_normalizes_checkbox_and_records_provenance_without_approval(): void
    {
        $i=$this->source(); $input=$this->input(); $input['mapping']['period']['confirmed']='1';
        $this->actingAs($this->maker)->post(route('parsing.request',$i->id),$input)->assertRedirect();
        $r=StatementParseRun::where('statement_import_id',$i->id)->sole();
        $this->assertTrue($r->mapping['period']['confirmed']);
        (new ParseStatement($r->id))->handle();
        $s=BankStatement::where('statement_parse_run_id',$r->id)->sole();
        $this->assertSame('submitted',$s->status); $this->assertNull($s->approved_at);
        $this->get('/workspace/statements?'.http_build_query(['mode'=>'operational','tab'=>'Spreadsheet Mapping','environment'=>'Testing','import_id'=>$i->id]))
            ->assertOk()->assertSee('Validasi: 100%')->assertSee('data-period-provenance',false)
            ->assertSee('bukan header yang terbaca dari dokumen');
        Http::assertNothingSent();
    }
}
