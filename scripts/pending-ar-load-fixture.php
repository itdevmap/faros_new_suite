<?php
/** Owned synthetic AR capacity fixture, exact isolated Testing only. */
if(PHP_SAPI!=='cli'||!app()->environment('testing'))throw new RuntimeException('TESTING_ONLY');
App\Services\TestDatabaseGuard::assertSafe(app()->environment(),config('database.connections.mysql'),app()->configurationIsCached());
return new class {
 use Tests\Support\ReconciliationFixture,Tests\Support\ArFixture;
 protected function mock(string $class){$m=Mockery::mock($class);app()->instance($class,$m);return $m;}
 protected function assertSame($a,$b,$detail=''):void{if($a!==$b)throw new RuntimeException('AR_LOAD_FIXTURE_CONTRACT');}
 public function seed(string $password,string $checkpoint,string $progress):array{
  config(['v2.ar_workspace'=>true,'v2.automatic_approval'=>false]);$this->financeFixture(true);
  $rootCompany=$this->company;$rootSource=$this->source;$rootAccount=$this->account;$users=[$this->maker];for($i=1;$i<10;$i++)$users[]=$this->actor('finance_staff');
  foreach(array_merge([$this->admin,$this->reviewer,$this->approver],$users) as $u)$u->update(['name'=>'Synthetic AR load user','password'=>$password]);
  $f=['company_ids'=>[],'source_ids'=>[],'account_ids'=>[$rootAccount->id],'run_ids'=>[],'currencies'=>[],'admin_id'=>$this->admin->id,'actor_ids'=>array_map(fn($u)=>$u->id,array_merge([$this->admin,$this->reviewer,$this->approver],$users)),'users'=>array_map(fn($u)=>['id'=>$u->id,'email'=>$u->email],$users),'invoices'=>0,'payments'=>0];
  $started=microtime(true);
  for($company=0;$company<13;$company++){
   if($company===0){$this->company=$rootCompany;$this->source=$rootSource;}else{
    $code='QAF_ARLOAD_'.strtoupper(bin2hex(random_bytes(4)));
    $this->company=app(App\Services\SecurityAdministration::class)->company($this->admin,['company_code'=>$code,'company_name'=>'Synthetic AR capacity company']);
    $this->source=app(App\Services\Sap\SapRegistry::class)->create($this->admin,['company_id'=>$this->company->id,'environment'=>'Testing','company_db'=>'SYNTHETIC_'.$code,'base_url'=>'https://erp.example.invalid:50000/b1s/v2','credential_reference'=>$code]);
    app(App\Services\Sap\SapRegistry::class)->credentials($this->admin,$this->source->id,'synthetic-reader','synthetic-test-only');$this->source->refresh();
   }
   $f['company_ids'][]=$this->company->id;$f['source_ids'][]=$this->source->id;$f['currencies'][$this->source->id]='IDR';config(['sap.local_currencies.'.$this->source->id=>'IDR']);
   file_put_contents($checkpoint,json_encode($f,JSON_THROW_ON_ERROR),LOCK_EX);
   foreach(array_merge([$this->reviewer,$this->approver],$users) as $u)app(App\Services\SecurityAdministration::class)->grantCompany($this->admin,$u->id,$this->company->id,true,$u->id===$this->approver->id);
   $count=1153+($company<11?1:0);$objects=['ChartOfAccounts'=>[['Code'=>'BANK_GL','Currency'=>'IDR'],['Code'=>'AR_GL','Currency'=>'IDR']],'Invoices'=>[],'IncomingPayments'=>[],'CreditNotes'=>[],'JournalEntries'=>[]];
   for($n=0;$n<$count;$n++){
    $id=100+$n;$date='2026-10-'.str_pad((string)(1+$n%31),2,'0',STR_PAD_LEFT);$bp='SYNTHETIC_BP_'.$n;$amount=(string)(100000+$n);$paid=$n%2===0;
    $objects['Invoices'][]=['DocEntry'=>$id,'DocNum'=>100000+$n,'DocDate'=>$date,'UpdateDate'=>'2026-10-31','DocDueDate'=>'2026-11-07','DocCurrency'=>'IDR','CardCode'=>$bp,'CardName'=>'Synthetic capacity customer '.$n,'ControlAccount'=>'AR_GL','TransNum'=>$id,'DocTotal'=>$amount,'WTApplied'=>'0','Cancelled'=>'tNO','DocumentStatus'=>$paid?'bost_Close':'bost_Open','NumAtCard'=>'ARLOAD_'.$n,'DocumentLines'=>[],'DownPaymentsToDraw'=>[]];
    $objects['JournalEntries'][]=['JdtNum'=>$id,'ReferenceDate'=>$date,'OriginalJournal'=>'ttARInvoice','Original'=>$id,'UseAutoStorno'=>'tNO','StornoDate'=>null,'JournalEntryLines'=>[['Line_ID'=>0,'AccountCode'=>'AR_GL','ShortName'=>$bp,'Debit'=>$amount,'Credit'=>'0'],['Line_ID'=>1,'AccountCode'=>'REVENUE','Debit'=>'0','Credit'=>$amount]]];
    if($paid){$payment=20000+$n;$journal=40000+$n;$objects['IncomingPayments'][]=['DocEntry'=>$payment,'DocNum'=>200000+$n,'DocDate'=>$date,'DocCurrency'=>'IDR','CardCode'=>$bp,'CardName'=>'Synthetic capacity customer '.$n,'Cancelled'=>'tNO','CashSum'=>$amount,'TransferSum'=>'0','CheckSum'=>'0','CreditSum'=>'0','PaymentChecks'=>[],'PaymentCreditCards'=>[],'PaymentAccounts'=>[],'Reference1'=>'ARLOAD_'.$n,'PaymentInvoices'=>[['DocEntry'=>$id,'InvoiceType'=>'it_Invoice','SumApplied'=>$amount,'LineNum'=>0,'InstallmentId'=>0,'LinkDate'=>$date,'DiscountPercent'=>'0','TotalDiscount'=>'0']]];
     $objects['JournalEntries'][]=['JdtNum'=>$journal,'ReferenceDate'=>$date,'OriginalJournal'=>'ttReceipt','Original'=>$payment,'UseAutoStorno'=>'tNO','StornoDate'=>null,'JournalEntryLines'=>[['Line_ID'=>0,'AccountCode'=>'BANK_GL','Debit'=>$amount,'Credit'=>'0'],['Line_ID'=>1,'AccountCode'=>'AR_GL','ShortName'=>$bp,'Debit'=>'0','Credit'=>$amount]]];
    }
   }
   $this->objects=$objects;$this->sap=$this->snapshot($objects,'2026-10-01','2026-11-02');$run=app(App\Services\Reconciliation\ArAnalysis::class)->request($this->maker,['sap_snapshot_id'=>$this->sap->id,'cutoff'=>'2026-10-31','currency'=>'IDR','request_key'=>(string)Illuminate\Support\Str::uuid()],false);app(App\Services\Reconciliation\ArAnalysis::class)->execute($run->id);
   if($run->fresh()->status!=='completed')throw new RuntimeException('AR_LOAD_ANALYSIS_FAILED');
   $f['run_ids'][]=$run->id;$f['invoices']+=$count;$f['payments']+=count($objects['IncomingPayments']);
   file_put_contents($checkpoint,json_encode($f,JSON_THROW_ON_ERROR),LOCK_EX);file_put_contents($progress,json_encode(['companies'=>count($f['company_ids']),'invoices'=>$f['invoices'],'payments'=>$f['payments'],'seconds'=>round(microtime(true)-$started,2)],JSON_THROW_ON_ERROR));
   unset($objects,$run);gc_collect_cycles();
  }
  if($f['invoices']!==15000)throw new RuntimeException('AR_LOAD_SIZE_MISMATCH');$f['seed_seconds']=round(microtime(true)-$started,3);
  app(App\Services\AuditTrailService::class)->append('qa','qa.ar_capacity_seeded','company',$f['company_ids'][0],$f['admin_id'],$f['company_ids'][0],after:['reason_code'=>'SYNTHETIC_TESTING_ONLY','counts'=>['companies'=>13,'invoices'=>15000,'users'=>10,'payments'=>$f['payments']]]);
  file_put_contents($checkpoint,json_encode($f,JSON_THROW_ON_ERROR),LOCK_EX);return $f;
 }
 public function repairRoot(array $f):array{
  config(['sap.endpoints'=>['erp.example.invalid:50000'=>['192.0.2.10']]]);
  foreach($f['company_ids'] as $id){if(!str_starts_with(App\Models\Company::findOrFail($id)->company_code,'QAF_'))throw new RuntimeException('OWNED_QA_ONLY');}
  $this->admin=App\Models\User::findOrFail($f['admin_id']);$this->maker=App\Models\User::findOrFail($f['users'][0]['id']);$this->reviewer=App\Models\User::findOrFail($f['actor_ids'][1]);$this->approver=App\Models\User::findOrFail($f['actor_ids'][2]);$this->source=App\Models\SapDataSource::findOrFail($f['source_ids'][0]);$this->company=App\Models\Company::findOrFail($f['company_ids'][0]);
  foreach($f['currencies'] as $id=>$currency)config(['sap.local_currencies.'.$id=>$currency]);
  $old=App\Models\ArAnalysisRun::findOrFail($f['run_ids'][0]);$e=app(App\Services\Reconciliation\SnapshotEvidence::class)->read($old->sap_snapshot_id,app(App\Services\Reconciliation\ArReconciliation::class)->requiredObjects(),'2026-10-31',false);$this->objects=$e['objects'];unset($e);$this->sap=$this->snapshot($this->objects,'2026-10-01','2026-11-02');$run=app(App\Services\Reconciliation\ArAnalysis::class)->request($this->maker,['sap_snapshot_id'=>$this->sap->id,'cutoff'=>'2026-10-31','currency'=>'IDR','request_key'=>(string)Illuminate\Support\Str::uuid()],false);app(App\Services\Reconciliation\ArAnalysis::class)->execute($run->id);$f['run_ids'][0]=$run->id;return $f;
 }
};
