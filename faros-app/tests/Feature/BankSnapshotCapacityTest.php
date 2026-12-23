<?php

namespace Tests\Feature;

use App\Models\SapSnapshotRow;
use App\Services\Reconciliation\{BankAllocationDocuments, BankBusinessPartnerEvidence, BankCandidateGraph, BankReconciliation, SnapshotEvidence};
use DomainException;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\{Http, Queue};
use App\Services\{SecurityCatalog, SecurityAdministration};
use App\Services\Sap\SapRegistry;
use App\Services\Intake\StatementIntake;
use Tests\Support\ReconciliationFixture;
use Tests\TestCase;

class BankSnapshotCapacityTest extends TestCase
{
    use DatabaseTransactions, ReconciliationFixture;

    protected function setUp(): void
    {
        parent::setUp();
        config(['sap.shared_document_versions' => false]);
        // This reader contract needs a signed SAP publication and registered GL,
        // not an unrelated statement's entire submit/review/approve lifecycle.
        Queue::fake();Http::preventStrayRequests();app(SecurityCatalog::class)->install();
        config(['sap.endpoints'=>['erp.example.invalid:50000'=>['192.0.2.10']]]);
        $this->admin=$this->actor('system_admin');$this->reviewer=$this->actor('accounting_supervisor');$this->give($this->reviewer,'finance_supervisor');
        $code='CAPACITY_'.strtoupper(bin2hex(random_bytes(4)));
        $this->company=app(SecurityAdministration::class)->company($this->admin,['company_code'=>$code,'company_name'=>'Synthetic bank capacity']);
        app(SecurityAdministration::class)->grantCompany($this->admin,$this->reviewer->id,$this->company->id,true,false);
        $this->source=app(SapRegistry::class)->create($this->admin,['company_id'=>$this->company->id,'environment'=>'Testing','company_db'=>'SYNTHETIC_'.$code,'base_url'=>'https://erp.example.invalid:50000/b1s/v2','credential_reference'=>$code]);
        app(SapRegistry::class)->credentials($this->admin,$this->source->id,'synthetic-reader','synthetic-contract-only');$this->source->refresh();
        config(['sap.local_currencies.'.$this->source->id=>'IDR']);
        Http::fake(fn($request)=>str_ends_with($request->url(),'/Login')?Http::response(['SessionId'=>'synthetic-local-contract-session']):(str_ends_with($request->url(),'/Logout')?Http::response('',204):Http::response(['value'=>$this->bankCoaContract($request)])));
        $this->account=app(StatementIntake::class)->account($this->admin,['company_id'=>$this->company->id,'sap_data_source_id'=>$this->source->id,'environment'=>'Testing','bank_code'=>'QA_BANK','account_number'=>'QACAPACITY1234','currency_code'=>'IDR','gl_account'=>'BANK_GL']);
        $this->objects=['ChartOfAccounts'=>[['Code'=>'BANK_GL','Currency'=>'IDR']], 'JournalEntries'=>[
            ['JdtNum'=>1,'ReferenceDate'=>'2026-10-31','JournalEntryLines'=>[['Line_ID'=>0,'AccountCode'=>'BANK_GL','Debit'=>'10','Credit'=>'0'],['Line_ID'=>1,'AccountCode'=>'EQUITY','Debit'=>'0','Credit'=>'10']]],
            ['JdtNum'=>2,'ReferenceDate'=>'2026-11-01','UseAutoStorno'=>'tNO','StornoDate'=>null,'JournalEntryLines'=>[['Line_ID'=>0,'AccountCode'=>'BANK_GL','Debit'=>'200000','Credit'=>'0'],['Line_ID'=>1,'AccountCode'=>'AR_GL','Debit'=>'0','Credit'=>'200000','ShortName'=>'TEST_CUSTOMER']]],
        ],'IncomingPayments'=>[['DocEntry'=>20,'DocDate'=>'2026-11-01','DocCurrency'=>'IDR','CardCode'=>'TEST_CUSTOMER','Cancelled'=>'tNO','DocType'=>'rCustomer','TransferAccount'=>'BANK_GL','TransferSum'=>'200000','PaymentInvoices'=>[['DocEntry'=>10,'InvoiceType'=>'it_Invoice','SumApplied'=>'200000']]]]];
        $this->objects['JournalEntries'][1] += ['OriginalJournal'=>'ttReceipt', 'Original'=>20];
        $this->objects['IncomingPayments'][0] += ['CardName'=>'Synthetic Customer', 'DocNum'=>1200];
        foreach ([10, 11, 12] as $entry) {
            $this->objects['Invoices'][] = ['DocEntry'=>$entry, 'DocNum'=>12000+$entry, 'DocDate'=>'2026-10-31', 'DocCurrency'=>'IDR',
                'CardCode'=>'TEST_CUSTOMER', 'CardName'=>$entry===12?'Conflicting Synthetic Name':'Synthetic Customer', 'Cancelled'=>'tNO', 'DocTotal'=>'200000',
                'DocumentLines'=>array_fill(0, 1500, ['BaseType'=>17,'BaseEntry'=>90]),
                'DocumentInstallments'=>[['InstallmentId'=>1,'DueDate'=>'2026-11-10','Total'=>'200000','PaidToDate'=>'0']],
                'DownPaymentsToDraw'=>[['DocEntry'=>2,'AmountToDraw'=>'10000']]];
        }
        $this->sap=$this->snapshot($this->objects);
    }

