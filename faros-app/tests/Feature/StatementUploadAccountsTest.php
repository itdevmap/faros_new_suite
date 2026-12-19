<?php

namespace Tests\Feature;

use App\Models\{AuditEvent, BankAccount, Company, Role, SapDataSource, StatementImport, User};
use App\Services\{AuditTrailService, GlobalSourceContext, SecurityAdministration, SecurityCatalog};
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\{DB, Http, Queue, Storage};
use Tests\TestCase;

class StatementUploadAccountsTest extends TestCase
{
    use DatabaseTransactions;

    private User $admin;
    private User $operator;
    private Company $company;
    private Company $otherCompany;
    private SapDataSource $source;
    private BankAccount $account;

    protected function setUp(): void
    {
        parent::setUp();
        app(SecurityCatalog::class)->install();
        Http::preventStrayRequests();
        Queue::fake();
        Storage::fake('statements');
        config(['sap.production_enabled' => true]);
        $this->admin = User::factory()->create();
        $this->operator = User::factory()->create();
        $this->role($this->admin, 'system_admin');
        $this->role($this->operator, 'finance_staff');
        $this->role($this->operator, 'system_admin');
        $security = app(SecurityAdministration::class);
        $this->company = $security->company($this->admin, ['company_code'=>'UPLOAD_QA', 'company_name'=>'Synthetic upload QA']);
        $this->otherCompany = $security->company($this->admin, ['company_code'=>'UPLOAD_OTHER_QA', 'company_name'=>'Synthetic other upload QA']);
        $security->grantCompany($this->admin, $this->operator->id, $this->company->id, true, false);
        $this->source = $this->source($this->company, 'Testing');
        $this->account = $this->account($this->source, 'QA00123456');
    }

    private function role(User $user, string $code): void
    {
        DB::table('user_roles')->insert(['user_id'=>$user->id,'role_id'=>Role::where('code',$code)->value('id')]);
    }

    private function source(Company $company, string $environment): SapDataSource
    {
        return SapDataSource::create(['company_id'=>$company->id, 'environment'=>$environment, 'company_db'=>'SYNTHETIC_'.$company->id.'_'.$environment.'_'.SapDataSource::count(), 'credential_reference'=>'SYNTHETIC_'.\Illuminate\Support\Str::uuid(), 'base_url'=>'https://erp.example.invalid:50000/b1s/v2', 'version'=>1, 'is_active'=>true]);
    }

    private function account(SapDataSource $source, string $number): BankAccount
    {
        return BankAccount::create(['company_id'=>$source->company_id,'sap_data_source_id'=>$source->id,'environment'=>$source->environment,'bank_code'=>'QA_BANK','account_number'=>$number,'account_hash'=>hash('sha256',$source->id.$number),'last_four'=>substr($number,-4),'currency_code'=>'IDR','is_active'=>true]);
    }

    private function choose(SapDataSource $source, ?User $actor = null): void
    {
        $this->actingAs($actor ?? $this->operator)->post('/context/source',['source_choice'=>'sap:'.$source->id])->assertRedirect();
    }

    private function page()
    {
        return $this->get('/workspace/statements?tab=Upload%20Manual');
    }

    public function test_current_source_accounts_appear_and_namespace_switch_never_mixes_choices(): void
    {
        $other = $this->source($this->company, 'Testing');
        $otherAccount = $this->account($other, 'QA99887766');
        $prod = $this->source($this->company, 'Production');
        $prodAccount = $this->account($prod, 'QA55443322');
        $this->choose($this->source);
        $r = $this->page()->assertOk()->assertViewHas('uploadAvailability', 'ready')
            ->assertSee('QA_BANK · QA00123456 · IDR')->assertDontSee('QA99887766')
            ->assertHeader('Cache-Control', 'no-store, private');
        $this->assertSame([$this->account->id], $r->viewData('uploadAccounts')->modelKeys());
        $this->get('/workspace/statements?tab=Email+Inbox')->assertOk()
            ->assertSee('data-control-dialog="inbox-upload"', false)
            ->assertSee('QA_BANK · QA00123456 · IDR')->assertDontSee('QA99887766')
            ->assertHeader('Cache-Control', 'no-store, private');
        $this->choose($other);
        $r = $this->page()->assertOk()->assertSee('QA_BANK · QA99887766 · IDR')->assertDontSee('QA00123456');
        $this->assertSame([$otherAccount->id], $r->viewData('uploadAccounts')->modelKeys());
        config(['faros.data_partition' => 'Production']);
        $this->choose($prod);
        $r = $this->page()->assertOk()->assertSee('QA_BANK · QA55443322 · IDR')->assertDontSee('QA99887766');
        $this->assertSame([$prodAccount->id], $r->viewData('uploadAccounts')->modelKeys());
        Http::assertNothingSent();
    }

