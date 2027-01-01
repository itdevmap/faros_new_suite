<?php
namespace Tests\Feature;
use App\Models\{ArDocumentResult,ApDocumentResult,CashSnapshot,CashWorkflow};
use App\Services\Reconciliation\{ArAnalysis,ApAnalysis};
use App\Services\WorkingCapital\{WeeklyPlanning,WeeklyInvoiceCatalog,CashEvidence};
use Carbon\CarbonImmutable as C;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\{DB,Http};
use Illuminate\Support\Str;
use Tests\Support\{ReconciliationFixture,ArFixture,ApFixture,WorkingCapitalFixture};
use Tests\TestCase;

class WeeklyWorkspaceTest extends TestCase
{
    use DatabaseTransactions,ReconciliationFixture,ArFixture,ApFixture,WorkingCapitalFixture;
    private array $line;
    protected function setUp():void
    {
        parent::setUp();C::setTestNow('2026-11-08 12:00:00 Asia/Jakarta');$this->financeFixture();$this->objects=$this->arObjects();$o=$this->apObjects();
        foreach(['Invoices','PurchaseInvoices'] as $family){$o[$family][0]['DocumentStatus']='bost_Open';$o[$family][0]['PaidToDate']='0';unset($o[$family][0]['UpdateDate']);}
        $this->sap=$this->snapshot($o);foreach(['ar'=>ArAnalysis::class,'ap'=>ApAnalysis::class] as $m=>$class){$s=app($class);$run=$s->request($this->maker,['sap_snapshot_id'=>$this->sap->id,'cutoff'=>$this->sap->period_end,'currency'=>'IDR','request_key'=>(string)Str::uuid()],false);$s->execute($run->id);}
        $item=app(WeeklyInvoiceCatalog::class)->page($this->maker,$this->account,'ar',[])['items'][0];
        $this->line=['module'=>'ar','id'=>$item['id'],'run_id'=>$item['run_id'],'amount'=>'50000.2500','date'=>'2026-11-09','probability'=>80,'priority'=>'Normal','note'=>'Synthetic weekly selection','pic'=>'Finance QA'];
        Http::swap(new \Illuminate\Http\Client\Factory);Http::preventStrayRequests();
    }
    protected function tearDown():void {C::setTestNow();parent::tearDown();}
    private function input(array $changes=[]):array {return array_replace(['bank_account_id'=>$this->account->id,'cutoff'=>'2026-11-02','week_start'=>'2026-11-09','base_id'=>null,'confirmed'=>true,'request_key'=>(string)Str::uuid(),'reason'=>'Synthetic weekly planning','minimum_cash'=>'10000','selections'=>[$this->line],'expenses'=>[['category'=>'salary','description'=>'Synthetic non AP payroll','amount'=>'25000.1250','date'=>'2026-11-10','priority'=>'High','non_ap'=>true]]],$changes);}
    private function approveWeekly(CashWorkflow $w):CashSnapshot {$s=app(WeeklyPlanning::class);$s->transition($this->maker,$w->id,'submit',1);$s->transition($this->reviewer,$w->id,'review',2);$s->transition($this->approver,$w->id,'approve',3);return CashSnapshot::where('cash_workflow_id',$w->id)->sole();}
    public function test_manual_non_ar_receipts_use_same_plan_decimal_forecast_and_duplicate_guard():void
    {
        $service=app(WeeklyPlanning::class);$receipt=['category'=>'rental_receipt','reference'=>'RENT-QA-DEC','description'=>'Synthetic non-AR rental receipt','payee'=>'Synthetic tenant','date'=>'2026-11-10','amount'=>'7000.1250','non_ar'=>true];
        $input=$this->input(['receipts'=>[$receipt]]);$plan=$service->save($this->maker,'weekly_plan',$input);$this->assertSame($plan->id,$service->save($this->maker,'weekly_plan',$input)->id);
        $forecast=$service->forecast($this->maker,$plan);$this->assertSame('7000.1250',$forecast['other_receipt']);$this->assertSame('57000.3750',$forecast['receipts']);$this->assertSame('932000.2500',$forecast['before_funding']);
        $overview=app(\App\Services\WorkingCapital\WeeklyOverview::class)->read($this->maker,['next_week'=>'2026-11-09','cutoff'=>'2026-11-02','companies'=>[['id'=>$this->company->id,'code'=>'SYNTHETIC_QA','rows'=>[['account_id'=>$this->account->id]]]]]);$this->assertSame($forecast['receipts'],$overview['totals']['receipts']);$this->assertSame('7000.1250',$overview['totals']['other_receipt']);
        $daily=app(\App\Services\WorkingCapital\WeeklyCashProjection::class)->account($plan->week_start,'900000.0000',$plan->payload['data']);$this->assertSame($forecast['before_funding'],$daily['days'][6]['before_funding']);
        $peer=$this->account->replicate();$peer->account_number='SYNTHETIC-SECOND-456789';$peer->account_hash=hash('sha256','SYNTHETIC-SECOND-456789');$peer->last_four='6789';$peer->gl_account='QA_SECOND_BANK_GL';$peer->save();
        try{$service->save($this->maker,'weekly_plan',$this->input(['bank_account_id'=>$peer->id,'selections'=>[],'receipts'=>[$receipt]]));$this->fail('Manual receipt duplicated across bank accounts');}catch(\DomainException $e){$this->assertSame('CASH_PLAN_DUPLICATE',$e->getMessage());}
        $this->assertSame(0,CashWorkflow::where('bank_account_id',$peer->id)->count());
        try{$service->save($this->maker,'weekly_plan',$this->input(['base_id'=>$plan->id,'receipts'=>[$receipt+['invoice_key'=>'AR-CANNOT-DUPLICATE']]]));$this->fail('AR reference was allowed as manual receipt');}catch(\Illuminate\Validation\ValidationException $e){$this->assertArrayHasKey('receipts.0.invoice_key',$e->errors());}
        $this->assertNull($plan->approver_id);Http::assertNothingSent();
    }
    public function test_restricted_cash_breakout_is_exact_bounded_and_preserved_for_older_clients():void
    {
        $service=app(WeeklyPlanning::class);$plan=$service->save($this->maker,'weekly_plan',$this->input(['restricted_cash'=>'5000.1250']));$forecast=$service->forecast($this->maker,$plan);$this->assertSame('5000.1250',$forecast['restricted_cash']);$this->assertSame('10000.0000',$forecast['reserve']);$this->assertSame('915000.1250',$forecast['free_cash']);
        $revision=$service->save($this->maker,'weekly_plan',$this->input(['base_id'=>$plan->id]));$this->assertSame('5000.1250',$revision->payload['data']['restricted_cash']);
        try{$service->save($this->maker,'weekly_plan',$this->input(['base_id'=>$revision->id,'restricted_cash'=>'10000.0001']));$this->fail('Restricted portion exceeded gross reserve');}catch(\DomainException $e){$this->assertSame('WEEKLY_RESTRICTED_EXCEEDS_RESERVE',$e->getMessage());}
        $this->assertSame($revision->id,$service->current($this->account->id,'2026-11-09')->id);Http::assertNothingSent();
    }
    public function test_weekly_invoice_and_cutoff_amounts_use_two_decimals_without_financial_writes():void
    {
        $before=CashWorkflow::count();$this->actingAs($this->maker);
        foreach(['Rencana AR'=>'Rp 200.000,00','Rencana AP'=>'Rp 300.000,00','Saldo Cut-off'=>'Rp 900.000,00'] as $tab=>$expected){
            $response=$this->get('/workspace/working-capital?'.http_build_query(['mode'=>'operational','company'=>$this->company->id,'tab'=>$tab,'cutoff'=>'2026-11-02','week_start'=>'2026-11-09','bank_account_id'=>$this->account->id]));
            $response->assertOk()->assertSee($expected);
            if($tab!=='Saldo Cut-off')$response->assertSee('data-wc-amount',false);
        }
        $this->assertSame($before,CashWorkflow::count());Http::assertNothingSent();
    }

