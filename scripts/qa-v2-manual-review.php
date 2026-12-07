<?php
/** Small explicit synthetic Testing fixture for the manual review browser journey. */
if(PHP_SAPI!=='cli'||!app()->environment('testing')||config('database.connections.mysql.database')!=='faros_phase01_testing'){throw new RuntimeException('Dedicated Testing CLI required');}
return new class {
    use \Tests\Support\ReconciliationFixture;
    protected function mock(string $class){$m=\Mockery::mock($class);app()->instance($class,$m);return $m;}
    protected function assertSame($expected,$actual,$detail=''):void{if($expected!==$actual){throw new RuntimeException('QA_MANUAL_CONTRACT_FAILED');}}
    public function seed(string $password):array {
        return \Illuminate\Support\Facades\DB::transaction(function()use($password){
            config(['v2.matching'=>true,'v2.command_center'=>true]);$this->financeFixture(true);
            $this->objects['JournalEntries'][1]['Reference']='SAP-REFERENCE-ONLY';
            $this->objects['JournalEntries'][1]+=['OriginalJournal'=>'ttReceipt','Original'=>20,'UseAutoStorno'=>'tNO','StornoDate'=>null];
            $this->objects['IncomingPayments'][0]+=['TransferAccount'=>'BANK_GL','TransferSum'=>'200000','DocNum'=>200];
            $snapshot=$this->snapshot($this->objects,'2026-10-20','2026-11-02');$engine=app(\App\Services\Reconciliation\SmartBankMatching::class);
            $run=$engine->request($this->maker,['bank_account_id'=>$this->account->id,'sap_snapshot_id'=>$snapshot->id,'cutoff'=>'2026-11-02','request_key'=>(string)\Illuminate\Support\Str::uuid()]);$engine->execute($run->id);$this->assertSame('completed',$run->fresh()->status);
            $result=\App\Models\BankMatchResult::where('bank_matching_run_id',$run->id)->where('bank_transaction_id',$this->tx[0]->id)->sole();
            foreach([$this->admin,$this->maker,$this->reviewer,$this->approver] as $u){$u->update(['name'=>'Synthetic manual review QA','password'=>$password]);}
            app(\App\Services\AuditTrailService::class)->append('qa','qa.manual_review_seeded','company',$this->company->id,$this->admin->id,$this->company->id,after:['reason_code'=>'SYNTHETIC_BROWSER_FIXTURE']);
            return ['admin_id'=>$this->admin->id,'company_ids'=>[$this->company->id],'source_ids'=>[$this->source->id],'account_ids'=>[$this->account->id],'actor_ids'=>[$this->admin->id,$this->maker->id,$this->reviewer->id,$this->approver->id],'user'=>['id'=>$this->maker->id,'email'=>$this->maker->email],'snapshot_id'=>$snapshot->id,'transaction_id'=>$result->bank_transaction_id,'result_id'=>$result->id,'currencies'=>[$this->source->id=>'IDR']];
        });
    }
};
