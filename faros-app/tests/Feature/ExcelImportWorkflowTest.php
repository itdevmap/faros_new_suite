<?php

namespace Tests\Feature;

use App\Jobs\ParseStatement;
use App\Models\ApprovedStatementSnapshot;
use App\Models\BankAccount;
use App\Models\BankStatement;
use App\Models\BankTransaction;
use App\Models\Role;
use App\Models\StatementApproval;
use App\Models\StatementImport;
use App\Models\StatementParseRun;
use App\Models\User;
use App\Services\ApprovalPolicy;
use App\Services\Intake\MalwareScanner;
use App\Services\Intake\StatementIntake;
use App\Services\Parsing\ParsingProgress;
use App\Services\Parsing\StatementAutoSubmit;
use App\Services\Parsing\StatementParsing;
use App\Services\Parsing\StatementValidation;
use App\Services\SecurityAdministration;
use App\Services\SecurityCatalog;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

class ExcelImportWorkflowTest extends TestCase
{
    use DatabaseTransactions;

    private User $admin;

    private User $maker;

    private User $reviewer;

    private User $approver;

    private BankAccount $account;

    protected function setUp(): void
    {
        parent::setUp();
        Queue::fake();
        Http::preventStrayRequests();
        Storage::fake('statements');
        app(SecurityCatalog::class)->install();
        $this->admin = $this->user('system_admin');
        $this->maker = $this->user('finance_staff');
        $this->reviewer = $this->user('accounting_supervisor');
        $this->approver = $this->user('finance_accounting_manager');
        $c = app(SecurityAdministration::class)->company($this->admin, ['company_code' => 'EXCEL_IMPORT_QA', 'company_name' => 'Synthetic HTTP parser']);
        foreach ([$this->maker, $this->reviewer, $this->approver] as $u) {
            app(SecurityAdministration::class)->grantCompany($this->admin, $u->id, $c->id, true, $u->id === $this->approver->id);
        }
        $this->account = app(StatementIntake::class)->account($this->admin, ['company_id' => $c->id, 'environment' => 'Testing', 'bank_code' => 'QA', 'account_number' => 'QA00001234', 'currency_code' => 'IDR']);
        $this->mock(MalwareScanner::class)->shouldReceive('scan')->andReturn('clean');
    }

    private function user(string $role): User
    {
        $u = User::factory()->create();
        DB::table('user_roles')->insert(['user_id' => $u->id, 'role_id' => Role::where('code', $role)->value('id')]);

        return $u;
    }

    private function source(string $format = 'xls', bool $clean = true): StatementImport
    {
        $i = app(StatementIntake::class)->upload($this->maker, $this->account->id, base_path('tests/Fixtures/bank-documents/parsing/statement-valid.'.$format), 'statement.'.$format);
        if ($clean) {
            app(StatementIntake::class)->scan($i->id);
        }

        return $i->refresh();
    }