    public function test_database_holding_designation_drives_ui_and_is_rechecked_before_funding_submission():void
    {
        Http::fake(function($r){if(str_ends_with($r->url(),'/Login'))return Http::response(['SessionId'=>'synthetic-contract']);if(str_ends_with($r->url(),'/Logout'))return Http::response('',204);return Http::response(['value'=>$this->bankCoaContract($r)]);});
        $this->cashCutoff='2026-11-02';
        $holding=$this->cashPeer();config(['weekly_workspace.holding_company_ids'=>[]]);
        $settings=app(\App\Services\WorkingCapital\HoldingConfiguration::class);
        $settings->set($this->admin,$holding->company_id,true,1);
        $url='/workspace/working-capital?'.http_build_query(['mode'=>'operational','tab'=>'Funding Holding','cutoff'=>'2026-11-02','week_start'=>'2026-11-09']);
        $this->actingAs($this->maker)->get($url)->assertOk()->assertDontSee('Holding belum dikonfigurasi')->assertDontSee('FAROS_HOLDING_COMPANY_IDS');
        $service=app(WeeklyPlanning::class);
        $leg=$service->save($this->maker,'holding_leg',$this->input(['selections'=>[],'expenses'=>[],'target_account_id'=>$holding->id,'leg'=>'contribution','mechanism'=>'cash_pooling','amount'=>'1000','date'=>'2026-11-10']));
        $settings->set($this->admin,$holding->company_id,false,2);
        try{$service->transition($this->maker,$leg->id,'submit',1);$this->fail('Removed holding was submitted');}
        catch(\DomainException $e){$this->assertSame('WEEKLY_HOLDING_NOT_CONFIGURED',$e->getMessage());}
        $this->assertSame('draft',$leg->fresh()->status);
        $this->actingAs($this->maker)->get($url)->assertOk()->assertSee('Hubungi Admin')->assertDontSee('FAROS_HOLDING_COMPANY_IDS');
    }
    public function test_partial_native_ar_ap_and_expenses_are_durable_revisions_and_exact_forecast():void
    {
        $s=app(WeeklyPlanning::class);$i=$this->input();$w=$s->save($this->maker,'weekly_plan',$i);$this->assertSame($w->id,$s->save($this->maker,'weekly_plan',$i)->id);$f=$s->forecast($this->maker,$w);
        $this->assertSame('50000.2500',$f['ar']);$this->assertSame('40000.2000',$f['weighted_ar']);$this->assertSame('25000.1250',$f['expense']);$this->assertSame('925000.1250',$f['before_funding']);
    }
    public function test_native_inline_ar_ap_share_one_prepared_editor_and_one_plan():void
    {
        config(['weekly_workspace.prepared_display'=>true,'weekly_workspace.test_prepared_display'=>true,'queue.default'=>'database']);
        \Illuminate\Support\Facades\Queue::fake();
        $url='/workspace/working-capital?'.http_build_query(['mode'=>'operational','tab'=>'Budget Mingguan','bank_account_id'=>$this->account->id,'environment'=>'Testing','cutoff'=>'2026-11-02','week_start'=>'2026-11-09']);
        $this->actingAs($this->maker)->getJson($url)->assertOk()->assertJsonPath('status','PREPARING');
        $jobs=\Illuminate\Support\Facades\Queue::pushed(\App\Jobs\WarmWeeklyBudget::class);$this->assertCount(1,$jobs);$jobs[0]->handle();
        $r=$this->get($url)->assertOk()->assertSee('data-weekly-inline-invoices="ar"',false)->assertSee('data-weekly-inline-invoices="ap"',false)->assertViewHas('catalogs',fn($c)=>!empty($c['ar']['items'])&&!empty($c['ap']['items']));
        $this->assertSame(1,substr_count($r->getContent(),'data-weekly-editor '));
        $catalog=app(WeeklyInvoiceCatalog::class)->page($this->maker,$this->account,'ap',[]);$ap=$catalog['items'][0];
        $input=$this->input();$input['selections'][]=['module'=>'ap','id'=>$ap['id'],'run_id'=>$ap['run_id'],'amount'=>'10000.1250','date'=>'2026-11-10','priority'=>'High','probability'=>100];
        $plan=app(WeeklyPlanning::class)->save($this->maker,'weekly_plan',$input);
        $this->assertSame(['ar','ap'],array_column($plan->payload['data']['selections'],'module'));
        $this->assertSame('10000.1250',app(WeeklyPlanning::class)->forecast($this->maker,$plan)['ap']);Http::assertNothingSent();
    }