    public function test_bank_omits_unused_settlement_detail_with_exact_candidate_catalog_and_partner_parity(): void
    {
        $reader=app(SnapshotEvidence::class);$engine=app(BankReconciliation::class);
        $full=$reader->readFinancial($this->sap->id,['JournalEntries','ChartOfAccounts'],'2026-11-02');
        $bank=$reader->readBank($this->sap->id,$this->account->id,'2026-11-02');
        $this->assertCount(1500,$full['objects']['Invoices'][0]['DocumentLines']);
        $this->assertArrayHasKey('DocumentInstallments',$full['objects']['Invoices'][0]);
        $this->assertArrayHasKey('DownPaymentsToDraw',$full['objects']['Invoices'][0]);
        foreach(['DocumentLines','DocumentInstallments'] as $unused)$this->assertArrayNotHasKey($unused,$bank['objects']['Invoices'][0]);
        $this->assertSame(array_column($full['objects']['Invoices'][0]['DownPaymentsToDraw'], 'DocEntry'), array_column($bank['objects']['Invoices'][0]['DownPaymentsToDraw'], 'DocEntry'));
        $this->assertArrayNotHasKey('AmountToDraw', $bank['objects']['Invoices'][0]['DownPaymentsToDraw'][0]);
        $this->assertSame($full['objects']['IncomingPayments'],$bank['objects']['IncomingPayments']);
        $this->assertSame($full['objects']['JournalEntries'],$bank['objects']['JournalEntries']);
        $lines=$engine->lines($full,$this->account,'2026-11-02');
        $this->assertSame(app(BankCandidateGraph::class)->index($full,$this->account,'2026-11-02'),app(BankCandidateGraph::class)->index($bank,$this->account,'2026-11-02'));
        $this->assertSame(app(BankAllocationDocuments::class)->index($full,$this->account,$lines,'2026-11-02'),app(BankAllocationDocuments::class)->index($bank,$this->account,$lines,'2026-11-02'));
        $partners=app(BankBusinessPartnerEvidence::class)->index($bank,'2026-11-02');
        $this->assertCount(2,$partners['TEST_CUSTOMER']['names']);
        $this->assertLessThan(32000,$bank['bank_projection']['retained_bytes']);
        config(['sap.snapshot_financial_max_bytes'=>32000]);
        $this->assertSame($bank['objects'],$reader->readBank($this->sap->id,$this->account->id,'2026-11-02')['objects']);
        try{$reader->readFinancial($this->sap->id,['JournalEntries','ChartOfAccounts'],'2026-11-02');$this->fail('AR/AP/general retention budget must remain enforced.');}
        catch(DomainException $e){$this->assertSame('RECON_SNAPSHOT_MEMORY_BUDGET',$e->getMessage());}
    }

    public function test_omitted_invoice_detail_is_still_authenticated_and_extra_valid_rows_break_canonical_hash(): void
    {
        $row=SapSnapshotRow::where('sap_snapshot_id',$this->sap->id)->where('object_type','Invoices')->firstOrFail()->replicate();
        $p=$row->payload;$p['DocumentLines'][0]['BaseEntry']=999;$row->source_key='EXTRA_INVOICE_DETAIL';
        // Valid per-row hash cannot replace the original publication digest.
        $row->version_hash=app(SnapshotEvidence::class)->hash($p);$row->payload=$p;$row->save();
        $this->expectExceptionMessage('RECON_SNAPSHOT_INTEGRITY');
        app(SnapshotEvidence::class)->readBank($this->sap->id,$this->account->id,'2026-11-02');
    }

