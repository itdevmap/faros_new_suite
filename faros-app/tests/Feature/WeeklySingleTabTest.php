<?php

namespace Tests\Feature;

use App\Models\{BankAccount,CashWorkflow,Role,SapDataSource,User};
use App\Services\{GlobalSourceContext,SecurityAdministration,SecurityCatalog};
use App\Services\WorkingCapital\{WeeklyInvoiceCatalog,WeeklyPlanning};
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\{DB,Http};
use Illuminate\Support\Str;
use Tests\TestCase;

/** Navigation/controller contracts; financial engines and approvals are unchanged. */
class WeeklySingleTabTest extends TestCase
{
    use DatabaseTransactions;
    private User $admin;
    private User $operator;
    private BankAccount $account;
    private SapDataSource $source;

    protected function setUp():void
    {
        parent::setUp();CarbonImmutable::setTestNow('2026-12-15 12:00:00 Asia/Jakarta');
        Http::preventStrayRequests();app(SecurityCatalog::class)->install();
        $this->admin=User::factory()->create();$this->operator=User::factory()->create();
        foreach([[$this->admin,'system_admin'],[$this->operator,'finance_staff']] as [$actor,$role])DB::table('user_roles')->insert(['user_id'=>$actor->id,'role_id'=>Role::where('code',$role)->value('id')]);
        $security=app(SecurityAdministration::class);
        $company=$security->company($this->admin,['company_code'=>'SINGLE_TAB_QA','company_name'=>'Synthetic single budget UI']);
        $security->grantCompany($this->admin,$this->operator->id,$company->id,true,false);
        $this->source=SapDataSource::create(['company_id'=>$company->id,'environment'=>'Testing','company_db'=>'SYNTHETIC_SINGLE_TAB','credential_reference'=>'SYNTHETIC_SINGLE_TAB','base_url'=>'https://erp.example.invalid:50000/b1s/v2','version'=>1,'is_active'=>true]);
        $this->account=BankAccount::create(['company_id'=>$company->id,'environment'=>'Testing','sap_data_source_id'=>$this->source->id,'bank_code'=>'QA_BANK','account_number'=>'QA00123456','account_hash'=>hash('sha256','single-tab-qa'),'last_four'=>'3456','currency_code'=>'IDR','is_active'=>true]);
        $planning=\Mockery::mock(WeeklyPlanning::class)->makePartial();
        $planning->shouldReceive('balance')->andReturn(['balance'=>null,'candidate'=>null,'date'=>null,'statement_id'=>null,'status'=>'MISSING','reason'=>'Synthetic missing bank proof']);
        app()->instance(WeeklyPlanning::class,$planning);
        $catalog=\Mockery::mock(WeeklyInvoiceCatalog::class)->makePartial();
        $catalog->shouldReceive('page')->andReturnUsing(function($actor,$account,$module,$filters){
            $item=['id'=>'SYNTHETIC-'.$module,'run_id'=>'SYNTHETIC-RUN-'.$module,'invoice_key'=>'SYNTHETIC-KEY-'.$module,'doc_num'=>'QA-'.strtoupper($module).'-001','partner'=>'Synthetic '.strtoupper($module).' partner','due_date'=>'2026-12-16','original'=>'10000.0000','outstanding'=>'9000.0000','matching_status'=>'UNMATCHED'];
            $items=!empty($filters['search'])&&!str_contains(strtolower($item['doc_num']),strtolower($filters['search']))?[]:[$item];
            return ['run_id'=>$item['run_id'],'snapshot_cutoff'=>'2026-12-12','captured_at'=>'2026-12-12 09:00:00','items'=>$items,'rows'=>new LengthAwarePaginator($items,count($items),15,1,['path'=>request()->url(),'query'=>request()->query(),'pageName'=>'invoice_page'])];
        });app()->instance(WeeklyInvoiceCatalog::class,$catalog);
        $this->actingAs($this->operator)->post('/context/source',['source_choice'=>'sap:'.$this->source->id])->assertRedirect();
    }

    protected function tearDown():void{CarbonImmutable::setTestNow();parent::tearDown();}
    private function url(array $extra=[]):string{return '/workspace/working-capital?'.http_build_query(array_replace(['tab'=>'Budget Mingguan','cutoff'=>'2026-12-12','week_start'=>'2026-12-14','bank_account_id'=>$this->account->id],$extra));}