    public function test_invoice_catalog_is_native_open_source_scoped_and_reads_no_sap():void
    {
        $catalog=app(WeeklyInvoiceCatalog::class);$ar=$catalog->page($this->maker,$this->account,'ar',[]);$ap=$catalog->page($this->maker,$this->account,'ap',[]);
        $this->assertSame('200000.0000',$ar['items'][0]['outstanding']);$this->assertSame('300000.0000',$ap['items'][0]['outstanding']);Http::assertNothingSent();
        $this->expectException(\Illuminate\Database\Eloquent\ModelNotFoundException::class);$catalog->item($this->maker,$this->account,'ap',$ar['items'][0]['id']);
    }
    public function test_overallocation_duplicate_line_and_missing_expense_declaration_are_refused():void
    {
        foreach(['too_much','duplicate','ap_expense'] as $type){$input=$this->input();if($type==='too_much')$input['selections'][0]['amount']='200001';if($type==='duplicate')$input['selections'][]=$this->line;if($type==='ap_expense')$input['expenses'][0]['non_ap']=false;
            try{app(WeeklyPlanning::class)->save($this->maker,'weekly_plan',$input);$this->fail('Unsafe draft accepted: '.$type);}catch(\DomainException|\Illuminate\Validation\ValidationException $e){$this->assertNotEmpty($e->getMessage());}}
        $this->assertSame(0,CashWorkflow::where('kind','weekly_plan')->where('bank_account_id',$this->account->id)->count());
    }
    public function test_new_operational_tabs_render_without_creating_financial_workflows():void
    {
        $before=CashWorkflow::count();$this->actingAs($this->maker);
        foreach(['Saldo Cut-off','Budget Mingguan','Rencana AR','Rencana AP','Forecast','Funding Holding','Budget vs Actual'] as $tab)$this->get('/workspace/working-capital?'.http_build_query(['mode'=>'operational','company'=>$this->company->id,'tab'=>$tab,'cutoff'=>'2026-11-02','week_start'=>'2026-11-09','bank_account_id'=>$this->account->id]))->assertOk()->assertSee('data-weekly-workspace',false);
        $this->assertSame($before,CashWorkflow::count());Http::assertNothingSent();
    }
    public function test_independent_review_approval_freezes_plan_and_stale_edits_cannot_overwrite_it():void
    {
        $service=app(WeeklyPlanning::class);$w=$service->save($this->maker,'weekly_plan',$this->input());
        $w=$service->transition($this->maker,$w->id,'submit',1);
        try{$service->transition($this->maker,$w->id,'review',2);$this->fail('Maker reviewed own plan');}catch(\DomainException|\Illuminate\Auth\Access\AuthorizationException $e){$this->assertNotEmpty($e->getMessage());}
        $w=$service->transition($this->reviewer,$w->id,'review',2);$w=$service->transition($this->approver,$w->id,'approve',3);
        $this->assertSame('approved',$w->status);$snapshot=CashSnapshot::where('cash_workflow_id',$w->id)->sole();$proof=app(CashEvidence::class)->snapshot($snapshot);$this->assertSame('50000.2500',$proof['result']['ar']);
        $hash=$snapshot->content_hash;
        $new=$service->save($this->maker,'weekly_plan',$this->input(['base_id'=>$w->id,'revision'=>true,'expenses'=>[]]));$this->assertSame($w->id,$new->revision_of_id);$this->assertSame(2,$new->revision);$this->assertSame($hash,$snapshot->fresh()->content_hash);
        try{$service->save($this->maker,'weekly_plan',$this->input(['base_id'=>$w->id,'revision'=>true]));$this->fail('Parallel edit overwrote current draft');}catch(\DomainException $e){$this->assertSame('CASH_REVISION_STALE',$e->getMessage());}
    }
    public function test_missing_cutoff_rejection_comment_and_wrong_date_are_not_silently_accepted():void
    {
        $s=app(WeeklyPlanning::class);$w=$s->save($this->maker,'weekly_plan',$this->input(['cutoff'=>'2026-11-08']));
        try{$s->transition($this->maker,$w->id,'submit',1);$this->fail('Missing cutoff accepted');}catch(\DomainException $e){$this->assertSame('WEEKLY_CUTOFF_UNPROVEN',$e->getMessage());}
        $this->assertSame('draft',$w->fresh()->status);
        $i=$this->input(['bank_account_id'=>$this->account->id,'base_id'=>$w->id]);$i['selections'][0]['date']='2026-11-16';
        try{$s->save($this->maker,'weekly_plan',$i);$this->fail('Date outside week accepted');}catch(\DomainException $e){$this->assertSame('WEEKLY_DATE_OUTSIDE_WEEK',$e->getMessage());}
    }
    public function test_two_holding_legs_are_approved_separately_and_group_cash_is_neutral():void
    {
        Http::fake(function($r){if(str_ends_with($r->url(),'/Login'))return Http::response(['SessionId'=>'synthetic-contract']);if(str_ends_with($r->url(),'/Logout'))return Http::response('',204);return Http::response(['value'=>$this->bankCoaContract($r)]);});
        $this->cashCutoff='2026-11-02';$holding=$this->cashPeer();$target=$this->cashPeer();config(['weekly_workspace.holding_company_ids'=>[$holding->company_id]]);
        $service=app(WeeklyPlanning::class);$plans=[];
        foreach([$this->account,$holding,$target] as $bank){$expenses=$bank->id===$target->id?[['category'=>'project','description'=>'Synthetic non AP capital expense','amount'=>'1200000','date'=>'2026-11-11','priority'=>'High','non_ap'=>true]]:[];
            $w=$service->save($this->maker,'weekly_plan',$this->input(['bank_account_id'=>$bank->id,'selections'=>[],'expenses'=>$expenses,'minimum_cash'=>'100000']));$plans[$bank->id]=$this->approveWeekly($w);}
        $leg=$this->input(['bank_account_id'=>$this->account->id,'selections'=>[],'expenses'=>[],'target_account_id'=>$holding->id,'leg'=>'contribution','mechanism'=>'cash_pooling','amount'=>'300000','date'=>'2026-11-10']);
        $a=$service->save($this->maker,'holding_leg',$leg);$pool=$this->approveWeekly($a);
        $b=$service->save($this->maker,'holding_leg',array_replace($leg,['bank_account_id'=>$holding->id,'target_account_id'=>$target->id,'leg'=>'distribution','pool_id'=>$pool->id,'date'=>'2026-11-11','request_key'=>(string)Str::uuid()]));$this->approveWeekly($b);
        $total='0.0000';$before='0.0000';foreach($plans as $snapshot){$f=$service->forecast($this->maker,CashWorkflow::findOrFail($snapshot->cash_workflow_id));$total=\App\Support\Decimal::add($total,$f['ending']);$before=\App\Support\Decimal::add($before,$f['before_funding']);}
        $report=app(\App\Services\WorkingCapital\WeeklyScopeReport::class)->rows($this->approver,['company_ids'=>[$this->company->id,$holding->company_id,$target->company_id],'environment'=>'Testing','currency'=>'IDR','cutoff'=>'2026-11-02','week_start'=>'2026-11-09','section'=>'funding']);$fundingRows=array_values(array_filter($report['rows'],fn($r)=>$r[7]==='funding_approved_asof'));$this->assertCount(2,$fundingRows);$this->assertSame(2,count(array_unique(array_column($fundingRows,6))));
        $revision=$service->save($this->maker,'weekly_plan',$this->input(['base_id'=>$plans[$this->account->id]->cash_workflow_id,'revision'=>true,'selections'=>[],'expenses'=>[],'minimum_cash'=>'850000']));
        try{$service->transition($this->maker,$revision->id,'submit',1);$this->fail('Revision consumed cash committed to holding');}catch(\DomainException $e){$this->assertSame('CASH_FUNDING_CAPACITY_EXCEEDED',$e->getMessage());}
        $fundingRevision=$service->save($this->maker,'holding_leg',array_replace($leg,['base_id'=>$a->id,'revision'=>true,'request_key'=>(string)Str::uuid()]));try{$service->transition($this->maker,$fundingRevision->id,'submit',1);$this->fail('Contribution revision broke approved pool dependency');}catch(\DomainException $e){$this->assertSame('WEEKLY_FUNDING_REVISION_HAS_DEPENDENTS',$e->getMessage());}
        $this->assertSame($before,$total);$this->assertSame(2,CashSnapshot::where('kind','holding_leg')->whereIn('company_id',[$this->company->id,$holding->company_id])->count());
        $bad=$service->save($this->maker,'holding_leg',array_replace($leg,['bank_account_id'=>$holding->id,'target_account_id'=>$target->id,'leg'=>'distribution','pool_id'=>$pool->id,'date'=>'2026-11-09','request_key'=>(string)Str::uuid()]));
        try{$service->transition($this->maker,$bad->id,'submit',1);$this->fail('Pool spent twice or before receipt');}catch(\DomainException $e){$this->assertSame('WEEKLY_POOL_CAPACITY_OR_TIMING',$e->getMessage());}
    }
    public function test_contribution_reserves_later_week_obligations_without_future_ar_as_cash():void
    {
        Http::fake(function($r){if(str_ends_with($r->url(),'/Login'))return Http::response(['SessionId'=>'synthetic-contract']);if(str_ends_with($r->url(),'/Logout'))return Http::response('',204);return Http::response(['value'=>$this->bankCoaContract($r)]);});$this->cashCutoff='2026-11-02';$holding=$this->cashPeer();config(['weekly_workspace.holding_company_ids'=>[$holding->company_id]]);$service=app(WeeklyPlanning::class);
        foreach([$this->account,$holding] as $bank){$expenses=$bank->id===$this->account->id?[['category'=>'salary','description'=>'Synthetic later payroll','amount'=>'700000','date'=>'2026-11-11','priority'=>'High','non_ap'=>true]]:[];$plan=$service->save($this->maker,'weekly_plan',$this->input(['bank_account_id'=>$bank->id,'selections'=>[],'expenses'=>$expenses,'minimum_cash'=>'100000']));$this->approveWeekly($plan);}
        Http::swap(new \Illuminate\Http\Client\Factory);Http::preventStrayRequests();
        $input=$this->input(['selections'=>[],'expenses'=>[],'target_account_id'=>$holding->id,'leg'=>'contribution','mechanism'=>'cash_pooling','amount'=>'200000','date'=>'2026-11-10']);$bad=$service->save($this->maker,'holding_leg',$input);
        try{$service->transition($this->maker,$bad->id,'submit',1);$this->fail('Contribution consumed later payroll reserve');}catch(\DomainException $e){$this->assertSame('CASH_FUNDING_CAPACITY_EXCEEDED',$e->getMessage());}
        $good=$service->save($this->maker,'holding_leg',array_replace($input,['base_id'=>$bad->id,'amount'=>'100000','request_key'=>(string)Str::uuid()]));$proof=app(\App\Services\WorkingCapital\WeeklyFunding::class)->validate($this->maker,$good);$this->assertSame('100000.0000',$proof['capacity']);$this->assertSame('draft',$bad->fresh()->status);Http::assertNothingSent();
    }
    public function test_actual_expense_uses_matched_cash_and_independent_approval_without_duplicate_allocation():void
    {
        $bank=app(\App\Services\Reconciliation\ReconciliationWorkflow::class)->createBank($this->maker,$this->bankInput());$this->approvedCase($bank);
        $service=app(WeeklyPlanning::class);$expense=['category'=>'operational','description'=>'Synthetic non AP expense','amount'=>'250000','date'=>'2026-11-02','priority'=>'High','non_ap'=>true];
        $w=$service->save($this->maker,'weekly_plan',$this->input(['cutoff'=>'2026-11-01','week_start'=>'2026-11-02','selections'=>[],'expenses'=>[$expense]]));$snapshot=$this->approveWeekly($w);
        $line=$snapshot->payload['input']['data']['expenses'][0];$tx=collect($this->tx)->first(fn($t)=>$t->transaction_date==='2026-11-02');
        $input=$this->input(['cutoff'=>'2026-11-01','week_start'=>'2026-11-02','selections'=>[],'expenses'=>[],'plan_snapshot_id'=>$snapshot->id,'transaction_id'=>$tx->id,'line_key'=>'expense:'.$line['id'],'amount'=>'300000']);
        $entry=$service->save($this->maker,'weekly_actual',$input);$this->approveWeekly($entry);
        $this->assertSame('approved',$entry->fresh()->status);
        $actual=app(\App\Services\WorkingCapital\WeeklyActual::class)->read($this->maker,$snapshot);$this->assertSame('300000.0000',$actual['known']['expense']);$this->assertFalse($actual['complete']);$this->assertNull($actual['variance']['expense']);
        try{$service->save($this->maker,'weekly_actual',array_replace($input,['request_key'=>(string)Str::uuid()]));$this->fail('Cash allocated twice');}catch(\DomainException $e){$this->assertSame('WEEKLY_ACTUAL_ALREADY_ALLOCATED',$e->getMessage());}
    }
    public function test_manual_receipt_actual_requires_matched_incoming_cash_and_rejects_native_ar():void
    {
        $objects=$this->apObjects();$objects['JournalEntries'][]=['JdtNum'=>99991,'ReferenceDate'=>'2026-11-03','OriginalJournal'=>'ttJournalEntry','Original'=>99991,'JournalEntryLines'=>[['Line_ID'=>0,'AccountCode'=>'BANK_GL','ShortName'=>'BANK_GL','Debit'=>'10000','Credit'=>'0'],['Line_ID'=>1,'AccountCode'=>'AP_GL','ShortName'=>'AP_GL','Debit'=>'0','Credit'=>'10000']]];$this->sap=$this->snapshot($objects,'2026-10-31','2026-11-03');
        $csv=str_replace(['#Period Start: 2026-11-01','#Period End: 2026-11-02','#Closing Balance: 900000'],['#Period Start: 2026-10-31','#Period End: 2026-11-03','#Closing Balance: 910000'],file_get_contents(base_path('tests/Fixtures/bank-documents/parsing/statement-valid.csv')));$csv=rtrim($csv)."\n2026-11-03,NONAR-QA,TEST REFUND,0,10000,910000\n";$this->cashStatement($csv);
        $refund=\App\Models\BankTransaction::where('bank_account_id',$this->account->id)->where('credit_amount','10000.0000')->sole();$incoming=collect($this->tx)->first(fn($tx)=>$tx->credit_amount==='200000.0000');$payment=collect($this->tx)->first(fn($tx)=>$tx->debit_amount==='300000.0000');
        $bank=app(\App\Services\Reconciliation\ReconciliationWorkflow::class)->createBank($this->maker,array_replace($this->bankInput([['bank_transaction_id'=>$incoming->id,'gl_key'=>'2:0','amount'=>'200000'],['bank_transaction_id'=>$payment->id,'gl_key'=>'3:0','amount'=>'300000'],['bank_transaction_id'=>$refund->id,'gl_key'=>'99991:0','amount'=>'10000']]),['cutoff'=>'2026-11-03']));$this->approvedCase($bank);Http::swap(new \Illuminate\Http\Client\Factory);Http::preventStrayRequests();
        $receipt=['category'=>'refund','reference'=>'NONAR-QA','description'=>'Synthetic refund','payee'=>'Synthetic payer','date'=>'2026-11-03','amount'=>'10000','non_ar'=>true];$service=app(WeeklyPlanning::class);$plan=$service->save($this->maker,'weekly_plan',$this->input(['cutoff'=>'2026-10-31','week_start'=>'2026-11-02','selections'=>[],'expenses'=>[],'receipts'=>[$receipt]]));$baseline=$this->approveWeekly($plan);$line=$baseline->payload['input']['data']['receipts'][0];
        $input=$this->input(['cutoff'=>'2026-10-31','week_start'=>'2026-11-02','selections'=>[],'expenses'=>[],'plan_snapshot_id'=>$baseline->id,'line_key'=>'receipt:'.$line['id'],'transaction_id'=>$refund->id,'amount'=>'10000']);$entry=$service->save($this->maker,'weekly_actual',$input);$this->approveWeekly($entry);
        $actual=app(\App\Services\WorkingCapital\WeeklyActual::class)->read($this->maker,$baseline);$this->assertSame('10000.0000',$actual['known']['other_receipt']);$this->assertSame('0.0000',$actual['known']['ar']);$this->assertNull($actual['variance']['other_receipt']);
        try{$service->save($this->maker,'weekly_actual',array_replace($input,['transaction_id'=>$incoming->id,'request_key'=>(string)Str::uuid()]));$this->fail('Native AR reclassified as non-AR');}catch(\DomainException $e){$this->assertSame('WEEKLY_MANUAL_AR_DUPLICATE',$e->getMessage());}
        try{$service->save($this->maker,'weekly_actual',array_replace($input,['request_key'=>(string)Str::uuid()]));$this->fail('Manual receipt actual cash reused');}catch(\DomainException $e){$this->assertSame('WEEKLY_ACTUAL_ALREADY_ALLOCATED',$e->getMessage());}Http::assertNothingSent();
    }
    public function test_cutoff_http_repeat_is_idempotent_and_exposes_review_case():void
    {
        $d=['accounts'=>[$this->account->id],'cutoff'=>'2026-11-02','week_start'=>'2026-11-09','operation'=>'submit','request_key'=>(string)Str::uuid()];$before=CashWorkflow::where('kind','cutoff_plan')->count();
        $this->actingAs($this->maker)->postJson('/capital/weekly/cutoff',$d)->assertOk();$this->postJson('/capital/weekly/cutoff',$d)->assertOk();$this->assertSame($before+1,CashWorkflow::where('kind','cutoff_plan')->count());
        $w=CashWorkflow::where('kind','cutoff_plan')->where('bank_account_id',$this->account->id)->sole();$this->assertSame('submitted',$w->status);$this->assertSame(2,$w->version);
        $url='/workspace/working-capital?'.http_build_query(['mode'=>'operational','tab'=>'Saldo Cut-off','bank_account_id'=>$this->account->id,'cutoff'=>'2026-11-02','week_start'=>'2026-11-09']);$this->actingAs($this->reviewer)->get($url)->assertOk()->assertSee($w->id)->assertSee('Review SPV');
    }
    public function test_draft_expense_edit_remove_withdraw_and_revision_conflict_preserve_history():void
    {
        $service=app(WeeklyPlanning::class);$first=$service->save($this->maker,'weekly_plan',$this->input());$input=$this->input(['base_id'=>$first->id,'expenses'=>[]]);$next=$service->save($this->maker,'weekly_plan',$input);$this->assertCount(1,$first->fresh()->payload['data']['expenses']);$this->assertSame('0.0000',$service->forecast($this->maker,$next)['expense']);
        try{$service->save($this->maker,'weekly_plan',$this->input(['base_id'=>$first->id]));$this->fail('Old revision overwrote changes');}catch(\DomainException $e){$this->assertSame('CASH_REVISION_STALE',$e->getMessage());}
        $this->actingAs($this->maker)->postJson('/capital/weekly/'.$next->id.'/withdraw',['version'=>1,'comment'=>'Synthetic no longer needed'])->assertOk()->assertJsonPath('status','withdrawn');$this->assertSame('draft',$first->fresh()->status);$this->assertSame([],$service->reserved($this->source->id,'IDR'));
    }
    public function test_completeness_reserve_and_wrong_actor_are_enforced_server_side():void
    {
        $s=app(WeeklyPlanning::class);$w=$s->save($this->maker,'weekly_plan',$this->input(['confirmed'=>false,'minimum_cash'=>null]));
        try{$s->transition($this->maker,$w->id,'submit',1);$this->fail('Incomplete plan submitted');}catch(\DomainException $e){$this->assertSame('WEEKLY_PLAN_COMPLETENESS_CONFIRMATION_REQUIRED',$e->getMessage());}
        $this->actingAs($this->admin)->postJson('/capital/weekly/'.$w->id.'/submit',['version'=>1])->assertForbidden();
        $this->actingAs($this->maker)->postJson('/capital/weekly/'.$w->id.'/approve',['version'=>1])->assertForbidden();$this->assertSame('draft',$w->fresh()->status);
    }
    public function test_approved_export_actual_print_are_scoped_and_never_use_draft_baseline():void
    {
        $service=app(WeeklyPlanning::class);$w=$service->save($this->maker,'weekly_plan',$this->input());$this->actingAs($this->approver)->get('/capital/weekly/snapshots/'.$w->id.'/export')->assertNotFound();$s=$this->approveWeekly($w);
        foreach(['plan','actual','funding'] as $section){$r=$this->actingAs($this->approver)->get('/capital/weekly/snapshots/'.$s->id.'/export?section='.$section);$r->assertOk();$this->assertStringContainsString('approved_revision',$r->streamedContent());}
        $this->get('/capital/weekly/snapshots/'.$s->id.'/export?format=print&section=actual')->assertOk()->assertSee('PARTIAL_OR_NOT_YET_VERIFIED');
        $this->actingAs($this->admin)->get('/capital/weekly/snapshots/'.$s->id.'/export')->assertForbidden();Http::assertNothingSent();
    }
    public function test_company_bank_scale_is_dynamic_missing_is_nullable_and_company_grants_apply():void
    {
        $accounts=[$this->account];$companies=[$this->company->id];
        for($i=1;$i<13;$i++){$company=app(\App\Services\SecurityAdministration::class)->company($this->admin,['company_code'=>'QA_WEEKLY_'.$i.'_'.strtoupper(Str::random(6)),'company_name'=>'Synthetic weekly scale']);app(\App\Services\SecurityAdministration::class)->grantCompany($this->admin,$this->maker->id,$company->id,true,false);$source=$this->source->replicate();$source->company_id=$company->id;$source->company_db='SYNTHETIC_SCALE_'.$company->id;$source->credential_reference='SYNTHETIC_SCALE_'.$company->id;$source->credentials=null;$source->save();$companies[]=$company->id;for($j=0;$j<5;$j++){$bank=$this->account->replicate();$bank->company_id=$company->id;$bank->sap_data_source_id=$source->id;$bank->gl_account='SYNTHETIC_BANK_'.$j;$bank->bank_code='SYNTHETIC_BANK_'.$j;$bank->account_number='QASCALE'.$i.$j;$bank->last_four=substr($bank->account_number,-4);$bank->account_hash=hash_hmac('sha256',$bank->account_number,config('intake.account_hash_key'));$bank->save();$accounts[]=$bank;}}
        $partial=$accounts[1];foreach([$this->reviewer,$this->approver] as $actor)app(\App\Services\SecurityAdministration::class)->grantCompany($this->admin,$actor->id,$partial->company_id,true,$actor->id===$this->approver->id);
        $originalAccount=$this->account;$this->account=$partial;$csv=str_replace(['QA00001234','#Period End: 2026-11-02','#Closing Balance: 900000'],[$partial->account_number,'#Period End: 2026-11-01','#Closing Balance: 1200000'],file_get_contents(base_path('tests/Fixtures/bank-documents/parsing/statement-valid.csv')));$csv=preg_replace('/^2026-11-02,REF02.*\R?/m','',$csv);$this->cashStatement($csv);$this->account=$originalAccount;
        $url='/workspace/working-capital?'.http_build_query(['mode'=>'operational','tab'=>'Saldo Cut-off','company'=>'all','cutoff'=>'2026-11-02','week_start'=>'2026-11-09']);$r=$this->actingAs($this->maker)->get($url);$r->assertOk();$this->assertCount(61,$r->viewData('accounts'));$this->assertCount(13,$r->viewData('companies'));$this->assertSame(1,$r->viewData('totals')['valid']);$this->assertNull($r->viewData('totals')['opening']);$this->assertSame('900000.0000',$r->viewData('totals')['opening_subtotal']);$this->assertSame('PARTIAL',$r->viewData('positions')[$accounts[1]->id]['status']);$this->assertSame('1200000.0000',$r->viewData('positions')[$accounts[1]->id]['candidate']);$this->assertSame('MISSING',$r->viewData('positions')[$accounts[2]->id]['status']);$this->assertGreaterThan(3,$r->viewData('accounts')->pluck('bank_code')->unique()->count());
        $position=app(WeeklyPlanning::class)->balance($this->maker,$this->account->id,'2026-11-03');$this->assertNull($position['balance']);$this->assertNotNull($position['candidate']);
        $this->get($url.'&company=999999')->assertForbidden();$this->get($url.'&company='.$this->company->id.'&bank_account_id='.$accounts[1]->id)->assertNotFound();Http::assertNothingSent();
    }

