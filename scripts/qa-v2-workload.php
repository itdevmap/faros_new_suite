<?php
/** Synthetic isolated Testing workload. Never installed as an application endpoint. */
if(PHP_SAPI!=='cli'||!app()->environment('testing')||config('database.connections.mysql.database')!=='faros_phase01_testing'){throw new RuntimeException('Dedicated Testing CLI required');}
return new class {
    use \Tests\Support\ReconciliationFixture;
    protected function mock(string $class){$m=\Mockery::mock($class);app()->instance($class,$m);return $m;}
    protected function assertSame($expected,$actual,$detail=''):void{if($expected!==$actual){throw new RuntimeException('QA_V2_CONTRACT_FAILED:'.$detail);}}
    protected function bankCoaContract($request):array {
        parse_str(parse_url($request->url(),PHP_URL_QUERY)??'',$q);$code='BANK_GL';
        if(preg_match("/Code eq '([A-Za-z0-9_.-]+)'/",$q['$filter']??'',$m)){$code=$m[1];}
        return [['Code'=>$code,'Name'=>'Synthetic workload account','FormatCode'=>$code,'ActiveAccount'=>'tYES','CashAccount'=>'tYES','FrozenFor'=>'tNO','AcctCurrency'=>'IDR']];
    }
    public function seed(string $password, ?string $checkpoint=null):array {
        config(['v2.matching'=>true,'v2.command_center'=>true,'v2.inventory'=>true]);
        $this->financeFixture(true);$rootCompany=$this->company;$rootSource=$this->source;$rootAccount=$this->account;
        $started=microtime(true);$companies=$sources=$accounts=$snapshots=$currencies=[];$users=[$this->maker];
        for($u=1;$u<10;$u++){$users[]=$this->actor('finance_staff');}
        foreach(array_merge([$this->admin,$this->reviewer,$this->approver],$users) as $u){$u->update(['password'=>$password,'name'=>'Synthetic V2 QA']);}
        $counter=0;
        for($companyIndex=0;$companyIndex<13;$companyIndex++){
            if($companyIndex===0){$this->company=$rootCompany;$this->source=$rootSource;}
            else {
                $code='QAF_V2_'.strtoupper(bin2hex(random_bytes(4)));
                $this->company=app(\App\Services\SecurityAdministration::class)->company($this->admin,['company_code'=>$code,'company_name'=>'Synthetic V2 workload']);
                $this->source=app(\App\Services\Sap\SapRegistry::class)->create($this->admin,['company_id'=>$this->company->id,'environment'=>'Testing','company_db'=>'SYNTHETIC_'.$code,'base_url'=>'https://erp.example.invalid:50000/b1s/v2','credential_reference'=>$code]);
                app(\App\Services\Sap\SapRegistry::class)->credentials($this->admin,$this->source->id,'synthetic-reader','synthetic-contract-only');$this->source->refresh();
            }
            $companies[]=$this->company->id;$sources[]=$this->source->id;$currencies[$this->source->id]='IDR';config(['sap.local_currencies.'.$this->source->id=>'IDR']);
            if($checkpoint){file_put_contents($checkpoint,json_encode(['company_ids'=>$companies,'admin_id'=>$this->admin->id,'actor_ids'=>array_map(fn($u)=>$u->id,array_merge([$this->admin,$this->reviewer,$this->approver],$users))],JSON_THROW_ON_ERROR),LOCK_EX);}
            foreach(array_merge([$this->reviewer,$this->approver],$users) as $u){app(\App\Services\SecurityAdministration::class)->grantCompany($this->admin,$u->id,$this->company->id,true,$u->id===$this->approver->id);}
            $count=$companyIndex<8?5:4;$objects=['ChartOfAccounts'=>[],'JournalEntries'=>[]];$specs=[];
            for($n=0;$n<$count;$n++){
                $index=$counter++;$gl=$index===0?'BANK_GL':'BENCH_GL_'.$index;$accountNumber=$index===0?'QA00001234':'QV2'.str_pad((string)$index,8,'0',STR_PAD_LEFT);
                $specs[]=['index'=>$index,'gl'=>$gl,'account_number'=>$accountNumber];
                $objects['ChartOfAccounts'][]=['Code'=>$gl,'Name'=>'Synthetic workload bank','Currency'=>'IDR'];
                for($row=0;$row<250;$row++){
                    $journal=1000+$index*250+$row;$date='2026-10-'.str_pad((string)(1+intdiv($row*31,250)),2,'0',STR_PAD_LEFT);$amount=(string)(1000+$row);$incoming=$row%2===0;$ref='V2-'.$index.'-'.$row;
                    $objects['JournalEntries'][]=['JdtNum'=>$journal,'ReferenceDate'=>$date,'Reference'=>$ref,'OriginalJournal'=>'ttJournalEntry','Original'=>$journal,'UseAutoStorno'=>'tNO','StornoDate'=>null,'JournalEntryLines'=>[['Line_ID'=>0,'AccountCode'=>$gl,'Debit'=>$incoming?$amount:'0','Credit'=>$incoming?'0':$amount],['Line_ID'=>1,'AccountCode'=>'OFFSET','Debit'=>$incoming?'0':$amount,'Credit'=>$incoming?$amount:'0']]];
                }
            }
            $this->objects=$objects;$this->sap=$this->snapshot($objects,'2026-09-24','2026-10-31');$snapshots[$this->source->id]=$this->sap->id;
            foreach($specs as $spec){
                $account=$spec['index']===0?$rootAccount:app(\App\Services\Intake\StatementIntake::class)->account($this->admin,['company_id'=>$this->company->id,'sap_data_source_id'=>$this->source->id,'environment'=>'Testing','bank_code'=>'QA_BENCH','account_number'=>$spec['account_number'],'currency_code'=>'IDR','gl_account'=>$spec['gl']]);
                $accounts[]=$account->id;$balance=1000125;$rows=[];
                for($r=0;$r<250;$r++){$a=1000+$r;$in=$r%2===0;$balance+=$in?$a:-$a;$rows[]=implode(',',['2026-10-'.str_pad((string)(1+intdiv($r*31,250)),2,'0',STR_PAD_LEFT),'V2-'.$spec['index'].'-'.$r,'Synthetic workload',$in?'0':$a,$in?$a:'0',$balance]);}
                $csv="#FAROS SYNTHETIC STATEMENT - TEST ONLY\n#Account: ".$spec['account_number']."\n#Currency: IDR\n#Period Start: 2026-10-01\n#Period End: 2026-10-31\n#Opening Balance: 1000125\n#Closing Balance: {$balance}\nDate,Reference,Description,Debit,Credit,Balance\n".implode("\n",$rows)."\n";
                $file=tempnam(sys_get_temp_dir(),'faros-v2-');file_put_contents($file,$csv);
                try{$import=app(\App\Services\Intake\StatementIntake::class)->upload($this->maker,$account->id,$file,'synthetic-v2.csv');}finally{unlink($file);}
                app(\App\Services\Intake\StatementIntake::class)->scan($import->id);
                $run=app(\App\Services\Parsing\StatementParsing::class)->request($this->maker,$import->id,['request_key'=>(string)\Illuminate\Support\Str::uuid()]);app(\App\Services\Parsing\StatementParsing::class)->execute($run->id);
                $statement=\App\Models\BankStatement::where('statement_parse_run_id',$run->id)->sole();$workflow=app(\App\Services\Parsing\StatementWorkflow::class);
                $workflow->submit($this->maker,$statement->id,$statement->version);$statement->refresh();$workflow->review($this->reviewer,$statement->id,$statement->version);$statement->refresh();$workflow->approve($this->approver,$statement->id,$statement->version);
                app(\App\Services\Reconciliation\StatementCoverage::class)->configure($this->admin,$account->id,['frequency'=>'monthly','effective_from'=>'2026-10-01','deadline_hour'=>17,'grace_days'=>1,'weekdays'=>[1,2,3,4,5,6,7]]);
            }
        }
        app(\App\Services\AuditTrailService::class)->append('qa','qa.v2_workload_seeded','company',$rootCompany->id,$this->admin->id,$rootCompany->id,after:['reason_code'=>'SYNTHETIC_TESTING_ONLY','counts'=>['companies'=>13,'accounts'=>60,'transactions'=>15000,'concurrent_users'=>10]]);
        return ['company_ids'=>$companies,'source_ids'=>$sources,'account_ids'=>$accounts,'snapshots'=>$snapshots,'currencies'=>$currencies,'admin_id'=>$this->admin->id,'actor_ids'=>array_map(fn($u)=>$u->id,array_merge([$this->admin,$this->reviewer,$this->approver],$users)),'users'=>array_map(fn($u)=>['id'=>$u->id,'email'=>$u->email],$users),'reviewer'=>['id'=>$this->reviewer->id,'email'=>$this->reviewer->email],'approver'=>['id'=>$this->approver->id,'email'=>$this->approver->email],'seed_seconds'=>round(microtime(true)-$started,3)];
    }
    public function match(array $fixture, ?string $checkpoint=null):array {
        \Illuminate\Support\Facades\Queue::fake();
        config(['v2.matching'=>true,'v2.command_center'=>true,'sap.local_currencies'=>$fixture['currencies']]);$actor=\App\Models\User::findOrFail($fixture['users'][0]['id']);$times=[];$start=microtime(true);
        foreach($fixture['account_ids'] as $accountId){$a=\App\Models\BankAccount::findOrFail($accountId);$t=microtime(true);$service=app(\App\Services\Reconciliation\SmartBankMatching::class);$run=$service->request($actor,['bank_account_id'=>$a->id,'sap_snapshot_id'=>$fixture['snapshots'][$a->sap_data_source_id],'cutoff'=>'2026-10-31','request_key'=>(string)\Illuminate\Support\Str::uuid()]);$service->execute($run->id);$run->refresh();$times[]=['account_id'=>$a->id,'run_id'=>$run->id,'status'=>$run->status,'processed'=>$run->processed,'total'=>$run->total,'error_code'=>$run->error_code,'engine_version'=>$run->policy['engine_version']??null,'seconds'=>round(microtime(true)-$t,3)];if($checkpoint){file_put_contents($checkpoint,json_encode(['engine_version'=>$run->policy['engine_version']??null,'completed_accounts'=>count($times),'processed'=>array_sum(array_column($times,'processed')),'seconds'=>round(microtime(true)-$start,3),'runs'=>$times],JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR),LOCK_EX);}}
        $q=\App\Models\BankMatchCurrent::whereIn('bank_account_id',$fixture['account_ids'])->whereIn('bank_transaction_id',\App\Models\BankTransaction::select('id')->whereBetween('transaction_date',['2026-10-01','2026-10-31']));
        return ['seconds'=>round(microtime(true)-$start,3),'peak_bytes'=>memory_get_peak_usage(true),'runs'=>$times,'states'=>(clone $q)->selectRaw('matching_status,workflow_status,COUNT(*) AS n')->groupBy('matching_status','workflow_status')->get()->toArray(),'results'=>\App\Models\BankMatchResult::whereIn('bank_matching_run_id',array_column($times,'run_id'))->count(),'final_allocations'=>\App\Models\BankAllocation::whereIn('sap_data_source_id',$fixture['source_ids'])->count()];
    }
    public function retire(array $f):bool {
        foreach($f['company_ids'] as $id){$company=\App\Models\Company::findOrFail($id);if(!str_starts_with($company->company_code,'QAF_')){throw new RuntimeException('Owned QA companies only');}}
        \Illuminate\Support\Facades\DB::transaction(function()use($f){
            $drained=0;
            foreach(\Illuminate\Support\Facades\DB::table('jobs')->where('queue','bank_matching')->get(['id','payload']) as $job){
                $p=json_decode($job->payload,true);$command=$p['data']['command']??'';
                if(($p['displayName']??'')!==\App\Jobs\MatchBankAccount::class||!preg_match('/runId";s:36:"([a-f0-9-]{36})"/',$command,$m)){continue;}
                if(\App\Models\BankMatchingRun::whereKey($m[1])->whereIn('bank_account_id',$f['account_ids']??[])->whereIn('status',['completed','failed'])->exists()){$drained+=\Illuminate\Support\Facades\DB::table('jobs')->where('id',$job->id)->delete();}
            }
            \App\Models\BankAccount::whereIn('company_id',$f['company_ids'])->update(['is_active'=>false]);\App\Models\SapDataSource::whereIn('company_id',$f['company_ids'])->update(['is_active'=>false]);\App\Models\Company::whereIn('id',$f['company_ids'])->update(['is_active'=>false]);
            foreach($f['actor_ids'] as $id){\Illuminate\Support\Facades\DB::table('user_roles')->where('user_id',$id)->delete();\Illuminate\Support\Facades\DB::table('user_company_access')->where('user_id',$id)->update(['can_view'=>false,'can_approve'=>false]);\Illuminate\Support\Facades\DB::table('sessions')->where('user_id',$id)->delete();\App\Models\User::findOrFail($id)->update(['is_active'=>false]);}
            app(\App\Services\AuditTrailService::class)->append('qa','qa.v2_workload_retired','company',$f['company_ids'][0],$f['admin_id'],$f['company_ids'][0],after:['reason_code'=>'SYNTHETIC_IDENTITIES_RETIRED_HISTORY_RETAINED','counts'=>['companies'=>count($f['company_ids']),'actors'=>count($f['actor_ids']),'owned_completed_queue_deliveries_drained'=>$drained]]);
        });return true;
    }
    public function reactivate(array $f,string $password):bool {
        foreach($f['company_ids'] as $id){if(!str_starts_with(\App\Models\Company::findOrFail($id)->company_code,'QAF_')){throw new RuntimeException('Owned QA only');}}
        \Illuminate\Support\Facades\DB::transaction(function()use($f,$password){
            \App\Models\Company::whereIn('id',$f['company_ids'])->update(['is_active'=>true]);\App\Models\SapDataSource::whereIn('id',$f['source_ids'])->update(['is_active'=>true]);\App\Models\BankAccount::whereIn('id',$f['account_ids'])->update(['is_active'=>true]);
            foreach($f['actor_ids'] as $id){$u=\App\Models\User::findOrFail($id);$u->update(['is_active'=>true,'password'=>$password]);}
            $this->give(\App\Models\User::findOrFail($f['admin_id']),'system_admin');
            $reviewer=\App\Models\User::findOrFail($f['reviewer']['id']);$this->give($reviewer,'accounting_supervisor');$this->give($reviewer,'finance_supervisor');
            $this->give(\App\Models\User::findOrFail($f['approver']['id']),'finance_accounting_manager');
            foreach($f['users'] as $user){$this->give(\App\Models\User::findOrFail($user['id']),'finance_staff');}
            $this->give(\App\Models\User::findOrFail($f['users'][0]['id']),'accounting_staff');
            \Illuminate\Support\Facades\DB::table('user_company_access')->whereIn('user_id',$f['actor_ids'])->whereIn('company_id',$f['company_ids'])->update(['can_view'=>true]);
            \Illuminate\Support\Facades\DB::table('user_company_access')->where('user_id',$f['approver']['id'])->whereIn('company_id',$f['company_ids'])->update(['can_approve'=>true]);
            app(\App\Services\AuditTrailService::class)->append('qa','qa.v2_workload_retry','company',$f['company_ids'][0],$f['admin_id'],$f['company_ids'][0],after:['reason_code'=>'OWNED_SYNTHETIC_BENCHMARK_RETRY']);
        });return true;
    }
};
