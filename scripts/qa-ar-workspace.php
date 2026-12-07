<?php
if(PHP_SAPI!=='cli'||!app()->environment('testing')){throw new RuntimeException('TESTING_ONLY');}
App\Services\TestDatabaseGuard::assertSafe(app()->environment(),config('database.connections.mysql'),app()->configurationIsCached());
return new class {
    use \Tests\Support\ReconciliationFixture,\Tests\Support\ArFixture;
    protected function mock(string $class){$m=\Mockery::mock($class);app()->instance($class,$m);return $m;}
    protected function assertSame($a,$b,$detail=''):void{if($a!==$b){throw new RuntimeException('AR_QA_CONTRACT');}}
    public function seed(string $password):array {
        config(['v2.ar_workspace'=>true,'v2.automatic_approval'=>false]);
        return \Illuminate\Support\Facades\DB::transaction(function()use($password){
            $this->financeFixture(true);$o=$this->arObjects();$template=$o['Invoices'][0];$je=$o['JournalEntries'][3];$o['Invoices']=[];array_splice($o['JournalEntries'],3,1);
            for($n=0;$n<40;$n++){$id=10+$n;$invoice=$template;$invoice['DocEntry']=$id;$invoice['DocNum']=1001+$n;$invoice['TransNum']=$id;$invoice['CardCode']=$n<3?'TEST_CUSTOMER':'TEST_CUSTOMER_'.$n;$invoice['CardName']=$n<3?'Synthetic Group Customer':'Synthetic Customer '.$n;$invoice['DocumentStatus']=$n===0||$n===2?'bost_Close':'bost_Open';if($n===38){unset($invoice['Cancelled']);}if($n===39){$invoice['UpdateDate']='2026-11-19';}$o['Invoices'][]=$invoice;$journal=$je;$journal['JdtNum']=$id;$journal['Original']=$id;$journal['JournalEntryLines'][0]['ShortName']=$invoice['CardCode'];$o['JournalEntries'][]=$journal;}
            $p=$o['IncomingPayments'][0];$line=$p['PaymentInvoices'][0];$p['DocNum']=2001;$p['CardName']='Synthetic Group Customer';$p['CashSum']='160000';unset($p['CheckSum'],$p['CreditSum']);$p['PaymentChecks']=[];$p['PaymentCreditCards']=[];$p['PaymentAccounts']=[];$p['PaymentInvoices']=[];
            foreach([[10,'60000'],[11,'100000']] as [$id,$amount]){$l=$line;$l['DocEntry']=$id;$l['SumApplied']=$amount;$l['LineNum']=count($p['PaymentInvoices']);$p['PaymentInvoices'][]=$l;}
            $q=$p;$q['DocEntry']=21;$q['DocNum']=2002;$q['CashSum']='340000';$q['PaymentInvoices']=[];foreach([[10,'140000'],[12,'200000']] as [$id,$amount]){$l=$line;$l['DocEntry']=$id;$l['SumApplied']=$amount;$l['LineNum']=count($q['PaymentInvoices']);$q['PaymentInvoices'][]=$l;}
            $o['IncomingPayments']=[$p,$q];$o['JournalEntries'][1]['UseAutoStorno']='tNO';$o['JournalEntries'][1]['StornoDate']=null;$o['JournalEntries'][1]['JournalEntryLines'][0]['Debit']='160000';$o['JournalEntries'][1]['JournalEntryLines'][1]['Credit']='160000';
            $paymentJournal=$o['JournalEntries'][1];$paymentJournal['JdtNum']=90;$paymentJournal['Original']=21;$paymentJournal['JournalEntryLines'][0]['Debit']='340000';$paymentJournal['JournalEntryLines'][1]['Credit']='340000';$o['JournalEntries'][]=$paymentJournal;
            $this->sap=$this->snapshot($o);$run=app(\App\Services\Reconciliation\ArAnalysis::class)->request($this->maker,['sap_snapshot_id'=>$this->sap->id,'cutoff'=>'2026-11-02','currency'=>'IDR','request_key'=>(string)\Illuminate\Support\Str::uuid()],false);app(\App\Services\Reconciliation\ArAnalysis::class)->execute($run->id);
            foreach([$this->maker,$this->reviewer,$this->approver] as $index=>$u){$u->update(['name'=>['Synthetic AR Maker','Synthetic AR Reviewer','Synthetic AR Approver'][$index],'password'=>$password]);}
            $rows=\App\Models\ArDocumentResult::where('ar_analysis_run_id',$run->id)->where('family','Invoices')->get()->keyBy('source_key');
            return ['admin_id'=>$this->admin->id,'company_ids'=>[$this->company->id],'source_ids'=>[$this->source->id],'account_ids'=>[$this->account->id],'actor_ids'=>[$this->admin->id,$this->maker->id,$this->reviewer->id,$this->approver->id],'users'=>array_map(fn($u)=>['id'=>$u->id,'email'=>$u->email],[$this->maker,$this->reviewer,$this->approver]),'currencies'=>[$this->source->id=>'IDR'],'run_id'=>$run->id,'snapshot_id'=>$this->sap->id,'invoice_id'=>$rows->get('10')->id,'partial_id'=>$rows->get('11')->id,'unknown_id'=>$rows->get('48')->id];
        });
    }
};