    public function test_native_ar_ap_actual_document_links_and_outside_week_timing_are_preserved():void
    {
        $csv=str_replace('#Period Start: 2026-11-01','#Period Start: 2026-10-31',file_get_contents(base_path('tests/Fixtures/bank-documents/parsing/statement-valid.csv')));$this->cashStatement($csv);
        $bank=app(\App\Services\Reconciliation\ReconciliationWorkflow::class)->createBank($this->maker,$this->bankInput());$this->approvedCase($bank);$service=app(WeeklyPlanning::class);
        $ar=$this->line;$ar['date']='2026-11-02';$ap=app(WeeklyInvoiceCatalog::class)->page($this->maker,$this->account,'ap',[])['items'][0];$apLine=['module'=>'ap','id'=>$ap['id'],'run_id'=>$ap['run_id'],'amount'=>'300000','date'=>'2026-11-02','probability'=>100,'priority'=>'High'];
        $plan=$service->save($this->maker,'weekly_plan',$this->input(['cutoff'=>'2026-10-31','week_start'=>'2026-11-02','selections'=>[$ar,$apLine],'expenses'=>[]]));$baseline=$this->approveWeekly($plan);
        foreach(['ar'=>['2026-11-01','200000'],'ap'=>['2026-11-02','300000']] as $module=>[$date,$amount]){$tx=collect($this->tx)->first(fn($row)=>$row->transaction_date===$date);$line=collect($baseline->payload['input']['data']['selections'])->firstWhere('module',$module);$entry=$service->save($this->maker,'weekly_actual',$this->input(['cutoff'=>'2026-10-31','week_start'=>'2026-11-02','selections'=>[],'expenses'=>[],'plan_snapshot_id'=>$baseline->id,'transaction_id'=>$tx->id,'line_key'=>$module.'|'.$line['invoice_key'],'amount'=>$amount]));$this->approveWeekly($entry);}
        $actual=app(\App\Services\WorkingCapital\WeeklyActual::class)->read($this->maker,$baseline);$this->assertSame('300000.0000',$actual['known']['ap']);$this->assertSame('0.0000',$actual['known']['ar']);$this->assertCount(1,$actual['timing']);$this->assertSame('200000.0000',$actual['timing'][0]['amount']);$this->assertSame([],$actual['unmatched']);Http::assertNothingSent();
    }

