<?php
// Isolated synthetic UI data; never used by application runtime.
if(PHP_SAPI!=='cli'||!app()->environment('testing')||config('database.connections.mysql.database')!=='faros_phase01_testing') { throw new RuntimeException('DEDICATED_TESTING_ONLY'); }
return new class {
    use \Tests\Support\ReconciliationFixture,\Tests\Support\ApParityFixture;
    protected function mock(string $class) { $m=\Mockery::mock($class);app()->instance($class,$m);return $m; }
    protected function assertSame($expected,$actual,$detail=''):void { if($expected!==$actual) { throw new RuntimeException('QA_CONTRACT_FAILED'); } }
    public function seed(string $password,string $unused='bank'):array {
        config(['v2.ar_workspace'=>true,'v2.ap_workspace'=>true,'v2.matching'=>true,'v2.automatic_approval'=>false]);$this->financeFixture(true);$this->give($this->maker,'finance_accounting_manager');
        $o=$this->arObjects();$ap=$this->apParityObjects();$o['PurchaseInvoices']=$ap['PurchaseInvoices'];$o['PurchaseCreditNotes']=[];$o['PurchaseDownPayments']=[];$o['VendorPayments']=$ap['VendorPayments'];
        $o['IncomingPayments'][0]['DocType']='rCustomer';$o['IncomingPayments'][0]['CardName']='PT. Test Receipt';$o['VendorPayments'][0]['DocType']='rSupplier';$o['VendorPayments'][0]['CardName']='Synthetic Vendor';
        $o['JournalEntries']=[$o['JournalEntries'][0],$o['JournalEntries'][1],$o['JournalEntries'][3]];
        foreach([1,3] as $n) { $j=$ap['JournalEntries'][$n];$j['JdtNum']+=100;$o['JournalEntries'][]=$j; }$o['PurchaseInvoices'][0]['TransNum']+=100;
        foreach($o['JournalEntries'] as &$j) { $j['UseAutoStorno']='tNO';$j['StornoDate']=null; }unset($j);
        $o['IncomingPayments'][0]['CashSum']='0';$o['IncomingPayments'][0]['TransferSum']='200000';$o['IncomingPayments'][0]['TransferAccount']='BANK_GL';
        foreach(['Invoices'=>'100000','PurchaseInvoices'=>'50000'] as $family=>$paid) { $o[$family][0]['PaidToDate']=$paid;$o[$family][0]['NumberOfInstallments']=1;$o[$family][0]['DocumentStatus']='bost_Open'; }
        $this->sap=$this->snapshot($o,'2026-10-20','2026-11-03');
        foreach([\App\Services\Reconciliation\ArAnalysis::class,\App\Services\Reconciliation\ApAnalysis::class] as $class) { $s=app($class);$r=$s->request($this->maker,['sap_snapshot_id'=>$this->sap->id,'cutoff'=>'2026-11-02','currency'=>'IDR','request_key'=>(string)\Illuminate\Support\Str::uuid()],false);$s->execute($r->id); }
        $s=app(\App\Services\Reconciliation\SmartBankMatching::class);$r=$s->request($this->maker,['bank_account_id'=>$this->account->id,'sap_snapshot_id'=>$this->sap->id,'cutoff'=>'2026-11-02','request_key'=>(string)\Illuminate\Support\Str::uuid()],false);$s->execute($r->id);
        $matched=\App\Models\BankMatchCurrent::where('bank_account_id',$this->account->id)->where('matching_status','MATCHED')->count();if(!$matched) { throw new RuntimeException('MATCHED_FIXTURE_REQUIRED'); }
        foreach([\App\Services\Reconciliation\ArAnalysis::class,\App\Services\Reconciliation\ApAnalysis::class] as $class) { app($class)->request($this->maker,['sap_snapshot_id'=>$this->sap->id,'cutoff'=>'2026-11-03','currency'=>'IDR','request_key'=>(string)\Illuminate\Support\Str::uuid()],false); }
        $actors=[];foreach(['admin','maker','reviewer','approver'] as $role) { $u=$this->{$role};$u->update(['name'=>'Synthetic '.ucfirst($role),'password'=>$password]);$actors[$role]=['id'=>$u->id,'email'=>$u->email]; }
        return ['actors'=>$actors,'company_id'=>$this->company->id,'source_id'=>$this->source->id,'account_id'=>$this->account->id,'sap_snapshot_id'=>$this->sap->id,'matched'=>$matched,'transactions'=>array_map(fn($t)=>['id'=>$t->id,'date'=>$t->transaction_date],$this->tx)];
    }
};
