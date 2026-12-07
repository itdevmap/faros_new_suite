<?php
if (PHP_SAPI !== 'cli' || !app()->environment('testing')) { throw new RuntimeException('OWNED_TESTING_ONLY'); }
App\Services\TestDatabaseGuard::assertSafe(app()->environment(), config('database.connections.mysql'), app()->configurationIsCached());
return new class {
    use \Tests\Support\ReconciliationFixture;
    protected function mock(string $class) { $m=\Mockery::mock($class);app()->instance($class,$m);return $m; }
    protected function assertSame($a,$b,$detail=''):void { if($a!==$b){throw new RuntimeException('QA_SUMMARY_FIXTURE_CONTRACT');} }
    public function seed(string $password):array {
        config(['v2.matching'=>true,'v2.automatic_approval'=>false]);
        return \Illuminate\Support\Facades\DB::transaction(function()use($password){
            $this->financeFixture(true);
            $snapshot=$this->snapshot($this->objects,'2026-10-20','2026-11-03');
            $path=storage_path('app/private/runtime/qa-summary-'.bin2hex(random_bytes(6)).'.csv');
            file_put_contents($path,"#FAROS SYNTHETIC STATEMENT - TEST ONLY\n#Account: QA00001234\n#Currency: IDR\n#Period Start: 2026-11-03\n#Period End: 2026-11-03\n#Opening Balance: 900000\n#Closing Balance: 975000\nDate,Reference,Description,Debit,Credit,Balance\n2026-11-03,NO_MATCH,TEST UNMATCHED RECEIPT,0,75000,975000\n");
            try {
                $i=app(\App\Services\Intake\StatementIntake::class)->upload($this->maker,$this->account->id,$path,'synthetic-summary.csv');app(\App\Services\Intake\StatementIntake::class)->scan($i->id);
                $run=app(\App\Services\Parsing\StatementParsing::class)->request($this->maker,$i->id,['request_key'=>(string)\Illuminate\Support\Str::uuid()]);app(\App\Services\Parsing\StatementParsing::class)->execute($run->id);
                $statement=\App\Models\BankStatement::where('statement_parse_run_id',$run->id)->sole();$workflow=app(\App\Services\Parsing\StatementWorkflow::class);
                foreach([[$this->maker,'submit'],[$this->reviewer,'review'],[$this->approver,'approve']] as [$actor,$action]){$workflow->$action($actor,$statement->id,$statement->version);$statement->refresh();}
            } finally { unlink($path); }
            $state=app(\App\Services\Reconciliation\BankMatchingState::class);
            $state->save($this->maker,$this->tx[0],['matching_status'=>'MATCHED','workflow_status'=>'PENDING_APPROVAL']);
            $state->save($this->maker,$this->tx[1],['matching_status'=>'NEEDS_REVIEW']);
            $this->maker->update(['name'=>'Synthetic bank summary tester','password'=>$password]);
            return ['admin_id'=>$this->admin->id,'company_ids'=>[$this->company->id],'source_ids'=>[$this->source->id],'account_ids'=>[$this->account->id],'actor_ids'=>[$this->admin->id,$this->maker->id,$this->reviewer->id,$this->approver->id],'user'=>['id'=>$this->maker->id,'email'=>$this->maker->email],'snapshot_id'=>$snapshot->id,'transaction_ids'=>\App\Models\BankTransaction::where('bank_account_id',$this->account->id)->orderBy('transaction_date')->pluck('id')->all(),'currencies'=>[$this->source->id=>'IDR'],'automation_event'=>app(\App\Services\Reconciliation\BankMatchingAutomation::class)->policy()['event']->id??null,'reference_event'=>app(\App\Services\Reconciliation\BankReferenceException::class)->current()['event_id']??null];
        });
    }
};