    public function test_funding_revision_supersedes_unspent_leg_without_creating_group_cash():void
    {
        Http::fake(function($r){if(str_ends_with($r->url(),'/Login'))return Http::response(['SessionId'=>'synthetic-contract']);if(str_ends_with($r->url(),'/Logout'))return Http::response('',204);return Http::response(['value'=>$this->bankCoaContract($r)]);});$this->cashCutoff='2026-11-02';$holding=$this->cashPeer();config(['weekly_workspace.holding_company_ids'=>[$holding->company_id]]);$service=app(WeeklyPlanning::class);
        foreach([$this->account,$holding] as $a){$plan=$service->save($this->maker,'weekly_plan',$this->input(['bank_account_id'=>$a->id,'selections'=>[],'expenses'=>[],'minimum_cash'=>'100000']));$this->approveWeekly($plan);}
        $input=$this->input(['selections'=>[],'expenses'=>[],'target_account_id'=>$holding->id,'leg'=>'contribution','mechanism'=>'cash_pooling','amount'=>'100000','date'=>'2026-11-10']);$first=$service->save($this->maker,'holding_leg',$input);$old=$this->approveWeekly($first);$revision=$service->save($this->maker,'holding_leg',array_replace($input,['base_id'=>$first->id,'revision'=>true,'amount'=>'200000','request_key'=>(string)Str::uuid()]));$new=$this->approveWeekly($revision);
        $effective=$service->funding($this->maker,'Testing','IDR','2026-11-09','2026-11-02');$this->assertCount(1,$effective);$this->assertSame($new->id,$effective->sole()->id);$this->assertSame('100000.0000',$old->fresh()->payload['input']['data']['amount']);$source=$service->forecast($this->maker,$service->current($this->account->id,'2026-11-09'));$target=$service->forecast($this->maker,$service->current($holding->id,'2026-11-09'));$this->assertSame('200000.0000',$source['funding_out']);$this->assertSame('200000.0000',$target['funding_in']);
        try{$service->save($this->maker,'holding_leg',array_replace($input,['base_id'=>$first->id,'revision'=>true,'request_key'=>(string)Str::uuid()]));$this->fail('Parallel funding edit replaced revised leg');}catch(\DomainException $e){$this->assertSame('CASH_REVISION_STALE',$e->getMessage());}
    }

