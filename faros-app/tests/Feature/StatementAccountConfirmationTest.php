<?php

namespace Tests\Feature;

use App\Models\{AuditEvent, BankAccount, BankStatement, Role, User};
use App\Services\{AuditTrailService, SecurityAdministration, SecurityCatalog};
use App\Services\Intake\{MalwareScanner, StatementIntake};
use App\Services\Parsing\{StatementAccountConfirmation, StatementAutoSubmit, StatementEvidence, StatementParsing};
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\{DB, Http, Queue, Storage};
use Illuminate\Support\Str;
use Tests\TestCase;

class StatementAccountConfirmationTest extends TestCase
{
    use DatabaseTransactions;
    private User $admin;
    private User $maker;
    private BankAccount $account;
    private BankStatement $statement;

    protected function setUp(): void
    {
        parent::setUp(); Queue::fake(); Storage::fake('statements'); Http::preventStrayRequests();
        app(SecurityCatalog::class)->install();
        $this->admin = User::factory()->create(); $this->maker = User::factory()->create();
        foreach ([[$this->admin,'system_admin'],[$this->maker,'finance_staff']] as [$u,$role]) {
            DB::table('user_roles')->insert(['user_id'=>$u->id,'role_id'=>Role::where('code',$role)->value('id')]);
        }
        DB::table('user_roles')->insert(['user_id'=>$this->admin->id,'role_id'=>Role::where('code','finance_staff')->value('id')]);
        $company = app(SecurityAdministration::class)->company($this->admin, ['company_code'=>'IDENTITY_CONFIRM_QA','company_name'=>'Synthetic identity QA']);
        $independentAdmin=User::factory()->create();
        DB::table('user_roles')->insert(['user_id'=>$independentAdmin->id,'role_id'=>Role::where('code','system_admin')->value('id')]);
        foreach ([$this->admin,$this->maker] as $user) app(SecurityAdministration::class)->grantCompany($independentAdmin,$user->id,$company->id,true,false);
        $this->account = app(StatementIntake::class)->account($this->admin, ['company_id'=>$company->id,'environment'=>'Testing','bank_code'=>'QA_DANAMON','account_number'=>'1234567890','currency_code'=>'IDR']);
        $this->mock(MalwareScanner::class)->shouldReceive('scan')->andReturn('clean');
        $path = tempnam(sys_get_temp_dir(),'identity-qa-');
        try {
            file_put_contents($path,str_replace('QA00001234','001234567890',file_get_contents(base_path('tests/Fixtures/bank-documents/parsing/statement-valid.csv'))));
            $i = app(StatementIntake::class)->upload($this->maker,$this->account->id,$path,'synthetic.csv');
        } finally { unlink($path); }
        app(StatementIntake::class)->scan($i->id);
        $run = app(StatementParsing::class)->request($this->maker,$i->id,['request_key'=>(string)Str::uuid()]);
        app(StatementParsing::class)->execute($run->id);
        $this->statement = BankStatement::where('statement_parse_run_id',$run->id)->sole();
    }

    public function test_explicit_signed_confirmation_is_scoped_repeat_safe_and_submits_without_approval(): void
    {
        $service = app(StatementAccountConfirmation::class); $s = $this->statement;
        $this->assertFalse(app(StatementEvidence::class)->check($s)['validation']['checks']['account_identity']);
        $raw = $this->account->getRawOriginal('account_number');
        $id = $service->confirm($this->admin,$s->id);
        $this->assertSame($id,$service->confirm($this->admin,$s->id));
        $this->assertTrue(app(AuditTrailService::class)->authenticate($id));
        $this->assertTrue(app(StatementEvidence::class)->check($s)['validation']['validated']);
        $this->assertFalse($service->matches($this->account,'001234567890',str_repeat('a',64)));
        $this->assertFalse($service->matches($this->account,'001234567891',$s->source_checksum));
        $this->assertFalse($service->matches($this->account,'001234567890',null));
        $copy = clone $this->account; $copy->environment='Production';
        $this->assertFalse($service->matches($copy,'001234567890',$s->source_checksum));
        $copy = clone $this->account; $copy->company_id++;
        $this->assertFalse($service->matches($copy,'001234567890',$s->source_checksum));
        $copy = clone $this->account; $copy->account_number='991234567890';
        $this->assertFalse($service->matches($copy,'001234567890',$s->source_checksum));
        $this->assertStringNotContainsString('001234567890',json_encode(AuditEvent::findOrFail($id)->after_data));
        app(StatementAutoSubmit::class)->attempt($s->statement_parse_run_id);
        $this->assertSame('submitted',$s->fresh()->status);
        $this->assertNull($s->fresh()->approved_at);
        $this->assertSame($raw,$this->account->fresh()->getRawOriginal('account_number'));
        $this->actingAs($this->maker)->get('/workspace/statements?'.http_build_query([
            'mode'=>'operational','environment'=>'Testing','tab'=>'Review & Approval','statement_id'=>$s->id,
        ]))->assertOk()->assertSee('data-account-identity-confirmation',false)->assertSee('Perbedaan nol di depan nomor rekening telah dikonfirmasi');
        Http::assertNothingSent();
    }

    public function test_finance_maker_cannot_confirm_account_identity(): void
    {
        $this->expectException(\Illuminate\Auth\Access\AuthorizationException::class);
        app(StatementAccountConfirmation::class)->confirm($this->maker,$this->statement->id);
    }

    public function test_tampered_proof_is_rejected(): void
    {
        $service=app(StatementAccountConfirmation::class);$s=$this->statement;
        $id=$service->confirm($this->admin,$s->id);
        $this->mock(AuditTrailService::class)->shouldReceive('authenticate')->with($id)->andReturn(false);
        $this->assertFalse($service->matches($this->account,'001234567890',$s->source_checksum));
    }

    public function test_colliding_active_account_prevents_confirmation(): void
    {
        app(StatementIntake::class)->account($this->admin, ['company_id'=>$this->account->company_id,
            'environment'=>'Testing','bank_code'=>'QA_DANAMON','account_number'=>'001234567890','currency_code'=>'IDR']);
        $this->expectExceptionMessage('STATEMENT_IDENTITY_ACCOUNT_COLLISION');
        app(StatementAccountConfirmation::class)->confirm($this->admin,$this->statement->id);
    }
}
