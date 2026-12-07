<?php
/** Dedicated synthetic Testing fixture; never an HTTP endpoint. */
if (PHP_SAPI !== 'cli' || ! app()->environment('testing') || config('database.connections.mysql.database') !== 'faros_phase01_testing') { throw new RuntimeException('DEDICATED_TESTING_REQUIRED'); }
return new class {
    use \Tests\Support\ReconciliationFixture;
    protected function mock(string $class) { $m=\Mockery::mock($class);app()->instance($class,$m);return $m; }
    protected function assertSame($a,$b,$detail=''):void { if($a!==$b){throw new RuntimeException('QA_WORKBENCH_CONTRACT');} }
    public function seed(string $password): array
    {
        config(['v2.matching'=>true,'v2.command_center'=>true,'v2.automatic_approval'=>false]);
        if (app(\App\Services\Reconciliation\BankMatchingAutomation::class)->policy()['definition']['enabled'] ?? false) { throw new RuntimeException('OTHER_TESTING_AUTOMATION_PRESERVED'); }
        return \Illuminate\Support\Facades\DB::transaction(function()use($password){
            $this->financeFixture(true);
            foreach([1,2] as $i){$this->objects['JournalEntries'][$i]+=['OriginalJournal'=>$i===1?'ttReceipt':'ttVendorPayment','Original'=>$i===1?20:30,'UseAutoStorno'=>'tNO','StornoDate'=>null];}
            $this->objects['JournalEntries'][1]['Reference']='SAP_ONLY_REFERENCE';
            $this->objects['IncomingPayments'][0]+=['TransferAccount'=>'BANK_GL','TransferSum'=>'200000','DocNum'=>200];
            $this->objects['VendorPayments']=[['DocEntry'=>30,'DocNum'=>300,'DocDate'=>'2026-11-02','DocCurrency'=>'IDR','Cancelled'=>'tNO','TransferAccount'=>'BANK_GL','TransferSum'=>'300000','PaymentInvoices'=>[]]];
            $snapshot=$this->snapshot($this->objects,'2026-10-20','2026-11-03');
            $path=storage_path('app/private/runtime/qa-wb-'.bin2hex(random_bytes(6)).'.csv');
            file_put_contents($path,"#FAROS SYNTHETIC STATEMENT - TEST ONLY\n#Account: QA00001234\n#Currency: IDR\n#Period Start: 2026-11-03\n#Period End: 2026-11-03\n#Opening Balance: 900000\n#Closing Balance: 975000\nDate,Reference,Description,Debit,Credit,Balance\n2026-11-03,NO_MATCH,TEST UNMATCHED RECEIPT,0,75000,975000\n");
            try{
                $i=app(\App\Services\Intake\StatementIntake::class)->upload($this->maker,$this->account->id,$path,'synthetic-unmatched.csv');app(\App\Services\Intake\StatementIntake::class)->scan($i->id);$run=app(\App\Services\Parsing\StatementParsing::class)->request($this->maker,$i->id,['request_key'=>(string)\Illuminate\Support\Str::uuid()]);app(\App\Services\Parsing\StatementParsing::class)->execute($run->id);$s=\App\Models\BankStatement::where('statement_parse_run_id',$run->id)->sole();$w=app(\App\Services\Parsing\StatementWorkflow::class);$w->submit($this->maker,$s->id,$s->version);$s->refresh();$w->review($this->reviewer,$s->id,$s->version);$s->refresh();$w->approve($this->approver,$s->id,$s->version);
            }finally{unlink($path);}
            $role=app(\App\Services\SecurityAdministration::class)->role($this->admin,['code'=>'qa_wb_'.bin2hex(random_bytes(4)),'label'=>'Synthetic automatic bank workflow','permissions'=>array_keys(config('security.permissions'))]);\Illuminate\Support\Facades\DB::table('user_roles')->insert(['user_id'=>$this->maker->id,'role_id'=>$role->id]);app(\App\Services\SecurityAdministration::class)->grantCompany($this->admin,$this->maker->id,$this->company->id,true,true);
            foreach([$this->admin,$this->maker,$this->reviewer,$this->approver] as $u){$u->update(['name'=>'Synthetic bank workbench QA','password'=>$password]);}
            config(['v2.automatic_approval'=>true]);$policy=app(\App\Services\Reconciliation\BankMatchingAutomation::class)->configure($this->maker,true);
            return ['admin_id'=>$this->admin->id,'company_ids'=>[$this->company->id],'source_ids'=>[$this->source->id],'account_ids'=>[$this->account->id],'actor_ids'=>[$this->admin->id,$this->maker->id,$this->reviewer->id,$this->approver->id],'user'=>['id'=>$this->maker->id,'email'=>$this->maker->email],'snapshot_id'=>$snapshot->id,'policy_id'=>$policy->id,'transaction_ids'=>\App\Models\BankTransaction::where('bank_account_id',$this->account->id)->orderBy('transaction_date')->pluck('id')->all(),'currencies'=>[$this->source->id=>'IDR']];
        });
    }
    public function disable(array $f):bool
    {
        $p=app(\App\Services\Reconciliation\BankMatchingAutomation::class)->policy();if($p['event']->id!==$f['policy_id']){throw new RuntimeException('PARALLEL_POLICY_PRESERVED');}
        app(\App\Services\Reconciliation\BankMatchingAutomation::class)->configure(\App\Models\User::findOrFail($f['user']['id']),false);return true;
    }
};