    public function test_full_approved_week_with_valid_bank_gl_and_linked_actual_has_final_variance():void
    {
        C::setTestNow('2026-11-08 12:00:00 Asia/Jakarta');$o=$this->apObjects();foreach(['Invoices','PurchaseInvoices'] as $family){$o[$family][0]['DocumentStatus']='bost_Open';$o[$family][0]['PaidToDate']='0';unset($o[$family][0]['UpdateDate']);}$this->sap=$this->snapshot($o,'2026-10-20','2026-11-08');
        foreach([ArAnalysis::class,ApAnalysis::class] as $class){$engine=app($class);$run=$engine->request($this->maker,['sap_snapshot_id'=>$this->sap->id,'cutoff'=>'2026-11-08','currency'=>'IDR','request_key'=>(string)Str::uuid()],false);$engine->execute($run->id);}
        $this->cashStatement(str_replace('#Period End: 2026-11-02','#Period End: 2026-11-08',file_get_contents(base_path('tests/Fixtures/bank-documents/parsing/statement-valid.csv'))));
        $bank=app(\App\Services\Reconciliation\ReconciliationWorkflow::class)->createBank($this->maker,$this->bankInput());$this->approvedCase($bank);$ap=app(WeeklyInvoiceCatalog::class)->page($this->maker,$this->account,'ap',[])['items'][0];$line=['module'=>'ap','id'=>$ap['id'],'run_id'=>$ap['run_id'],'date'=>'2026-11-03','amount'=>'300000','probability'=>100,'priority'=>'Normal'];$service=app(WeeklyPlanning::class);$plan=$service->save($this->maker,'weekly_plan',$this->input(['cutoff'=>'2026-11-01','week_start'=>'2026-11-02','selections'=>[$line],'expenses'=>[]]));$baseline=$this->approveWeekly($plan);
        $tx=collect($this->tx)->first(fn($t)=>$t->transaction_date==='2026-11-02');$selected=$baseline->payload['input']['data']['selections'][0];$actual=$service->save($this->maker,'weekly_actual',$this->input(['cutoff'=>'2026-11-01','week_start'=>'2026-11-02','selections'=>[],'expenses'=>[],'plan_snapshot_id'=>$baseline->id,'transaction_id'=>$tx->id,'line_key'=>'ap|'.$selected['invoice_key'],'amount'=>'300000']));$this->approveWeekly($actual);
        C::setTestNow('2026-11-09 12:00:00 Asia/Jakarta');$result=app(\App\Services\WorkingCapital\WeeklyActual::class)->read($this->maker,$baseline);$this->assertTrue($result['complete']);$this->assertSame('300000.0000',$result['actual']['ap']);$this->assertSame('0.0000',$result['variance']['ap']);$this->assertSame('100.0000',$result['accuracy']['ap']);$this->assertSame('900000.0000',$result['gl_closing']);$this->assertSame(7,$result['covered_days']);$this->assertCount(1,$result['timing']);$this->assertSame(-1,$result['timing'][0]['days']);$this->assertSame('DATE_VARIANCE',$result['timing'][0]['state']);
    }

