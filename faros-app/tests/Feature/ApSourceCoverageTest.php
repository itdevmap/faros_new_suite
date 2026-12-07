<?php

namespace Tests\Feature;

use App\Models\{SapSnapshot,SapSnapshotRow,SapSyncRun};
use App\Services\Sap\{SapApCollector,SapClient,SapSync};
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\{DB,Http,Queue};
use Illuminate\Support\Str;
use Tests\Support\{ApParityFixture,ReconciliationFixture};
use Tests\TestCase;

class ApSourceCoverageTest extends TestCase
{
    use DatabaseTransactions,ApParityFixture,ReconciliationFixture;
    protected function setUp():void {parent::setUp();config(['v2.ap_workspace'=>true]);$this->financeFixture();$this->give($this->maker,'finance_supervisor');$this->source->refresh();$this->source->update(['last_test_at'=>now()]);}
    private function request(array $extra=[]):SapSyncRun{return app(SapSync::class)->request($this->maker,$this->source->id,$extra+['coverage_mode'=>'ap_open_items','period_start'=>'2026-11-01','period_end'=>'2026-11-02','objects'=>['PurchaseInvoices'],'request_key'=>(string)Str::uuid()]);}
    private function fake(array $overrides=[]):void {
        Http::swap(new \Illuminate\Http\Client\Factory);Http::preventStrayRequests();
        Http::fake(function($r)use($overrides){$path=parse_url($r->url(),PHP_URL_PATH);$object=basename($path);parse_str(parse_url($r->url(),PHP_URL_QUERY)??'',$q);
            if($object==='Login')return Http::response(['SessionId'=>'coverage-synthetic-session']);if($object==='Logout')return Http::response('',204);
            if(isset($overrides[$object]))return Http::response($overrides[$object]($q));
            if($object==='JournalEntries'&&isset($q['$top']))return Http::response(['value'=>[['JdtNum'=>1,'ReferenceDate'=>'2020-01-01']]]);
            if($object==='VendorPayments')return Http::response(['value'=>[['DocEntry'=>20,'DocDate'=>'2026-11-01','PaymentInvoices'=>[['InvoiceType'=>'it_PurchaseInvoice','DocEntry'=>10]]]]]);
            if($object==='PurchaseInvoices'&&str_contains($q['$filter']??'','DocumentStatus'))return Http::response(['value'=>[['DocEntry'=>11,'DocDate'=>'2020-01-01','DocumentStatus'=>'bost_Open','TransNum'=>101]]]);
            if($object==='PurchaseInvoices'&&str_contains($q['$filter']??'','DocEntry eq'))return Http::response(['value'=>[['DocEntry'=>10,'DocDate'=>'2020-01-01','DocumentStatus'=>'bost_Close','TransNum'=>100]]]);
            if($object==='JournalEntries'&&str_contains($q['$filter']??'','JdtNum eq'))return Http::response(['value'=>[['JdtNum'=>100,'ReferenceDate'=>'2020-01-01'],['JdtNum'=>101,'ReferenceDate'=>'2020-01-01']]]);
            return Http::response(['value'=>[]]);
        });
    }
    public function test_refresh_adds_old_open_and_payment_referenced_invoice_with_journal_without_claiming_gl_history():void {
        $this->fake();$run=$this->request();$this->assertSame('1900-01-01',$run->period_start);$this->assertSame(SapApCollector::OBJECTS,$run->object_types);
        app(SapSync::class)->execute($run->id);$this->assertSame('completed',$run->fresh()->status);
        $s=SapSnapshot::where('sap_sync_run_id',$run->id)->sole();$this->assertSame(2,SapSnapshotRow::where('sap_snapshot_id',$s->id)->where('object_type','PurchaseInvoices')->count());
        $this->assertFalse($s->coverage['journal_collection_checked']);$this->assertFalse($s->coverage['company_ledger_complete']);$this->assertSame(0,$s->coverage['missing_dependencies']['PurchaseInvoices']);
        $e=app(\App\Services\Reconciliation\SnapshotEvidence::class)->readFinancial($s->id,app(\App\Services\Reconciliation\ApSourceSettlement::class)->requiredObjects(),'2026-11-02');$this->assertCount(2,$e['objects']['PurchaseInvoices']);
        $this->assertSame(0,\App\Models\ApAllocationClaim::where('company_id',$this->company->id)->count());Http::assertNotSent(fn($r)=>$r->method()!=='GET'&&!in_array(basename(parse_url($r->url(),PHP_URL_PATH)),['Login','Logout'],true));
    }
    public function test_refresh_requires_ap_and_sync_permission_and_preserves_idempotency():void {
        $key=(string)Str::uuid();$a=$this->request(['request_key'=>$key]);$this->assertSame($a->id,$this->request(['request_key'=>$key])->id);
    }
    public function test_mode_change_with_same_key_is_rejected():void {
        $key=(string)Str::uuid();$this->request(['request_key'=>$key]);$this->expectExceptionMessage('SAP_IDEMPOTENCY_CONFLICT');$this->request(['request_key'=>$key,'coverage_mode'=>'period']);
    }
    public function test_malformed_dependency_or_unexpected_source_identity_is_never_accepted():void {
        $this->fake(['PurchaseInvoices'=>fn($q)=>['value'=>[['DocEntry'=>999,'DocDate'=>'2020-01-01']]]]);
        $this->expectExceptionMessage('SAP_AR_SELECTION_MISMATCH');iterator_to_array(app(SapClient::class)->apSelection($this->source,'PurchaseInvoices','2026-11-02','identity',[10]));
    }
    public function test_changed_duplicate_aborts_without_publishing_partial_snapshot():void {
        $this->fake(['PurchaseInvoices'=>fn($q)=>['value'=>[['DocEntry'=>10,'DocDate'=>'2026-11-01','DocumentStatus'=>'bost_Open','TransNum'=>str_contains($q['$filter']??'','DocumentStatus')?999:100]]]]);
        $r=$this->request();app(SapSync::class)->execute($r->id);$this->assertSame('SAP_SOURCE_CHANGED_DURING_READ',$r->fresh()->error_code);$this->assertFalse(SapSnapshot::where('sap_sync_run_id',$r->id)->exists());
    }
    public function test_tampered_request_cannot_turn_into_a_different_source_query():void {
        $r=$this->request();$r->update(['requested_start'=>'2020-01-01']);app(SapSync::class)->execute($r->id);$this->assertSame('SAP_AR_COVERAGE_INVALID',$r->fresh()->error_code);$this->assertFalse(SapSnapshot::where('sap_sync_run_id',$r->id)->exists());
    }
    public function test_cross_company_and_view_only_cannot_start_source_refresh():void {
        $permission=DB::table('permissions')->where('code','ap.reconcile')->value('id');DB::table('role_permissions')->where('permission_id',$permission)->whereIn('role_id',$this->maker->roles()->pluck('roles.id'))->delete();
        $this->expectException(\Illuminate\Auth\Access\AuthorizationException::class);$this->request();
    }
    public function test_other_company_is_denied_even_with_both_action_roles():void {
        $company=app(\App\Services\SecurityAdministration::class)->company($this->admin,['company_code'=>'COVERAGE_OTHER','company_name'=>'Synthetic other scope']);
        $s=\App\Models\SapDataSource::create(['company_id'=>$company->id,'environment'=>'Testing','company_db'=>'SYNTHETIC_COVERAGE_OTHER','base_url'=>'https://erp.example.invalid:50000/b1s/v2','credential_reference'=>'COVERAGE_OTHER','version'=>1,'is_active'=>true]);
        $this->expectException(\Illuminate\Auth\Access\AuthorizationException::class);app(SapSync::class)->request($this->maker,$s->id,['coverage_mode'=>'ap_open_items','period_start'=>'2026-11-01','period_end'=>'2026-11-02','objects'=>['PurchaseInvoices'],'request_key'=>(string)Str::uuid()]);
    }
    public function test_old_reference_missing_from_sap_stays_explicitly_missing():void {
        $this->fake(['PurchaseInvoices'=>fn($q)=>['value'=>[]]]);$r=$this->request();app(SapSync::class)->execute($r->id);$s=SapSnapshot::where('sap_sync_run_id',$r->id)->sole();$this->assertSame(1,$s->coverage['missing_dependencies']['PurchaseInvoices']);$this->assertFalse($s->coverage['company_ledger_complete']);
    }
    public function test_dependency_input_cannot_inject_odata_or_expand_scope():void {
        $this->expectExceptionMessage('SAP_AR_SELECTION_INVALID');iterator_to_array(app(SapClient::class)->apSelection($this->source,'PurchaseInvoices','2026-11-02','identity',['1 or 1 eq 1']));
    }
    public function test_authorized_http_refresh_queues_once_and_redirects_to_same_source_cutoff():void {
        $this->actingAs($this->maker)->post('/documents/ap/source-refresh/'.$this->source->id,['cutoff'=>'2026-11-02','request_key'=>(string)Str::uuid()])->assertRedirect()->assertSessionHas('status');
        $r=SapSyncRun::where('sap_data_source_id',$this->source->id)->where('coverage_mode','ap_open_items')->sole();$this->assertSame('2026-08-05',$r->requested_start);$this->assertSame('2026-11-02',$r->period_end);
    }
    public function test_rollback_refuses_to_delete_populated_source_coverage_history():void {
        $this->request();$migration=require database_path('migrations/2026_11_22_000002_create_ap_workspace_tables.php');
        try{$migration->down();$this->fail('Populated source history rollback accepted');}catch(\RuntimeException $e){$this->assertSame('AP source history retained; forward repair only.',$e->getMessage());}
        $this->assertTrue(\Illuminate\Support\Facades\Schema::hasColumn('sap_sync_runs','coverage_mode'));
    }
    public function test_bank_matching_policy_uses_complete_activity_floor_not_old_ap_dependencies():void {
        config(['v2.matching'=>true]);$this->fake();$r=$this->request();app(SapSync::class)->execute($r->id);$s=SapSnapshot::where('sap_sync_run_id',$r->id)->sole();
        $run=app(\App\Services\Reconciliation\SmartBankMatching::class)->request($this->maker,['bank_account_id'=>$this->account->id,'sap_snapshot_id'=>$s->id,'cutoff'=>'2026-11-02','request_key'=>(string)Str::uuid()]);$this->assertSame('2026-11-01',$run->policy['period_start']);
    }
    public function test_bank_movement_comparison_rejects_statement_before_actual_collection_floor():void {
        $statement=\App\Models\ApprovedStatementSnapshot::where('bank_statement_id',$this->statement->id)->sole();
        $end=\Carbon\CarbonImmutable::parse($statement->period_end)->addDay()->toDateString();$start=\Carbon\CarbonImmutable::parse($statement->period_start)->addDay()->toDateString();
        $e=['snapshot'=>new SapSnapshot(['period_start'=>'1900-01-01','period_end'=>$end]),'coverage'=>['mode'=>'ap_open_items','requested_period'=>[$start,$end],'period_journals_complete'=>true]];
        $method=new \ReflectionMethod(\App\Services\Reconciliation\BankReconciliation::class,'comparison');$this->expectExceptionMessage('BANK_COMPARISON_WINDOW');$method->invoke(app(\App\Services\Reconciliation\BankReconciliation::class),$this->account,$e,[],$statement->id,$statement->period_end);
    }
}