    public function test_configuration_operator_without_selected_company_grant_sees_exact_reason_and_admin_link(): void
    {
        config(['faros.data_partition' => 'Production']);
        $source=$this->source($this->otherCompany,'Production');
        $account=$this->account($source,'QA11229988');
        $this->choose($source);
        $this->page()->assertOk()->assertViewHas('uploadAvailability','company_access_missing')
            ->assertViewHas('uploadAccounts',fn($rows)=>$rows->isEmpty())
            ->assertSee('Akses upload untuk UPLOAD_OTHER_QA belum tersedia.')
            ->assertDontSee('QA11229988')
            ->assertSee('Periksa Company Access')->assertSee('data-upload-account-state="company_access_missing"',false);
        $this->assertSame(1, DB::table('user_company_access')->where('user_id',$this->operator->id)->count());
        $audit=AuditEvent::where('action','upload_accounts.viewed')->latest('sequence')->firstOrFail();
        $this->assertSame('COMPANY_ACCESS_MISSING',$audit->after_data['reason_code']);
        $this->assertSame(0,$audit->after_data['counts']['visible']);
        $this->assertTrue(app(AuditTrailService::class)->authenticate($audit->id));
        $before=StatementImport::count();
        $this->post(route('intake.upload'),['_source_revision'=>session(GlobalSourceContext::KEY)['revision'],'bank_account_id'=>$account->id,'file'=>UploadedFile::fake()->createWithContent('synthetic.csv',"date,amount\n2026-12-01,100\n")])->assertForbidden();
        $this->assertSame($before,StatementImport::count());
        // Synthetic authorized configuration: restoring company view alone makes
        // the existing account selectable; no approval grant or re-registration.
        app(SecurityAdministration::class)->grantCompany($this->admin,$this->operator->id,$this->otherCompany->id,true,false);
        $r=$this->page()->assertOk()->assertViewHas('uploadAvailability','ready');
        $this->assertSame([$account->id],$r->viewData('uploadAccounts')->modelKeys());
        $this->assertFalse(app(\App\Services\AccessControl::class)->allows($this->operator,'bank.statement.approve',$this->otherCompany->id));
    }

    public function test_role_without_upload_permission_is_explained_without_granting_admin_finance(): void
    {
        $this->choose($this->source,$this->admin);
        $this->page()->assertOk()->assertViewHas('uploadAvailability','permission_missing')
            ->assertSee('Role Anda belum memiliki izin upload rekening koran.')
            ->assertDontSee('QA00123456')
            ->assertSee('Admin konfigurasi tidak otomatis memiliki hak upload.');
        $this->post(route('intake.upload'),['_source_revision'=>session(GlobalSourceContext::KEY)['revision']])->assertForbidden();
    }

    public function test_inactive_account_and_no_account_have_different_recovery_instructions(): void
    {
        $this->account->update(['is_active'=>false]);
        $this->choose($this->source);
        $this->page()->assertOk()->assertViewHas('uploadAvailability','inactive_accounts')->assertSee('Rekening pada sumber ini sedang nonaktif.');
        $empty=$this->source($this->company,'Testing');
        $this->choose($empty);
        $this->page()->assertOk()->assertViewHas('uploadAvailability','no_accounts')->assertSee('Belum ada rekening pada sumber terpilih.')->assertDontSee('Role Anda belum memiliki izin');
    }

    public function test_valid_upload_still_queues_and_wrong_source_or_stale_page_cannot_upload(): void
    {
        $other=$this->source($this->company,'Testing');
        $account=$this->account($other,'QA22334455');
        $this->choose($this->source);
        $revision=session(GlobalSourceContext::KEY)['revision'];
        $input=['_source_revision'=>$revision,'bank_account_id'=>$this->account->id,'file'=>new UploadedFile(base_path('tests/Fixtures/bank-documents/parsing/statement-valid.csv'),'synthetic.csv',null,null,true)];
        $this->postJson(route('intake.upload'),array_replace($input,['_source_revision'=>'stale']))->assertStatus(409);
        $this->postJson(route('intake.upload'),array_replace($input,['bank_account_id'=>$account->id]))->assertNotFound();
        $this->assertSame(0,StatementImport::count());
        $this->postJson(route('intake.upload'),$input)->assertCreated()->assertJsonPath('status','quarantined');
        $this->assertSame($this->account->id,StatementImport::firstOrFail()->bank_account_id);
        $this->assertSame(1,StatementImport::count());
        Http::assertNothingSent();
    }
}