    public function test_smaller_draft_does_not_release_approved_invoice_commitment_to_another_account():void
    {
        $service=app(WeeklyPlanning::class);$first=$service->save($this->maker,'weekly_plan',$this->input());$this->approveWeekly($first);$service->save($this->maker,'weekly_plan',$this->input(['base_id'=>$first->id,'revision'=>true,'selections'=>[],'expenses'=>[]]));
        $bank=$this->account->replicate();$bank->account_hash=hash('sha256','synthetic-other-account');$bank->gl_account='SYNTHETIC_OTHER_BANK';$bank->save();$line=array_replace($this->line,['amount'=>'180000']);
        try{$service->save($this->maker,'weekly_plan',$this->input(['bank_account_id'=>$bank->id,'selections'=>[$line],'expenses'=>[]]));$this->fail('Smaller unapproved draft released approved commitment');}catch(\DomainException $e){$this->assertSame('CASH_PLAN_CAPACITY_EXCEEDED',$e->getMessage());}
        $reserved=$service->reserved($this->source->id,'IDR');$key='ar|'.$first->payload['data']['selections'][0]['invoice_key'];$this->assertSame('50000.2500',$reserved[$key]);$this->assertSame(0,CashWorkflow::where('bank_account_id',$bank->id)->count());
    }

    public function test_expense_invoice_reference_cannot_be_smuggled_as_non_ap():void
    {
        $input=$this->input();$input['expenses'][0]['ap_reference']='synthetic-ap-reference';$before=CashWorkflow::where('bank_account_id',$this->account->id)->count();$this->actingAs($this->maker)->postJson('/capital/weekly/save/weekly_plan',$input)->assertUnprocessable()->assertJsonValidationErrors('expenses.0.ap_reference');$this->assertSame($before,CashWorkflow::where('bank_account_id',$this->account->id)->count());
    }
    public function test_scope_report_contains_missing_accounts_and_server_side_export_grants():void
    {
        $service=app(WeeklyPlanning::class);$w=$service->save($this->maker,'weekly_plan',$this->input());$this->approveWeekly($w);$bank=$this->account->replicate();$bank->account_hash=hash('sha256','synthetic-missing-report-account');$bank->gl_account='SYNTHETIC_REPORT_GL';$bank->save();$f=['company_ids'=>[$this->company->id],'environment'=>'Testing','currency'=>'IDR','cutoff'=>'2026-11-02','week_start'=>'2026-11-09','section'=>'actual','baseline'=>'latest'];
        $report=app(\App\Services\WorkingCapital\WeeklyScopeReport::class)->rows($this->approver,$f);$this->assertSame(2,$report['accounts']);$this->assertSame(1,$report['approved']);$missing=array_values(array_filter($report['rows'],fn($row)=>$row[7]==='missing_baseline'));$this->assertCount(1,$missing);$this->assertSame('UNKNOWN',$missing[0][10]);$company=array_values(array_filter($report['rows'],fn($row)=>$row[7]==='company_forecast'&&$row[8]==='ending'));$this->assertSame('UNKNOWN',$company[0][10]);
        $url='/capital/weekly/export?'.http_build_query($f);$response=$this->actingAs($this->approver)->get($url);$response->assertOk()->assertHeader('Cache-Control','no-store, private');$this->assertStringContainsString('missing_baseline',$response->streamedContent());$this->actingAs($this->admin)->get($url)->assertForbidden();Http::assertNothingSent();
    }

