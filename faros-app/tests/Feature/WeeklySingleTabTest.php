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

    public function test_working_capital_sidebar_link_requires_company_access(): void
    {
        $sidebarLink = 'data-nav-item="working-capital"';
        $this->get(route('context.index'))->assertOk()->assertSee($sidebarLink, false);

        $unscoped = User::factory()->create();
        $unscoped->roles()->attach($this->operator->roles()->sole());
        $this->actingAs($unscoped)->withSession([GlobalSourceContext::KEY => null])
            ->get(route('context.index'))->assertOk()->assertDontSee($sidebarLink, false);
        Http::assertNothingSent();
    }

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

    public function test_budget_master_has_clickable_company_scope_without_implicit_account_filter():void
    {
        $url=$this->url();$url=preg_replace('/&bank_account_id=\d+/','',$url);
        $r=$this->get($url)->assertOk()->assertSee('data-budget-drawer',false)->assertSee('data-budget-chart',false)->assertSee('data-budget-composition',false)->assertSee('Budget Mingguan per Perusahaan')->assertViewHas('dailyTotal');
        $this->assertArrayNotHasKey('bank_account_id',$r->viewData('f'));
        $this->assertSame(6,substr_count($r->getContent(),'class="wcw-master-kpi"'));
        $this->assertSame(1,$r->viewData('accounts')->count());$this->assertSame(0,CashWorkflow::where('bank_account_id',$this->account->id)->count());Http::assertNothingSent();
    }

    public function test_invalid_plan_keeps_other_accounts_visible_without_certifying_forecast():void
    {
        $peer=$this->account->replicate();$peer->account_number='SYNTHETIC-987654';$peer->account_hash=hash('sha256','SYNTHETIC-987654');$peer->save();
        $planning=app(WeeklyPlanning::class);$planning->shouldReceive('current')->andReturnUsing(function($id){if($id===$this->account->id)throw new \DomainException('SYNTHETIC_CORRUPTED_PLAN');return null;});
        $this->get($this->url())->assertOk()->assertSee('rekening lain tetap ditampilkan')->assertViewHas('accounts',fn($items)=>$items->count()===2)->assertViewHas('totals',fn($totals)=>$totals['ending']===null);Http::assertNothingSent();
    }

    public function test_document_bookmark_restores_namespace_but_never_authenticates_unsigned_fixture():void
    {
        // Metadata fixture only; deliberately unsigned, so following its canonical URL must fail evidence checks.
        $case=CashWorkflow::create(['id'=>(string)Str::uuid(),'kind'=>'weekly_plan','company_id'=>$this->account->company_id,'bank_account_id'=>$this->account->id,'sap_data_source_id'=>$this->source->id,'environment'=>'Testing','company_db'=>$this->source->company_db,'currency_code'=>'IDR','week_start'=>'2026-12-14','cutoff'=>'2026-12-12','revision'=>1,'maker_id'=>$this->operator->id,'status'=>'draft','payload'=>['data'=>['company_ids'=>[$this->account->company_id]]],'content_hash'=>str_repeat('0',64),'request_key'=>hash('sha256',(string)Str::uuid())]);
        $response=$this->get('/workspace/working-capital?'.http_build_query(['tab'=>'Budget Mingguan','case_id'=>$case->id]))->assertRedirect();$url=$response->headers->get('Location');$this->assertStringContainsString('cutoff=2026-12-12',$url);$this->assertStringContainsString('week_start=2026-12-14',$url);$this->assertStringContainsString('bank_account_id='.$this->account->id,$url);$this->get($url)->assertStatus(409);$this->assertSame('draft',$case->fresh()->status);Http::assertNothingSent();
    }

    public function test_prepared_workspace_worker_roundtrip_and_scope_invalidation():void
    {
        config(['weekly_workspace.prepared_display'=>true,'weekly_workspace.test_prepared_display'=>true,'queue.default'=>'database']);
        \Illuminate\Support\Facades\Queue::fake();
        $this->get($this->url())->assertOk()->assertSee('data-weekly-preparing',false)->assertDontSee('QA-AR-001');
        $jobs=\Illuminate\Support\Facades\Queue::pushed(\App\Jobs\WarmWeeklyBudget::class);$this->assertCount(1,$jobs);
        $job=$jobs[0];$this->assertStringNotContainsString('SYNTHETIC',$job->encryptedInput);
        \Illuminate\Support\Facades\Auth::forgetGuards();$this->assertNull(\Illuminate\Support\Facades\Auth::user());$job->handle();$this->actingAs($this->operator);
        $this->get($this->url())->assertOk()->assertViewHas('invoiceModule','ar')->assertSee('QA-AR-001')->assertSee('QA-AP-001');
        $this->getJson($this->url())->assertOk()->assertJsonPath('status','READY');
        $this->account->update(['version'=>$this->account->fresh()->version+1]);
        $this->getJson($this->url())->assertOk()->assertJsonPath('status','PREPARING');
        $this->assertSame(0,CashWorkflow::where('bank_account_id',$this->account->id)->count());Http::assertNothingSent();
    }

    public function test_prepared_budget_reuses_read_drawers_without_loading_gl_but_keeps_edit_separate():void
    {
        config(['weekly_workspace.prepared_display'=>true,'weekly_workspace.test_prepared_display'=>true,'queue.default'=>'database']);
        $this->mock(\App\Services\WorkingCapital\WeeklyBankDetails::class)->shouldNotReceive('read');
        \Illuminate\Support\Facades\Queue::fake();
        $this->getJson($this->url())->assertOk()->assertJsonPath('status','PREPARING');
        $jobs=\Illuminate\Support\Facades\Queue::pushed(\App\Jobs\WarmWeeklyBudget::class);$jobs[0]->handle();
        foreach(['opening','receipt','payment','projection','surplus','need'] as $drawer){
            $this->getJson($this->url(['drawer'=>$drawer]))->assertOk()->assertJsonPath('status','READY');
        }
        $this->assertCount(1,\Illuminate\Support\Facades\Queue::pushed(\App\Jobs\WarmWeeklyBudget::class));
        $this->getJson($this->url(['drawer'=>'edit']))->assertOk()->assertJsonPath('status','PREPARING');
        $this->assertCount(2,\Illuminate\Support\Facades\Queue::pushed(\App\Jobs\WarmWeeklyBudget::class));
        $this->getJson($this->url(['invoice_module'=>'ap']))->assertOk()->assertJsonPath('status','PREPARING');
        $this->assertSame(0,CashWorkflow::where('bank_account_id',$this->account->id)->count());Http::assertNothingSent();
    }

    public function test_prepared_budget_ignores_unrelated_generations_but_invalidates_own_source():void
    {
        config(['weekly_workspace.prepared_display'=>true,'weekly_workspace.test_prepared_display'=>true,'queue.default'=>'database']);
        \Illuminate\Support\Facades\Queue::fake();
        $this->getJson($this->url())->assertOk()->assertJsonPath('status','PREPARING');
        $jobs=\Illuminate\Support\Facades\Queue::pushed(\App\Jobs\WarmWeeklyBudget::class);$jobs[0]->handle();
        $other=$this->source->replicate();$other->environment='Production';$other->credential_reference='SYNTHETIC_BUDGET_OTHER_ENV';$other->save();
        DB::table('evidence_read_generations')->insert(['sap_data_source_id'=>$other->id,'module'=>'ar']);
        $this->getJson($this->url())->assertOk()->assertJsonPath('status','READY');
        $security=app(SecurityAdministration::class);
        $company=$security->company($this->admin,['company_code'=>'UNRELATED_BUDGET_QA','company_name'=>'Synthetic unauthorized company']);
        $hidden=$this->source->replicate();$hidden->company_id=$company->id;$hidden->company_db='SYNTHETIC_BUDGET_OTHER_COMPANY';$hidden->credential_reference='SYNTHETIC_BUDGET_OTHER_COMPANY';$hidden->save();
        DB::table('evidence_read_generations')->insert(['sap_data_source_id'=>$hidden->id,'module'=>'ap']);
        $this->getJson($this->url())->assertOk()->assertJsonPath('status','READY');
        DB::table('evidence_read_generations')->insert(['sap_data_source_id'=>$this->source->id,'module'=>'ar']);
        $this->getJson($this->url())->assertOk()->assertJsonPath('status','PREPARING');
        Http::assertNothingSent();
    }

    public function test_global_apply_same_source_reuses_budget_and_renders_current_revision():void
    {
        config(['weekly_workspace.prepared_display'=>true,'weekly_workspace.test_prepared_display'=>true,'queue.default'=>'database']);
        \Illuminate\Support\Facades\Queue::fake();
        $old=session(GlobalSourceContext::KEY)['revision'];
        $this->getJson($this->url())->assertOk()->assertJsonPath('status','PREPARING');
        $jobs=\Illuminate\Support\Facades\Queue::pushed(\App\Jobs\WarmWeeklyBudget::class);$jobs[0]->handle();
        $this->post('/context/source',['source_choice'=>'sap:'.$this->source->id,'return_page'=>'workspace','return_module'=>'working-capital','return_tab'=>'Budget Mingguan'])->assertRedirect();
        $fresh=session(GlobalSourceContext::KEY)['revision'];$this->assertNotSame($old,$fresh);
        $this->getJson($this->url())->assertOk()->assertJsonPath('status','READY');
        $this->get($this->url())->assertOk()->assertSee('name="_source_revision" value="'.$fresh.'"',false)->assertDontSee('value="'.$old.'"',false);
        $this->assertCount(1,\Illuminate\Support\Facades\Queue::pushed(\App\Jobs\WarmWeeklyBudget::class));
        $this->postJson(route('capital.weekly.save','weekly_plan'),['_source_revision'=>$old])->assertStatus(409);
        $this->post('/context/source',['source_choice'=>'faros:Production','return_page'=>'workspace','return_module'=>'working-capital','return_tab'=>'Budget Mingguan'])->assertRedirect();
        $this->getJson('/workspace/working-capital?tab=Budget%20Mingguan')->assertOk()->assertJsonPath('status','PREPARING');
        $this->assertSame(0,CashWorkflow::where('bank_account_id',$this->account->id)->count());Http::assertNothingSent();
    }

    public function test_global_apply_redirect_and_explicit_default_filters_share_budget_data():void
    {
        config(['weekly_workspace.prepared_display'=>true,'weekly_workspace.test_prepared_display'=>true,'queue.default'=>'database']);
        \Illuminate\Support\Facades\Queue::fake();
        $this->post('/context/source',['source_choice'=>'faros:Testing','return_page'=>'workspace','return_module'=>'working-capital','return_tab'=>'Budget Mingguan'])->assertRedirect();
        $url='/workspace/working-capital?tab=Budget%20Mingguan';
        $this->getJson($url)->assertOk()->assertJsonPath('status','PREPARING');
        $jobs=\Illuminate\Support\Facades\Queue::pushed(\App\Jobs\WarmWeeklyBudget::class);$jobs[0]->handle();
        $this->getJson($url.'&company=all&currency=IDR&invoice_module=ar&cutoff=2026-12-15&week_start=2026-12-21')->assertOk()->assertJsonPath('status','READY');
        $this->post('/context/source',['source_choice'=>'faros:Testing','return_page'=>'workspace','return_module'=>'working-capital','return_tab'=>'Budget Mingguan'])->assertRedirect();
        $this->getJson($url)->assertOk()->assertJsonPath('status','READY');
        $this->assertCount(1,\Illuminate\Support\Facades\Queue::pushed(\App\Jobs\WarmWeeklyBudget::class));
        Http::assertNothingSent();
    }

    public function test_budget_landing_exposes_ar_ap_entry_without_eager_invoice_loading():void
    {
        $peer=$this->account->replicate();$peer->account_number='QA654321';$peer->account_hash=hash('sha256','QA654321-inline');$peer->save();
        $this->mock(WeeklyInvoiceCatalog::class)->shouldNotReceive('page');
        $r=$this->get($this->url(['bank_account_id'=>null]))->assertOk()->assertViewHas('catalog',null)
            ->assertSee('data-weekly-planning-entry',false)->assertSee('Rencana AR')->assertSee('Rencana AP')->assertSee('data-weekly-inline-empty="ar"',false)->assertSee('data-weekly-inline-empty="ap"',false)->assertDontSee('QA-AR-001');
        $dom=new \DOMDocument();@$dom->loadHTML($r->getContent());$xpath=new \DOMXPath($dom);
        $select=$xpath->query('//*[@data-weekly-planning-form]//select[@name="bank_account_id"]')->item(0);
        $this->assertNotNull($select);$this->assertTrue($select->hasAttribute('required'));
        $this->assertSame('', $xpath->query('option',$select)->item(0)->getAttribute('value'));
        $this->assertSame(0,$xpath->query('option[@selected]',$select)->length);
        $this->assertSame(0,$xpath->query('//*[@data-weekly-planning-form]//button[@name="invoice_module"]')->length);
        $this->capturePlanningEntry('landing',$r->getContent());
        $this->assertSame(0,CashWorkflow::where('bank_account_id',$this->account->id)->count());Http::assertNothingSent();
    }

    public function test_ar_ap_entry_targets_existing_editor_with_selected_account_and_period():void
    {
        $landing=$this->get($this->url(['bank_account_id'=>null]))->assertOk();
        $landing->assertSee('data-weekly-inline-invoices="ar"',false)->assertSee('data-weekly-inline-invoices="ap"',false)->assertSee('QA-AR-001')->assertSee('QA-AP-001');
        $this->assertLessThan(strpos($landing->getContent(),'Budget Mingguan per Perusahaan'),strpos($landing->getContent(),'data-weekly-inline-invoices="ap"'));
        $this->assertSame(1,substr_count($landing->getContent(),'data-weekly-editor '));
        $this->capturePlanningEntry('landing',$landing->getContent());
        foreach(['ar','ap']as $module){
            $r=$this->get($this->url(['drawer'=>'edit','invoice_module'=>$module]))->assertOk()->assertViewHas('invoiceModule',$module)
                ->assertViewHas('account',fn($a)=>$a->id===$this->account->id)->assertViewHas('week','2026-12-14')->assertViewHas('cutoff','2026-12-12')
                ->assertSee('QA-'.strtoupper($module).'-001')->assertSee('data-weekly-save',false)->assertSee('data-weekly-invoice',false);
            $dom=new \DOMDocument();@$dom->loadHTML($r->getContent());$xpath=new \DOMXPath($dom);
            $this->assertSame(1,$xpath->query('//form[not(@data-weekly-planning-form)]//select[@name="bank_account_id"]/option[@selected and @value="'.$this->account->id.'"]')->length);
            $this->capturePlanningEntry($module,$r->getContent());
        }
        $this->assertSame(0,CashWorkflow::where('bank_account_id',$this->account->id)->count());Http::assertNothingSent();
    }

    private function capturePlanningEntry(string $name,string $html):void
    {
        $inline=getenv('FAROS_WEEKLY_INLINE_CAPTURE')==='1';if(!$inline&&getenv('FAROS_WEEKLY_AR_AP_CAPTURE')!=='1')return;
        $dir=storage_path('app/private/'.($inline?'weekly-inline-ar-ap-qa':'weekly-ar-ap-entry-qa'));if(!is_dir($dir))mkdir($dir,0700,true);
        $html=preg_replace('/(<meta name="csrf-token" content=")[^"]*/','$1REDACTED',$html);
        $html=preg_replace('/(<input[^>]*name="(?:_token|_source_revision)"[^>]*value=")[^"]*/','$1REDACTED',$html);
        file_put_contents($dir.'/'.$name.'.html',$html);
    }

    public function test_thirteen_authorized_companies_sixty_one_accounts_and_visual_read_fixture():void
    {
        $security=app(SecurityAdministration::class);$members=[$this->account->company_id];
        foreach(range(1,12) as $i){
            $company=$security->company($this->admin,['company_code'=>'BUDGET_QA_'.str_pad((string)$i,2,'0',STR_PAD_LEFT),'company_name'=>'Synthetic budget scope '.$i]);$members[]=$company->id;
            $security->grantCompany($this->admin,$this->operator->id,$company->id,true,false);
            $source=SapDataSource::create(['company_id'=>$company->id,'environment'=>'Testing','company_db'=>'SYNTHETIC_BUDGET_'.$i,'credential_reference'=>'SYNTHETIC_BUDGET_'.$i,'base_url'=>'https://erp.example.invalid:50000/b1s/v2','version'=>1,'is_active'=>true]);
            foreach(range(1,5) as $j)BankAccount::create(['company_id'=>$company->id,'environment'=>'Testing','sap_data_source_id'=>$source->id,'bank_code'=>'QA_BANK_'.$j,'account_number'=>'QA'.str_pad((string)($i*100+$j),8,'0',STR_PAD_LEFT),'account_hash'=>hash('sha256','BUDGET_QA_'.$i.'_'.$j),'last_four'=>str_pad((string)($i*100+$j),4,'0',STR_PAD_LEFT),'currency_code'=>'IDR','is_active'=>true]);
        }
        $accounts=BankAccount::whereIn('company_id',$members)->get();$plans=[];$positions=[];$forecasts=[];$projector=app(\App\Services\WorkingCapital\WeeklyCashProjection::class);
        foreach($accounts as $bank){
            $index=array_search($bank->company_id,$members,true);$opening=$index===3?'5000000.0000':'200000000.0000';
            $positions[$bank->id]=['account_id'=>$bank->id,'balance'=>$opening,'candidate'=>null,'date'=>'2026-12-12','statement_id'=>null,'status'=>'VALID','reason'=>'Synthetic UI fixture; not external bank evidence'];
            $lines=[];foreach(['ar'=>'15000000.1250','ap'=>'25000000.0250'] as $module=>$amount)$lines[]=['id'=>(string)Str::uuid(),'module'=>$module,'run_id'=>(string)Str::uuid(),'snapshot_id'=>(string)Str::uuid(),'source_id'=>$bank->sap_data_source_id,'source_version'=>1,'invoice_key'=>'SYNTHETIC-'.$module.'-'.$bank->id,'doc_num'=>'QA-'.strtoupper($module).'-'.$bank->id,'partner'=>'Synthetic '.($module==='ar'?'customer':'vendor').' '.$index,'due_date'=>'2026-12-16','original'=>'50000000.0000','outstanding'=>'50000000.0000','amount'=>$amount,'date'=>$module==='ar'?'2026-12-17':'2026-12-14','probability'=>80,'priority'=>'Normal','pic'=>'Synthetic Finance','note'=>'Synthetic UI fixture','matching_status'=>'UNMATCHED'];
            $payload=['company_ids'=>[$bank->company_id],'selections'=>$lines,'expenses'=>[['id'=>(string)Str::uuid(),'category'=>'salary','description'=>'Synthetic payroll','amount'=>'1250000.1250','date'=>'2026-12-18','priority'=>'High','non_ap'=>true]],'receipts'=>[],'minimum_cash'=>'1000000.0000','confirmed'=>false];
            $plan=new CashWorkflow(['id'=>(string)Str::uuid(),'kind'=>'weekly_plan','company_id'=>$bank->company_id,'bank_account_id'=>$bank->id,'sap_data_source_id'=>$bank->sap_data_source_id,'environment'=>'Testing','company_db'=>'SYNTHETIC_BUDGET','currency_code'=>'IDR','week_start'=>'2026-12-14','cutoff'=>'2026-12-12','maker_id'=>$this->operator->id,'status'=>'draft','revision'=>1,'version'=>1,'payload'=>['data'=>$payload]]);$plans[$bank->id]=$plan;
            $daily=$projector->account('2026-12-14',$opening,$payload);$forecasts[$bank->id]=['opening'=>$positions[$bank->id],'ar'=>'15000000.1250','receipts'=>'15000000.1250','other_receipt'=>'0.0000','weighted_ar'=>'12000000.1000','ap'=>'25000000.0250','expense'=>'1250000.1250','before_funding'=>$daily['days'][6]['before_funding'],'funding_in'=>'0.0000','funding_out'=>'0.0000','ending'=>$daily['days'][6]['ending'],'reserve'=>'1000000.0000','free_cash'=>$daily['days'][6]['free']];
        }
        $planning=\Mockery::mock(WeeklyPlanning::class)->makePartial();$planning->shouldReceive('balance')->andReturnUsing(fn($u,$id,$date)=>$positions[$id]);$planning->shouldReceive('current')->andReturnUsing(fn($id,$week,$kind='weekly_plan')=>$kind==='weekly_plan'?$plans[$id]:null);$planning->shouldReceive('forecast')->andReturnUsing(fn($u,$p)=>$forecasts[$p->bank_account_id]);app()->instance(WeeklyPlanning::class,$planning);
        $this->post('/context/source',['source_choice'=>'faros:Testing'])->assertRedirect();
        $before=CashWorkflow::count();$r=$this->get('/workspace/working-capital?'.http_build_query(['tab'=>'Budget Mingguan','cutoff'=>'2026-12-12','week_start'=>'2026-12-14','company'=>'all','bank_account_id'=>$this->account->id]))->assertOk();
        $this->assertCount(13,$r->viewData('selected'));$this->assertCount(61,$r->viewData('accounts'));$this->assertCount(13,$r->viewData('companyForecasts'));$this->assertNotNull($r->viewData('dailyTotal')['need']);$this->assertSame($before,CashWorkflow::count());
        if(getenv('FAROS_WEEKLY_MASTER_CAPTURE')==='1'){
            // Capture the stable view after the one-request global-source confirmation has aged out.
            $r=$this->get($this->url(['company'=>'all']))->assertOk();
            $html=$r->getContent();$html=preg_replace('/(<meta name="csrf-token" content=")[^"]*/','$1REDACTED',$html);$html=preg_replace('/(<input[^>]*name="(?:_token|_source_revision)"[^>]*value=")[^"]*/','$1REDACTED',$html);file_put_contents(base_path('../docs/evidence/weekly-budget-master/2026-12-17/budget-synthetic.html'),$html);
        }
        Http::assertNothingSent();
    }
}
