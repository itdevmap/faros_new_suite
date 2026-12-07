"""Two-process attribution race on explicitly isolated synthetic two-company evidence."""
import json,subprocess,tempfile,time
from pathlib import Path

def literal(value):return "'"+str(value).replace('\\','\\\\').replace("'","\\'")+"'"
def php_data(value):return 'json_decode('+literal(json.dumps(value))+',true,512,JSON_THROW_ON_ERROR)'

def run_race(php,fixture,app,php_binary,out):
    a=fixture['actors'];bank=fixture['bank_transaction_id']
    config={'sap.local_currencies':{str(fixture['source_id']):'IDR',str(fixture['holding_source_id']):'IDR'},'sap.holding_clearing_accounts':{str(fixture['source_id']):{str(fixture['holding_company_id']):'DUE_HOLDING'}}}
    base={'ap_snapshot_id':fixture['ap_snapshot_id'],'bank_transaction_id':bank,'invoice_key':'100','application_key':'ir:4:400:0','amount':'150000'}
    setup_code="config("+php_data(config)+");$admin=App\\Models\\User::findOrFail("+str(a['admin']['id'])+");$maker=App\\Models\\User::findOrFail("+str(a['maker']['id'])+");$reviewer=App\\Models\\User::findOrFail("+str(a['reviewer']['id'])+");$other=App\\Models\\User::factory()->create(['name'=>'QA concurrent holding approver']);Illuminate\\Support\\Facades\\DB::table('user_roles')->insert(['user_id'=>$other->id,'role_id'=>App\\Models\\Role::where('code','finance_accounting_manager')->value('id')]);foreach("+php_data(fixture['company_ids'])+" as $company)app(App\\Services\\SecurityAdministration::class)->grantCompany($admin,$other->id,$company,true,true);$w=app(App\\Services\\Reconciliation\\ReconciliationWorkflow::class);$cases=[];foreach([1,2] as $n){$input="+php_data(base)+";$input['request_key']=(string)Illuminate\\Support\\Str::uuid();$c=$w->createHolding($maker,$input);$w->transition($maker,$c->id,'submit',1);$w->transition($reviewer,$c->id,'review',2);$cases[]=$c->id;}echo json_encode(['cases'=>$cases,'other_id'=>$other->id]);"
    setup=php(setup_code);fixture['actors']['raceApprover']={'id':setup['other_id']}
    barrier=Path(tempfile.mkdtemp(prefix='faros-holding-race-'));processes=[]
    bootstrap="<?php putenv('APP_ENV=testing');require 'vendor/autoload.php';$app=require 'bootstrap/app.php';$app->make(Illuminate\\Contracts\\Console\\Kernel::class)->bootstrap();if(config('database.connections.mysql.database')!=='faros_phase01_testing')exit(1);config("+php_data(config)+");"
    for i,actor in enumerate([a['approver']['id'],setup['other_id']]):
        code=bootstrap+"file_put_contents("+literal(barrier/(str(i)+'.ready'))+",'ready');$end=microtime(true)+10;while(!file_exists("+literal(barrier/'go')+")){if(microtime(true)>$end)exit(2);usleep(10000);}try{app(App\\Services\\Reconciliation\\ReconciliationWorkflow::class)->transition(App\\Models\\User::findOrFail("+str(actor)+"),"+literal(setup['cases'][i])+",'approve',3);echo json_encode(['status'=>'approved']);}catch(DomainException $e){echo json_encode(['status'=>'denied','code'=>preg_match('/^(HOLDING|RECON)_[A-Z0-9_]+$/D',$e->getMessage())?$e->getMessage():'REJECTED']);}catch(Throwable){echo json_encode(['status'=>'failed']);}"
        process=subprocess.Popen([php_binary],stdin=subprocess.PIPE,stdout=subprocess.PIPE,stderr=subprocess.PIPE,cwd=app,text=True,creationflags=subprocess.CREATE_NO_WINDOW);process.stdin.write(code);process.stdin.close();process.stdin=None;processes.append(process)
    try:
        deadline=time.monotonic()+10
        while not all((barrier/(str(i)+'.ready')).exists() for i in [0,1]):
            if time.monotonic()>deadline:raise RuntimeError('Holding race barrier not ready')
            time.sleep(.01)
        (barrier/'go').write_text('go');results=[]
        for process in processes:
            stdout,stderr=process.communicate(timeout=25)
            if process.returncode:raise RuntimeError('Holding race worker failed; sensitive output withheld')
            results.append(json.loads(stdout))
        proof=php("$h=app(App\\Services\\Reconciliation\\HoldingReconciliation::class);echo json_encode(['bank_claimed'=>$h->bankClaimed("+literal(bank)+"),'clearing_claimed'=>$h->applicationClaimed("+str(fixture['source_id'])+",'100','ir:4:400:0'),'new_snapshots'=>App\\Models\\ReconciliationSnapshot::whereIn('reconciliation_case_id',"+php_data(setup['cases'])+")->count(),'statuses'=>App\\Models\\ReconciliationCase::whereIn('id',"+php_data(setup['cases'])+")->orderBy('id')->pluck('status')->all()]);")
        result={'workers':results,'proof':proof,'passed':sum(r['status']=='approved' for r in results)==1 and sum(r.get('code')=='HOLDING_ATTRIBUTION_CAPACITY' for r in results)==1 and proof['bank_claimed']=='300000.0000' and proof['clearing_claimed']=='300000.0000' and proof['new_snapshots']==1};(out/'concurrency-results.json').write_text(json.dumps(result,indent=2),encoding='utf8');return result
    finally:
        for process in processes:
            if process.poll() is None:process.terminate();process.wait(timeout=10)
