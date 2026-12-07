<?php
if(PHP_SAPI!=='cli'||!app()->environment('testing')){throw new RuntimeException('OWNED_TESTING_ONLY');}
App\Services\TestDatabaseGuard::assertSafe(app()->environment(),config('database.connections.mysql'),app()->configurationIsCached());
return new class {
 use \Tests\Support\ReconciliationFixture;
 protected function mock(string $class){$m=\Mockery::mock($class);app()->instance($class,$m);return $m;}
 protected function assertSame($a,$b,$detail=''):void{if($a!==$b)throw new RuntimeException('QA_FIXTURE_CONTRACT');}
 public function seed(string $password):array {
  config(['v2.automatic_approval'=>false]);
  return \Illuminate\Support\Facades\DB::transaction(function()use($password){
   $this->financeFixture(true);
   $this->objects['JournalEntries'][1]+=['OriginalJournal'=>'ttReceipt','Original'=>20];
   $this->objects['IncomingPayments'][0]+=['DocNum'=>1200];
   $this->objects['IncomingPayments'][0]['PaymentInvoices']=[['DocEntry'=>10,'InvoiceType'=>'it_Invoice','SumApplied'=>'120000'],['DocEntry'=>11,'InvoiceType'=>'it_Invoice','SumApplied'=>'80000']];
   $this->objects['Invoices']=[];
   foreach([10,11] as $id){$this->objects['Invoices'][]=['DocEntry'=>$id,'DocNum'=>12000+$id,'DocDate'=>'2026-10-31','DocCurrency'=>'IDR','CardCode'=>'TEST CUSTOMER COMPANY','Cancelled'=>'tNO','DocTotal'=>$id===10?'120000':'80000'];}
   $this->objects['IncomingPayments'][0]['CardCode']='TEST CUSTOMER COMPANY';
   $snapshot=$this->snapshot($this->objects,'2026-10-20','2026-11-02');
   $this->maker->update(['name'=>'Synthetic allocation tester','password'=>$password]);
   return ['admin_id'=>$this->admin->id,'company_ids'=>[$this->company->id],'source_ids'=>[$this->source->id],'account_ids'=>[$this->account->id],'actor_ids'=>[$this->admin->id,$this->maker->id,$this->reviewer->id,$this->approver->id],'user'=>['id'=>$this->maker->id,'email'=>$this->maker->email],'snapshot_id'=>$snapshot->id,'transaction_ids'=>array_map(fn($t)=>$t->id,$this->tx),'currencies'=>[$this->source->id=>'IDR']];
  });
 }
};