    public function test_native_approved_reserve_flows_to_existing_ringkasan_without_changing_bank_balance():void
    {
        $service=app(WeeklyPlanning::class);$w=$service->save($this->maker,'weekly_plan',$this->input());$snapshot=$this->approveWeekly($w);$r=app(\App\Services\WorkingCapital\CashConsolidation::class)->read($this->maker,['environment'=>'Testing','currency'=>'IDR','cutoff'=>'2026-11-02']);$row=collect($r['details'])->firstWhere('account_id',$this->account->id);$this->assertSame('900000.0000',$row['balance']);$this->assertSame('10000.0000',$row['reserve']);$this->assertSame('890000.0000',$row['free_cash']);$this->assertSame('0.0000',$row['planned_ap']);$this->assertSame($snapshot->id,$row['budget_snapshot_id']);Http::assertNothingSent();
    }
    public function test_new_weekly_endpoints_keep_global_source_revision_environment_and_read_only_session_guards():void
    {
        $ctx=app(\App\Services\GlobalSourceContext::class)->select($this->maker,'sap:'.$this->source->id,$this->company->id);$this->actingAs($this->maker)->withSession([\App\Services\GlobalSourceContext::KEY=>$ctx]);$i=$this->input();$before=CashWorkflow::where('bank_account_id',$this->account->id)->count();$this->postJson('/capital/weekly/save/weekly_plan',$i)->assertStatus(409);$this->postJson('/capital/weekly/save/weekly_plan',$i+['_source_revision'=>$ctx['revision'],'environment'=>'Production'])->assertStatus(409);$this->assertSame($before,CashWorkflow::where('bank_account_id',$this->account->id)->count());$this->postJson('/capital/weekly/save/weekly_plan',$i+['_source_revision'=>$ctx['revision']])->assertOk()->assertJsonPath('status','draft');
        $url='/workspace/working-capital?'.http_build_query(['mode'=>'operational','tab'=>'Budget Mingguan','cutoff'=>'2026-11-02','week_start'=>'2026-11-09']);$this->get($url)->assertOk()->assertSessionHas(\App\Services\GlobalSourceContext::KEY,$ctx);Http::assertNothingSent();
    }

    public function test_rejection_comment_is_authenticated_visible_to_maker_and_html_escaped():void
    {
        $service=app(WeeklyPlanning::class);$w=$service->save($this->maker,'weekly_plan',$this->input());$service->transition($this->maker,$w->id,'submit',1);$service->transition($this->reviewer,$w->id,'return',2,'Periksa tanggal <script>alert(1)</script>');$url='/workspace/working-capital?'.http_build_query(['mode'=>'operational','tab'=>'Budget Mingguan','bank_account_id'=>$this->account->id,'cutoff'=>'2026-11-02','week_start'=>'2026-11-09','case_id'=>$w->id]);$this->actingAs($this->maker)->get($url)->assertOk()->assertSee('changes_requested')->assertSee('Periksa tanggal &lt;script&gt;alert(1)&lt;/script&gt;',false)->assertDontSee('<script>alert(1)</script>',false);$this->assertSame('changes_requested',$w->fresh()->status);
    }

    public function test_native_funding_actual_uses_paired_transfer_and_opposite_cash_legs_without_double_allocation():void
    {
        Http::fake(function($r){if(str_ends_with($r->url(),'/Login'))return Http::response(['SessionId'=>'synthetic-contract']);if(str_ends_with($r->url(),'/Logout'))return Http::response('',204);return Http::response(['value'=>$this->bankCoaContract($r)]);});$this->cashCutoff='2026-11-02';$holding=$this->cashPeer();config(['weekly_workspace.holding_company_ids'=>[$holding->company_id]]);$service=app(WeeklyPlanning::class);$plans=[];
        foreach([$this->account,$holding] as $a){$w=$service->save($this->maker,'weekly_plan',$this->input(['bank_account_id'=>$a->id,'selections'=>[],'expenses'=>[]]));$plans[$a->id]=$this->approveWeekly($w);}
        $leg=$service->save($this->maker,'holding_leg',$this->input(['selections'=>[],'expenses'=>[],'target_account_id'=>$holding->id,'leg'=>'contribution','mechanism'=>'cash_pooling','amount'=>'300000','date'=>'2026-11-10']));$funding=$this->approveWeekly($leg);
        C::setTestNow('2026-11-11 12:00:00 Asia/Jakarta');$this->cashTransfer($holding);$allocations=DB::table('bank_allocations')->count();Http::swap(new \Illuminate\Http\Client\Factory);Http::preventStrayRequests();
        foreach([$this->account,$holding] as $a){$tx=\App\Models\BankTransaction::where('bank_account_id',$a->id)->where('transaction_date','2026-11-10')->sole();$input=$this->input(['bank_account_id'=>$a->id,'selections'=>[],'expenses'=>[],'plan_snapshot_id'=>$plans[$a->id]->id,'transaction_id'=>$tx->id,'line_key'=>'funding:'.$funding->id,'amount'=>'300000']);$entry=$service->save($this->maker,'weekly_actual',$input);$this->approveWeekly($entry);}
        $source=app(\App\Services\WorkingCapital\WeeklyActual::class)->read($this->maker,$plans[$this->account->id]);$target=app(\App\Services\WorkingCapital\WeeklyActual::class)->read($this->maker,$plans[$holding->id]);$this->assertSame('-300000.0000',$source['known']['funding']);$this->assertSame('300000.0000',$target['known']['funding']);$this->assertSame('0.0000',\App\Support\Decimal::add($source['known']['funding'],$target['known']['funding']));$this->assertSame($allocations,DB::table('bank_allocations')->count());
        try{$service->save($this->maker,'weekly_actual',array_replace($input,['request_key'=>(string)Str::uuid()]));$this->fail('Paired transfer cash allocated twice');}catch(\DomainException $e){$this->assertSame('WEEKLY_ACTUAL_ALREADY_ALLOCATED',$e->getMessage());}Http::assertNothingSent();
    }

}
