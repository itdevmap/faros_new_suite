<?php
// Isolated synthetic UI fixture. Never loaded by the application.
if(PHP_SAPI!=='cli'||!app()->environment('testing')||config('database.connections.mysql.database')!=='faros_phase01_testing')throw new RuntimeException('Dedicated Testing CLI only');
return new class {
    use \Tests\Support\ReconciliationFixture;
    protected function mock(string $class){$m=\Mockery::mock($class);app()->instance($class,$m);return $m;}
    protected function assertSame($expected,$actual,$detail=''):void{if($expected!==$actual)throw new RuntimeException('QA_CONTRACT_FAILED');}
    public function seed(string $password,string $module='bank'):array{
        $this->financeFixture(true);
        $this->objects['IncomingPayments'][0] += ['CardName'=>'QA Customer Receipt','DocType'=>'rCustomer','TransferAccount'=>'BANK_GL','TransferSum'=>'200000'];
        $this->objects['JournalEntries'][1] += ['OriginalJournal'=>'ttReceipt','Original'=>20,'UseAutoStorno'=>'tNO','StornoDate'=>null];
        $this->objects['VendorPayments'] = [['DocEntry'=>30,'DocDate'=>'2026-11-02','DocCurrency'=>'IDR','CardCode'=>'TEST_VENDOR','CardName'=>'QA Vendor <script>window.bpInjected=true</script>','DocType'=>'rSupplier','Cancelled'=>'tNO','TransferAccount'=>'BANK_GL','TransferSum'=>'300000','PaymentInvoices'=>[]]];
        $this->objects['JournalEntries'][2] += ['OriginalJournal'=>'ttVendorPayment','Original'=>30,'UseAutoStorno'=>'tNO','StornoDate'=>null];
        $this->sap=$this->snapshot($this->objects,'2026-10-20','2026-11-02');$actors=[];
        foreach(['admin','maker','reviewer','approver'] as $role){$u=$this->{$role};$u->update(['name'=>'QA '.ucfirst($role),'password'=>$password]);$actors[$role]=['id'=>$u->id,'email'=>$u->email];}
        app(\App\Services\AuditTrailService::class)->append('qa','qa.bank_business_partner','company',$this->company->id,$this->admin->id,$this->company->id,after:['reason_code'=>'SYNTHETIC_PARTNER_UI_ONLY','entity_ids'=>[$this->sap->id],'counts'=>['transactions'=>2]]);
        return ['actors'=>$actors,'company_id'=>$this->company->id,'source_id'=>$this->source->id,'account_id'=>$this->account->id,'sap_snapshot_id'=>$this->sap->id,'transactions'=>array_map(fn($t)=>['id'=>$t->id,'date'=>$t->transaction_date],$this->tx)];
    }
};
