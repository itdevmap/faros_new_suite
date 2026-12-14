<?php
// Isolated synthetic UI states, all transitions through the existing workflow.
if (PHP_SAPI !== 'cli' || !app()->environment('testing')) { throw new RuntimeException('TESTING_ONLY'); }
App\Services\TestDatabaseGuard::assertSafe(app()->environment(), config('database.connections.mysql'), app()->configurationIsCached());
return new class {
    public function seed(string $password): array
    {
        Illuminate\Support\Facades\Queue::fake();
        Illuminate\Support\Facades\Http::preventStrayRequests();
        app(App\Services\SecurityCatalog::class)->install();
        config(['parsing.auto_submit_on_valid' => true]);
        $users=[];
        foreach (['admin'=>['system_admin','QA Administrator'],'maker'=>['finance_staff','QA Finance Maker'],'reviewer'=>['accounting_supervisor','QA Accounting Reviewer'],'approver'=>['finance_accounting_manager','QA Finance Approver']] as $key=>[$role,$name]) {
            $u=App\Models\User::factory()->create(['name'=>$name,'password'=>$password]);
            Illuminate\Support\Facades\DB::table('user_roles')->insert(['user_id'=>$u->id,'role_id'=>App\Models\Role::where('code',$role)->value('id')]);$users[$key]=$u;
        }
        $company=app(App\Services\SecurityAdministration::class)->company($users['admin'],['company_code'=>'QAF_STATUS_'.strtoupper(bin2hex(random_bytes(4))),'company_name'=>'Synthetic review and approval UI']);
        foreach (['maker','reviewer','approver'] as $key) { app(App\Services\SecurityAdministration::class)->grantCompany($users['admin'],$users[$key]->id,$company->id,true,$key==='approver'); }
        app()->instance(App\Services\Intake\MalwareScanner::class,new class extends App\Services\Intake\MalwareScanner {public function scan(string $path): string{return 'clean';}});
        $documents=[];$accounts=[];
        $checkpoint=function() use (&$documents,&$accounts,$users,$company) {
            $fixture=['admin_id'=>$users['admin']->id,'actor_ids'=>array_map(fn($u)=>$u->id,array_values($users)),'company_ids'=>[$company->id],'source_ids'=>[],'account_ids'=>$accounts,'documents'=>$documents,'user'=>['id'=>$users['maker']->id,'email'=>$users['maker']->email]];
            file_put_contents(__DIR__.'/../docs/evidence/statement-workflow-ui/2026-12-12/fixture-checkpoint.json',json_encode($fixture,JSON_THROW_ON_ERROR),LOCK_EX);
            return $fixture;
        };
        $checkpoint();
        foreach (['submitted','reviewed','approved','changes_requested','draft'] as $state) {
            config(['parsing.auto_submit_on_valid'=>$state!=='draft']);
            $account=app(App\Services\Intake\StatementIntake::class)->account($users['admin'],['company_id'=>$company->id,'environment'=>'Testing','bank_code'=>'QA_'.strtoupper(substr($state,0,14)),'account_number'=>'QA00001234','currency_code'=>'IDR']);$accounts[]=$account->id;
            $checkpoint();
            $i=app(App\Services\Intake\StatementIntake::class)->upload($users['maker'],$account->id,resource_path('fixtures/parsing/statement-valid.csv'),'synthetic-'.$state.'.csv');
            app(App\Services\Intake\StatementIntake::class)->scan($i->id);
            $r=app(App\Services\Parsing\StatementParsing::class)->request($users['maker'],$i->id,['request_key'=>(string)Illuminate\Support\Str::uuid()]);app(App\Services\Parsing\StatementParsing::class)->execute($r->id);
            app(App\Services\Parsing\StatementAutoSubmit::class)->attempt($r->id);
            $s=App\Models\BankStatement::where('statement_parse_run_id',$r->id)->sole();
            if (in_array($state,['reviewed','approved'],true)) {app(App\Services\Parsing\StatementWorkflow::class)->review($users['reviewer'],$s->id,$s->version);$s->refresh();}
            if ($state==='approved') {app(App\Services\Parsing\StatementWorkflow::class)->approve($users['approver'],$s->id,$s->version);$s->refresh();}
            if ($state==='changes_requested') {app(App\Services\Parsing\StatementWorkflow::class)->returnToMaker($users['reviewer'],$s->id,$s->version);$s->refresh();}
            if($s->status!==$state){throw new RuntimeException('FIXTURE_STATE_MISMATCH');}
            $documents[$state]=['import_id'=>$i->id,'statement_id'=>$s->id,'state'=>$s->status];
            $checkpoint();
        }
        return ['admin_id'=>$users['admin']->id,'actor_ids'=>array_map(fn($u)=>$u->id,array_values($users)),'company_ids'=>[$company->id],'source_ids'=>[],'account_ids'=>$accounts,'documents'=>$documents,'user'=>['id'=>$users['maker']->id,'email'=>$users['maker']->email]];
    }
};