    public function test_bank_retention_guard_remains_finite_and_tampered_discarded_detail_fails(): void
    {
        config(['sap.snapshot_financial_max_bytes'=>1]);
        try{app(SnapshotEvidence::class)->readBank($this->sap->id,$this->account->id,'2026-11-02');$this->fail('Bank retention still needs a finite budget.');}
        catch(DomainException $e){$this->assertSame('RECON_SNAPSHOT_MEMORY_BUDGET',$e->getMessage());}
        config(['sap.snapshot_financial_max_bytes'=>16*1024*1024]);
        $row=SapSnapshotRow::where('sap_snapshot_id',$this->sap->id)->where('object_type','Invoices')->firstOrFail()->replicate();
        $p=$row->payload;$p['DocumentLines'][0]['BaseEntry']=999;$row->source_key='BAD_INVOICE_DETAIL';$row->payload=$p;$row->save();
        $this->expectExceptionMessage('RECON_SNAPSHOT_INTEGRITY');
        app(SnapshotEvidence::class)->readBank($this->sap->id,$this->account->id,'2026-11-02');
    }

    public function test_source_cutoff_and_unconfirmed_local_currency_guards_remain_enforced(): void
    {
        $reader=app(SnapshotEvidence::class);
        try{$reader->readBank($this->sap->id,$this->account->id,'2026-11-03');$this->fail('Outside snapshot cutoff must fail.');}
        catch(DomainException $e){$this->assertSame('RECON_SOURCE_OR_CUTOFF',$e->getMessage());}
        $other=$this->account->replicate();$other->sap_data_source_id=null;$other->account_hash=hash('sha256','synthetic-unmapped-bank');$other->save();
        try{$reader->readBank($this->sap->id,$other->id,'2026-11-02');$this->fail('Unmapped bank must fail.');}
        catch(DomainException $e){$this->assertSame('BANK_ACCOUNT_MAPPING_REQUIRED',$e->getMessage());}
        config(['sap.local_currencies.'.$this->source->id=>null]);
        $bank=$reader->readBank($this->sap->id,$this->account->id,'2026-11-02');
        $this->assertNotEmpty(app(BankReconciliation::class)->lines($bank,$this->account,'2026-11-02'));
        $this->assertNull(config('sap.local_currencies.'.$this->source->id));
        $bank['objects']['ChartOfAccounts'][0]['Currency']='##';
        $this->expectExceptionMessage('BANK_GL_CURRENCY_UNPROVEN');
        app(BankReconciliation::class)->lines($bank,$this->account,'2026-11-02');
    }

    public function test_display_job_carries_requested_projection_and_legacy_jobs_reuse_document_companion(): void
    {
        config(['queue.default'=>'database']);
        try{app(\App\Services\Reconciliation\BankWorkspaceProjection::class)->read($this->reviewer,$this->account->id,$this->sap->id,'2026-11-02',deferBuild:true,linesOnly:true);$this->fail('Cold read must defer.');}
        catch(DomainException $e){$this->assertSame('BANK_PROJECTION_PENDING',$e->getMessage());}
        Queue::assertPushed(\App\Jobs\WarmBankWorkspaceProjection::class,fn($job)=>$job->projectionKind==='lines');
        $legacy=new \App\Jobs\WarmBankWorkspaceProjection($this->reviewer->id,$this->account->id,$this->sap->id,'2026-11-02');
        $this->assertSame('documents',$legacy->projectionKind);
        $called=[];
        $this->mock(\App\Services\Reconciliation\BankWorkspaceProjection::class)->shouldReceive('read')->once()
            ->andReturnUsing(function(...$arguments)use(&$called){$called=$arguments;return ['lines'=>[],'evidence'=>['snapshot'=>(object)['company_id'=>$this->company->id,'sap_data_source_id'=>$this->source->id]]];});
        $legacy->handle();
        $this->assertSame($this->reviewer->id,$called[0]->id);
        $this->assertTrue($called['documentsOnly']??$called[7]??false);
        $this->assertFalse($called['linesOnly']??$called[8]??false);
    }
}
