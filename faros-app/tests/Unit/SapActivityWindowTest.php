<?php
namespace Tests\Unit;
use App\Models\{BankAccount,SapDataSource,SapSnapshot};
use App\Services\Reconciliation\{BankReconciliation,SapActivityWindow};
use Tests\TestCase;

class SapActivityWindowTest extends TestCase
{
    private function context():array{return ['snapshot'=>new SapSnapshot(['period_start'=>'1900-01-01','period_end'=>'2026-11-18']),'coverage'=>['mode'=>'ar_open_items','requested_period'=>['2026-09-01','2026-11-18'],'period_journals_complete'=>true]];}
    public function test_dependency_header_is_not_complete_journal_history():void {$this->assertSame('2026-09-01',app(SapActivityWindow::class)->start($this->context()));}
    public function test_standard_period_snapshot_keeps_its_existing_window():void {$e=$this->context();$e['coverage']=[];$this->assertSame('1900-01-01',app(SapActivityWindow::class)->start($e));}
    public function test_incomplete_changed_or_invalid_activity_window_is_rejected():void {
        foreach([['requested_period'=>['2026-02-30','2026-11-18']],['requested_period'=>['2026-09-01','2026-11-17']],['period_journals_complete'=>false],['requested_period'=>null]] as $change){$e=$this->context();$e['coverage']=array_replace($e['coverage'],$change);try{app(SapActivityWindow::class)->start($e);$this->fail();}catch(\DomainException $x){$this->assertSame('RECON_ACTIVITY_COVERAGE',$x->getMessage());}}
    }
    public function test_old_dependency_bank_lines_do_not_enter_candidate_capacity_or_movement():void {
        $e=$this->context();$e['source']=(object)['id'=>987654];config(['sap.local_currencies.987654'=>'IDR']);$e['objects']=['ChartOfAccounts'=>[['Code'=>'SYNTHETIC_BANK','Currency'=>'IDR']],'JournalEntries'=>[]];
        foreach([['2026-08-31',1],['2026-09-01',2]] as [$date,$id])$e['objects']['JournalEntries'][]=['JdtNum'=>$id,'ReferenceDate'=>$date,'JournalEntryLines'=>[['Line_ID'=>0,'AccountCode'=>'SYNTHETIC_BANK','Debit'=>'100','Credit'=>'0','FCCurrency'=>null]]];
        $account=new BankAccount(['gl_account'=>'SYNTHETIC_BANK','currency_code'=>'IDR']);$lines=app(BankReconciliation::class)->lines($e,$account,'2026-11-18');$this->assertSame(['2:0'],array_keys($lines));
    }
    public function test_cutoff_older_than_collected_bank_activity_is_rejected():void {
        $this->expectExceptionMessage('BANK_TRANSACTION_WINDOW');app(BankReconciliation::class)->lines($this->context(),new BankAccount,'2026-08-31');
    }
}