    public function test_all_planning_views_use_one_budget_tab_without_financial_mutation():void
    {
        $this->assertSame(['Ringkasan','Saldo Cut-off','Budget Mingguan','Funding Holding','Budget vs Actual','Laporan'],config('faros.modules.working-capital.tabs'));
        $before=CashWorkflow::where('bank_account_id',$this->account->id)->count();
        foreach(['Budget Mingguan'=>'ar','Rencana AR'=>'ar','Rencana AP'=>'ap','Forecast'=>'ar'] as $tab=>$kind){
            $response=$this->get($this->url(['tab'=>$tab]))->assertOk()->assertViewHas('tab','Budget Mingguan')->assertViewHas('invoiceModule',$kind)
                ->assertSee('data-weekly-invoice-kind',false)->assertSee('data-weekly-invoice-results',false)->assertSee('data-weekly-expense-rows',false)->assertSee('id="weekly-projection"',false)
                ->assertDontSee('wcw-inner-tabs')->assertDontSee('>Rencana AR</span>',false)->assertDontSee('>Rencana AP</span>',false)->assertDontSee('>Forecast</span>',false)->assertDontSee('QA00123456');
            if(getenv('FAROS_WEEKLY_SINGLE_TAB_CAPTURE')==='1'&&in_array($tab,['Rencana AR','Rencana AP'],true)){
                $html=$response->getContent();$html=preg_replace('/(<meta name="csrf-token" content=")[^"]*/','$1REDACTED',$html);$html=preg_replace('/(<input[^>]*name="(?:_token|_source_revision)"[^>]*value=")[^"]*/','$1REDACTED',$html);
                file_put_contents(base_path('../docs/evidence/weekly-single-tab/2026-12-15/budget-'.$kind.'.html'),$html);
            }
        }
        $this->assertSame($before,CashWorkflow::where('bank_account_id',$this->account->id)->count());Http::assertNothingSent();
    }

    public function test_invoice_type_search_and_related_tabs_keep_correct_scope():void
    {
        foreach(['ar','ap'] as $module)$this->get($this->url(['invoice_module'=>$module,'search'=>'QA-'.strtoupper($module)]))->assertOk()->assertViewHas('invoiceModule',$module)->assertSee('data-module="'.$module.'"',false)->assertSee('QA-'.strtoupper($module).'-001')->assertSee('name="invoice_module" value="'.$module.'"',false);
        $this->get($this->url(['invoice_module'=>'ap','search'=>'absent']))->assertOk()->assertSee('0 invoice sesuai filter.');
        foreach(['Saldo Cut-off','Funding Holding','Budget vs Actual'] as $tab)$this->get($this->url(['tab'=>$tab]))->assertOk()->assertViewHas('tab',$tab)->assertDontSee('>Rencana AR</span>',false);
        Http::assertNothingSent();
    }

    public function test_invalid_type_cross_source_and_stale_revision_cannot_bypass_guards():void
    {
        $this->getJson($this->url(['invoice_module'=>'other']))->assertUnprocessable();
        $this->get($this->url(['bank_account_id'=>$this->account->id+10000]))->assertNotFound();
        $this->get($this->url(['environment'=>'Production']))->assertStatus(409);
        $this->get($this->url(['source_id'=>$this->source->id+10000]))->assertStatus(409);
        $this->postJson(route('capital.weekly.save','weekly_plan'),['_source_revision'=>'stale'])->assertStatus(409);
        $this->assertSame(0,CashWorkflow::where('bank_account_id',$this->account->id)->count());
    }

    public function test_budget_only_reader_gets_no_invoice_data_or_financial_action():void
    {
        $viewer=User::factory()->create();$security=app(SecurityAdministration::class);
        $role=$security->role($this->admin,['code'=>'single_tab_reader','label'=>'Synthetic budget-only reader','permissions'=>['working_capital.view']]);
        DB::table('user_roles')->insert(['user_id'=>$viewer->id,'role_id'=>$role->id]);$security->grantCompany($this->admin,$viewer->id,$this->account->company_id,true,false);
        $this->actingAs($viewer)->post('/context/source',['source_choice'=>'sap:'.$this->source->id])->assertRedirect();
        foreach(['ar','ap'] as $module)$this->get($this->url(['invoice_module'=>$module]))->assertOk()->assertViewHas('catalog',null)->assertSee('Hak akses untuk melihat invoice '.strtoupper($module).' belum tersedia.')->assertDontSee('QA-'.strtoupper($module).'-001');
        $this->postJson(route('capital.weekly.save','weekly_plan'),['_source_revision'=>session(GlobalSourceContext::KEY)['revision'],'bank_account_id'=>$this->account->id,'cutoff'=>'2026-12-12','week_start'=>'2026-12-14','request_key'=>(string)Str::uuid(),'reason'=>'Synthetic denied draft'])->assertForbidden();
    }

    public function test_saved_budget_url_keeps_invoice_type_and_uses_single_canonical_tab():void
    {
        $planning=app(WeeklyPlanning::class);
        $planning->shouldReceive('save')->once()->withArgs(fn($user,$kind,$input)=>$user->id===$this->operator->id&&$kind==='weekly_plan'&&array_column($input['selections'],'module')===['ar','ap'])
            ->andReturn(new CashWorkflow(['id'=>(string)Str::uuid(),'bank_account_id'=>$this->account->id,'company_id'=>$this->account->company_id,'cutoff'=>'2026-12-12','week_start'=>'2026-12-14','version'=>1,'revision'=>1,'status'=>'draft']));
        $response=$this->postJson(route('capital.weekly.save','weekly_plan'),['_source_revision'=>session(GlobalSourceContext::KEY)['revision'],'return_tab'=>'Rencana AP','invoice_module'=>'ap','selections'=>[['module'=>'ar'],['module'=>'ap']]])->assertOk();
        $this->assertStringContainsString('tab=Budget%20Mingguan',$response->json('url'));$this->assertStringContainsString('invoice_module=ap',$response->json('url'));
        $this->assertSame(0,CashWorkflow::where('bank_account_id',$this->account->id)->count());
    }
}
