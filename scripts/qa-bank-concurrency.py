"""Actual two-process bank approval race, using caller's isolated synthetic fixture only."""
import json,subprocess,tempfile,time
from pathlib import Path

def run_race(php,fixture,app,php_binary,out):
    a=fixture['actors'];tx=fixture['transactions'][1]['id']
    setup=php("config(['sap.local_currencies."+str(fixture['source_id'])+"'=>'IDR']);$admin=App\\Models\\User::findOrFail("+str(a['admin']['id'])+");$maker=App\\Models\\User::findOrFail("+str(a['maker']['id'])+");$reviewer=App\\Models\\User::findOrFail("+str(a['reviewer']['id'])+");$other=App\\Models\\User::factory()->create(['name'=>'QA concurrent approver']);Illuminate\\Support\\Facades\\DB::table('user_roles')->insert(['user_id'=>$other->id,'role_id'=>App\\Models\\Role::where('code','finance_accounting_manager')->value('id')]);app(App\\Services\\SecurityAdministration::class)->grantCompany($admin,$other->id,"+str(fixture['company_id'])+",true,true);$cases=[];$w=app(App\\Services\\Reconciliation\\ReconciliationWorkflow::class);foreach([1,2] as $n){$c=$w->createBank($maker,['kind'=>'matching','bank_account_id'=>"+str(fixture['account_id'])+",'sap_snapshot_id'=>'"+fixture['sap_snapshot_id']+"','cutoff'=>'2026-11-02','request_key'=>(string)Str::uuid(),'allocations'=>[['bank_transaction_id'=>'"+tx+"','gl_key'=>'3:0','amount'=>'300000']]]);$w->transition($maker,$c->id,'submit',1);$w->transition($reviewer,$c->id,'review',2);$cases[]=$c->id;}echo json_encode(['cases'=>$cases,'other_id'=>$other->id]);".replace('Str::uuid()','Illuminate\\Support\\Str::uuid()'))
    fixture['actors']['raceApprover']={'id':setup['other_id']}
    barrier=Path(tempfile.mkdtemp(prefix='faros-race-'));processes=[]
    bootstrap="<?php putenv('APP_ENV=testing');require 'vendor/autoload.php';$app=require 'bootstrap/app.php';$app->make(Illuminate\\Contracts\\Console\\Kernel::class)->bootstrap();if(config('database.connections.mysql.database')!=='faros_phase01_testing')exit(1);"
    bootstrap+="config(['sap.local_currencies."+str(fixture['source_id'])+"'=>'IDR']);"
    for i,actor in enumerate([a['approver']['id'],setup['other_id']]):
        code=bootstrap+"file_put_contents("+json.dumps(str(barrier/(str(i)+'.ready'))).replace('\\\\','/')+",'ready');$end=microtime(true)+10;while(!file_exists("+json.dumps(str(barrier/'go')).replace('\\\\','/')+")){if(microtime(true)>$end)exit(2);usleep(10000);}try{app(App\\Services\\Reconciliation\\ReconciliationWorkflow::class)->transition(App\\Models\\User::findOrFail("+str(actor)+"),'"+setup['cases'][i]+"','approve',3);echo json_encode(['status'=>'approved']);}catch(DomainException $e){echo json_encode(['status'=>'denied','code'=>preg_match('/^(BANK|RECON)_[A-Z0-9_]+$/D',$e->getMessage())?$e->getMessage():'REJECTED']);}catch(Throwable){echo json_encode(['status'=>'failed']);}"
        process=subprocess.Popen([php_binary],stdin=subprocess.PIPE,stdout=subprocess.PIPE,stderr=subprocess.PIPE,cwd=app,text=True,creationflags=subprocess.CREATE_NO_WINDOW);process.stdin.write(code);process.stdin.close();process.stdin=None;processes.append(process)
    try:
        end=time.monotonic()+10
        while not all((barrier/(str(i)+'.ready')).exists() for i in [0,1]):
            if time.monotonic()>end:raise RuntimeError('Race barrier not ready')
            time.sleep(.01)
        (barrier/'go').write_text('go')
        results=[]
        for process in processes:
            stdout,stderr=process.communicate(timeout=20)
            if process.returncode:raise RuntimeError('Race worker failed; no sensitive stderr emitted')
            results.append(json.loads(stdout))
        proof=php("echo json_encode(['amount'=>app(App\\Services\\Reconciliation\\BankReconciliation::class)->bankConsumed('"+tx+"'),'snapshots'=>App\\Models\\ReconciliationSnapshot::whereIn('reconciliation_case_id',"+json.dumps(setup['cases'])+")->count(),'statuses'=>App\\Models\\ReconciliationCase::whereIn('id',"+json.dumps(setup['cases'])+")->orderBy('id')->pluck('status')->all()]);")
        result={'workers':results,'proof':proof,'passed':sum(r['status']=='approved' for r in results)==1 and sum(r.get('code')=='BANK_CAPACITY_EXCEEDED' for r in results)==1 and proof['amount']=='300000.0000' and proof['snapshots']==1}
        (out/'concurrency-results.json').write_text(json.dumps(result,indent=2),encoding='utf8');return result
    finally:
        for process in processes:
            if process.poll() is None:process.terminate();process.wait(timeout=10)