    public function test_clean_xls_default_auto_mapping_progress_and_submit_are_idempotent(): void
    {
        $i=$this->source();$key=(string)Str::uuid();
        $r=app(StatementParsing::class)->request($this->maker,$i->id,['request_key'=>$key]);
        $this->assertSame('auto',$r->mapping['mode']);
        $this->assertSame($r->id,app(StatementParsing::class)->request($this->maker,$i->id,['request_key'=>$key])->id);
        (new ParseStatement($r->id))->handle();(new ParseStatement($r->id))->handle();
        $this->assertSame('completed',$r->fresh()->status);
        $s=BankStatement::where('statement_parse_run_id',$r->id)->sole();
        $this->assertSame('submitted',$s->status);
        $this->assertSame(1,StatementApproval::where('bank_statement_id',$s->id)->where('action','submitted')->count());
        $this->assertSame(0,BankTransaction::where('bank_account_id',$this->account->id)->count());
        $this->assertSame(0,ApprovedStatementSnapshot::where('bank_statement_id',$s->id)->count());
        $this->actingAs($this->maker)->get('/parsing/runs/'.$r->id)->assertOk()->assertJson(['parsing_percent'=>100,'validation_percent'=>100,'checks_passed'=>13,'checks_total'=>13]);
        $url='/workspace/statements?'.http_build_query(['mode'=>'operational','tab'=>'Spreadsheet Mapping','import_id'=>$i->id,'statement_id'=>$s->id,'environment'=>'Testing']);
        $page=$this->get($url)->assertOk()->assertSee('Baca Excel Otomatis')->assertSee('Worksheet Excel')->assertSee('Kolom Excel berhasil dikenali otomatis')->assertDontSee('@include(');
        if (getenv('FAROS_EXCEL_CAPTURE') === '1') {
            $html=preg_replace('~<script\b[^>]*>.*?</script\s*>~is','',$page->getContent());
            $html=preg_replace('~(<input[^>]*name="_token"[^>]*value=")[^"]*~i','$1REDACTED',$html);
            $html=preg_replace('~<meta[^>]*name="csrf-token"[^>]*>~i','',$html);
            file_put_contents(base_path('../docs/evidence/excel-auto/2026-12-12/synthetic-mapping.html'),$html);
        }

        $this->post('/statements/'.$s->id.'/review',['version'=>$s->version])->assertForbidden();
    }

    public function test_calculated_balances_are_signed_visible_and_only_auto_submitted_for_review(): void
    {
        $path=tempnam(sys_get_temp_dir(),'faros-derived-');$book=new \PhpOffice\PhpSpreadsheet\Spreadsheet;
        try {
            $rows=[['FAROS QA STATEMENT'],['Account: QA00001234'],['Currency: IDR'],['Period Start: 2026-11-01'],['Period End: 2026-11-30'],['No','Tanggal','Keterangan','Debet','Kredit','Saldo'],[1,'2026-11-02','QA debit',200,0,800],[2,'2026-11-03','QA credit',0,700,1500],['Total Mutasi Debet : 200'],['Frekuensi Debet : 1'],['Total Mutasi Kredit : 700'],['Frekuensi Kredit : 1']];
            foreach($rows as $n=>$cells)foreach($cells as $c=>$v)$book->getActiveSheet()->setCellValue([$c+1,$n+1],$v);
            $writer=new \PhpOffice\PhpSpreadsheet\Writer\Xls($book);$writer->setPreCalculateFormulas(false);$writer->save($path);
            $i=app(StatementIntake::class)->upload($this->maker,$this->account->id,$path,'synthetic-derived.xls');app(StatementIntake::class)->scan($i->id);
            $key=(string)Str::uuid();$r=app(StatementParsing::class)->request($this->maker,$i->id,['request_key'=>$key]);
            (new ParseStatement($r->id))->handle();(new ParseStatement($r->id))->handle();
            $this->assertSame('completed',$r->fresh()->status);
            $s=BankStatement::where('statement_parse_run_id',$r->id)->sole();
            $this->assertSame('submitted',$s->status);
            $e=app(\App\Services\Parsing\StatementEvidence::class)->check($s);
            $this->assertTrue($e['validation']['validated']);
            $this->assertSame(['opening','closing'],$e['result']['balance_derivation']['fields']);
            $this->assertSame('1000.0000',$e['result']['metadata']['opening']);
            $this->assertSame(1,StatementApproval::where('bank_statement_id',$s->id)->where('action','submitted')->count());
            $this->assertSame(0,ApprovedStatementSnapshot::where('bank_statement_id',$s->id)->count());
            $this->assertSame(0,BankTransaction::where('bank_account_id',$this->account->id)->count());
            $this->assertSame($r->id,app(StatementParsing::class)->request($this->maker,$i->id,['request_key'=>$key])->id);
            $this->actingAs($this->maker)->get('/workspace/statements?'.http_build_query(['mode'=>'operational','tab'=>'Spreadsheet Mapping','import_id'=>$i->id,'statement_id'=>$s->id,'environment'=>'Testing']))->assertOk()->assertSee('Dihitung dari mutasi.')->assertSee('Nilai hasil perhitungan, bukan label saldo tercetak.');
            $this->post('/statements/'.$s->id.'/review',['version'=>$s->version])->assertForbidden();
            Http::assertNothingSent();
        } finally {$book->disconnectWorksheets();unlink($path);}
    }

