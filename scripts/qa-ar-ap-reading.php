<?php
if(PHP_SAPI!=='cli'||!app()->environment('testing'))throw new RuntimeException('DEDICATED_TESTING_ONLY');
App\Services\TestDatabaseGuard::assertSafe(app()->environment(),config('database.connections.mysql'),app()->configurationIsCached());
return new class {
 use Tests\Support\ReconciliationFixture,Tests\Support\ApParityFixture;
 protected function mock(string $class){$m=Mockery::mock($class);app()->instance($class,$m);return $m;}
 protected function assertSame($a,$b,$reason=''):void{if($a!==$b)throw new RuntimeException('READING_QA_CONTRACT');}
 public function seed(string $password):array{
  config(['v2.ar_workspace'=>true,'v2.ap_workspace'=>true,'v2.automatic_approval'=>false]);$this->financeFixture(true);$this->give($this->maker,'finance_accounting_manager');
  $all=$this->arObjects();$all['Invoices']=$all['IncomingPayments']=$all['CreditNotes']=$all['PurchaseInvoices']=$all['VendorPayments']=$all['PurchaseCreditNotes']=$all['JournalEntries']=[];
  foreach(['ar','ap'] as $module){
   $base=$module==='ar'?$this->arObjects():$this->apParityObjects();$family=$module==='ar'?'Invoices':'PurchaseInvoices';$payments=$module==='ar'?'IncomingPayments':'VendorPayments';$offset=$module==='ar'?0:100;
   $i=$base[$family][0];$i['DocEntry']=$i['TransNum']=10+$offset;$i['DocNum']=1001+$offset;$i['CardName']='Synthetic '.strtoupper($module).' Partner';$i['PaidToDate']='200000';$i['NumberOfInstallments']=1;
   $all[$family][]=$i;$j=$base['JournalEntries'][3];$j['JdtNum']=$j['Original']=10+$offset;$all['JournalEntries'][]=$j;
   $p=$base[$payments][0];$p['DocEntry']=20+$offset;$p['DocNum']=2001+$offset;$p['DocType']=$module==='ar'?'rCustomer':'rSupplier';$p['PaymentInvoices'][0]['DocEntry']=10+$offset;$p['PaymentAccounts']=[];$all[$payments][]=$p;
   $payJournal=$base['JournalEntries'][1];$payJournal['JdtNum']=2+$offset;$payJournal['Original']=20+$offset;$payJournal['UseAutoStorno']='tNO';$payJournal['StornoDate']=null;$all['JournalEntries'][]=$payJournal;
   foreach([11,12,13,14] as $variant){
    $row=$i;$row['DocEntry']=$row['TransNum']=$variant+$offset;$row['DocNum']=1001+$offset+$variant-10;
    if($variant===11)$row['DocTotal']=$row['PaidToDate']='100000';
    if($variant===12){unset($row['Cancelled']);$row['CancelStatus']='csCancellation';}
    if($variant===13){$row['DocTotal']='100000';$row['PaidToDate']='25000';$row['DownPaymentAmount']='50000';$row['DownPaymentsToDraw']=[['DocEntry'=>900+$offset,'AmountToDraw'=>'50000']];$row['DocumentStatus']='bost_Open';$row['DocumentInstallments']=[['InstallmentId'=>1,'DueDate'=>$row['DocDueDate'],'Total'=>'100000']];}
    if($variant===14){$row['DocTotal']='10000';unset($row['PaidToDate']);$row['DocumentStatus']='bost_Open';}
    $all[$family][]=$row;
    if(in_array($variant,[11,14],true)){$j=$base['JournalEntries'][3];$j['JdtNum']=$j['Original']=$variant+$offset;foreach($j['JournalEntryLines'] as &$l)foreach(['Debit','Credit'] as $f)if(($l[$f]??'0')!=='0')$l[$f]=$row['DocTotal'];unset($l);$all['JournalEntries'][]=$j;}
   }
   $bad=$p;$bad['DocEntry']=21+$offset;$bad['DocNum']=2002+$offset;$bad['CashSum']='100000';$bad['PaymentInvoices'][0]['DocEntry']=11+$offset;$bad['PaymentInvoices'][0]['SumApplied']='100000';$all[$payments][]=$bad;
   $j=$payJournal;$j['JdtNum']=$j['Original']=21+$offset;foreach($j['JournalEntryLines'] as &$l)foreach(['Debit','Credit'] as $f)if(($l[$f]??'0')!=='0')$l[$f]='50000';unset($l);$all['JournalEntries'][]=$j;
   $free=$p;$free['DocEntry']=22+$offset;$free['DocNum']=2003+$offset;$free['CashSum']='50000';$free['PaymentInvoices']=[];$all[$payments][]=$free;$j['JdtNum']=$j['Original']=22+$offset;$all['JournalEntries'][]=$j;
  }
  $this->sap=$this->snapshot($all,'2026-10-20','2026-11-03');$result=[];
  foreach(['ar'=>App\Services\Reconciliation\ArAnalysis::class,'ap'=>App\Services\Reconciliation\ApAnalysis::class] as $module=>$class){$s=app($class);$run=$s->request($this->maker,['sap_snapshot_id'=>$this->sap->id,'cutoff'=>'2026-11-02','currency'=>'IDR','request_key'=>(string)Illuminate\Support\Str::uuid()],false);$s->execute($run->id);$model=$module==='ar'?App\Models\ArDocumentResult::class:App\Models\ApDocumentResult::class;$result[$module]=$model::where($module.'_analysis_run_id',$run->id)->pluck('id','source_key')->all();}
  $actors=[];foreach(['admin','maker','reviewer','approver'] as $role){$u=$this->{$role};$u->update(['name'=>'Synthetic Reading QA','password'=>$password]);$actors[$role]=['id'=>$u->id,'email'=>$u->email];}
  return ['company_id'=>$this->company->id,'source_id'=>$this->source->id,'account_ids'=>[$this->account->id],'company_ids'=>[$this->company->id],'source_ids'=>[$this->source->id],'actor_ids'=>array_column($actors,'id'),'admin_id'=>$this->admin->id,'actors'=>$actors,'rows'=>$result];
 }
};
