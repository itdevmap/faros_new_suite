<?php
namespace Tests\Feature;

use App\Models\{BankMatchCurrent,BankAllocation};
use App\Services\Reconciliation\{DashboardBankProgress,SmartBankMatching,BankCommandCenter};
use App\Services\Reporting\ManagementReports;
use App\Support\OperationalDashboard;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\{DB,Http,Cache};
use Illuminate\Support\Str;
use Tests\Support\ReconciliationFixture;
use Tests\TestCase;

class DashboardBankProgressTest extends TestCase
{
    use DatabaseTransactions,ReconciliationFixture;
    protected function setUp():void
    {
        parent::setUp();$this->financeFixture();$this->give($this->maker,'finance_accounting_manager');config(['v2.matching'=>true,'v2.automatic_approval'=>false]);
        $this->objects['JournalEntries'][1] += ['OriginalJournal'=>'ttReceipt','Original'=>20,'UseAutoStorno'=>'tNO','StornoDate'=>null];
        $this->objects['JournalEntries'][2] += ['OriginalJournal'=>'ttVendorPayment','Original'=>30,'UseAutoStorno'=>'tNO','StornoDate'=>null];
        $this->objects['IncomingPayments'][0] += ['DocType'=>'rCustomer','CardName'=>'Test Receipt, PT.','TransferAccount'=>'BANK_GL','TransferSum'=>'200000'];
        $this->objects['VendorPayments']=[['DocEntry'=>30,'DocDate'=>'2026-11-02','DocCurrency'=>'IDR','DocType'=>'rSupplier','CardCode'=>'QA_VENDOR','CardName'=>'PT. Test Payment','Cancelled'=>'tNO','TransferAccount'=>'BANK_GL','TransferSum'=>'300000','PaymentInvoices'=>[]]];
        $this->sap=$this->snapshot($this->objects,'2026-10-20','2026-11-03');
    }
    private function input(array $extra=[]):array { return array_replace(['company_ids'=>[$this->company->id],'source_id'=>$this->source->id,'environment'=>'Testing','currency'=>'IDR','period_start'=>'2026-11-01','cutoff'=>'2026-11-02','sla_hours'=>48],$extra); }
    private function matchBank():void { $s=app(SmartBankMatching::class);$r=$s->request($this->maker,['bank_account_id'=>$this->account->id,'sap_snapshot_id'=>$this->sap->id,'cutoff'=>'2026-11-02','request_key'=>(string)Str::uuid()],false);$s->execute($r->id);$this->assertSame('completed',$r->fresh()->status); }
    public function test_dashboard_counts_provisional_matching_like_bank_monitoring_without_final_allocation():void
    {
        Http::swap(new \Illuminate\Http\Client\Factory);Http::preventStrayRequests();$alloc=BankAllocation::count();$this->matchBank();$p=app(DashboardBankProgress::class)->read($this->maker,$this->input());
        $m=app(BankCommandCenter::class)->data($this->maker,['source_id'=>$this->source->id,'period_start'=>'2026-11-01','period_end'=>'2026-11-02'])['metrics'];
        $this->assertSame($m['auto_matched']+$m['manual_matched'],$p['done']);$this->assertGreaterThan(0,$p['done']);$this->assertSame(2,$p['total']);$this->assertSame(0,$p['finalized']);$this->assertSame($alloc,BankAllocation::count());
        $a=app(ManagementReports::class)->calculate($this->maker,$this->input());$d=app(OperationalDashboard::class)->build($this->maker,$a,$this->input());$this->assertSame($p,$d['progress'][0]);Http::assertNothingSent();
    }
    public function test_environment_source_currency_period_and_revoked_members_do_not_leak_counts():void
    {
        $this->matchBank();foreach([['environment'=>'Production'],['source_id'=>99999999],['currency'=>'USD'],['period_start'=>'2026-10-01','cutoff'=>'2026-10-02']] as $e){$p=app(DashboardBankProgress::class)->read($this->maker,$this->input($e));$this->assertNull($p['done']);$this->assertNull($p['total']);}
        $p=app(DashboardBankProgress::class)->read($this->maker,$this->input(['company_ids'=>[$this->company->id,99999999]]));$this->assertNull($p['total']);
        DB::table('user_company_access')->where('user_id',$this->maker->id)->update(['can_view'=>false]);$this->assertNull(app(DashboardBankProgress::class)->read($this->maker,$this->input())['total']);
    }
    public function test_tampered_current_state_is_rejected_and_not_displayed_as_progress():void
    {
        $this->matchBank();$s=BankMatchCurrent::where('bank_transaction_id',$this->tx[0]->id)->firstOrFail();DB::table('bank_match_current')->where('bank_transaction_id',$s->bank_transaction_id)->update(['content_hash'=>str_repeat('0',64)]);
        $this->expectExceptionMessage('BANK_MATCH_STATE_INTEGRITY');app(DashboardBankProgress::class)->read($this->maker,$this->input());
    }
}