    public function test_unclean_xls_cannot_be_parsed(): void
    {
        $i=$this->source('xls',false);
        $this->expectException(\DomainException::class);$this->expectExceptionMessage('PARSER_SOURCE_NOT_CLEAN');
        app(StatementParsing::class)->request($this->maker,$i->id,['request_key'=>(string)Str::uuid()]);
    }

    public function test_xls_source_is_not_readable_by_another_user_without_company_grant(): void
    {
        $i=$this->source();$other=$this->user('finance_staff');
        $this->actingAs($other)->post('/parsing/imports/'.$i->id.'/request',['request_key'=>(string)Str::uuid()])->assertForbidden();
    }
    public function test_clean_xlsx_uses_same_automatic_workflow(): void
    {
        $i=$this->source('xlsx');$r=app(StatementParsing::class)->request($this->maker,$i->id,['request_key'=>(string)Str::uuid()]);
        (new ParseStatement($r->id))->handle();$this->assertSame('completed',$r->fresh()->status);
        $s=BankStatement::where('statement_parse_run_id',$r->id)->sole();$this->assertSame('submitted',$s->status);
        $this->assertSame(100,app(ParsingProgress::class)->forRun($r->fresh())['validation_percent']);
    }

    public function test_upload_page_advertises_xls_and_manual_mapping_remains_available(): void
    {
        $this->actingAs($this->maker)->get('/workspace/statements?mode=operational&tab=Upload%20Manual&environment=Testing')->assertOk()->assertSee('accept=".pdf,.csv,.xls,.xlsx"',false);
        $i=$this->source();$r=app(StatementParsing::class)->request($this->maker,$i->id,['request_key'=>(string)Str::uuid(),'mapping'=>['mode'=>'manual']]);
        app(StatementParsing::class)->execute($r->id);$this->assertSame('completed',$r->fresh()->status);
    }

    public function test_repeated_excel_header_is_audited_as_context_not_an_unresolved_transaction(): void
    {
        $path=tempnam(sys_get_temp_dir(),'faros-repeat-');$book=\PhpOffice\PhpSpreadsheet\IOFactory::load(base_path('tests/Fixtures/bank-documents/parsing/statement-valid.xlsx'));
        try{
            $sheet=$book->getActiveSheet();$row=$sheet->getHighestDataRow()+1;
            for($column=1;$column<=7;$column++)$sheet->setCellValue([$column,$row],$sheet->getCell([$column,8])->getValue());
            $writer=new \PhpOffice\PhpSpreadsheet\Writer\Xls($book);$writer->setPreCalculateFormulas(false);$writer->save($path);
            $i=app(StatementIntake::class)->upload($this->maker,$this->account->id,$path,'synthetic-repeat.xls');app(StatementIntake::class)->scan($i->id);
            $r=app(StatementParsing::class)->request($this->maker,$i->id,['request_key'=>(string)Str::uuid()]);(new ParseStatement($r->id))->handle();
            $this->assertSame('completed',$r->fresh()->status);
            $record=\App\Models\StatementImportRow::where('statement_parse_run_id',$r->id)->where('source_row',$row)->sole();
            $this->assertSame('CONTEXT',$record->record_kind);$this->assertSame('NON_TRANSACTION',$record->disposition);
            $this->assertSame(2,\App\Models\StatementImportRow::where('statement_parse_run_id',$r->id)->where('disposition','ACCEPTED')->count());
            $this->assertSame(100,app(ParsingProgress::class)->forRun($r->fresh())['validation_percent']);
        }finally{$book->disconnectWorksheets();unlink($path);}
    }

}
