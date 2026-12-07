"""Two-process attribution race on explicitly isolated synthetic two-company evidence."""
import json,subprocess,tempfile,time
from pathlib import Path

def literal(value):return "'"+str(value).replace('\\','\\\\').replace("'","\\'")+"'"
def php_data(value):return 'json_decode('+literal(json.dumps(value))+',true,512,JSON_THROW_ON_ERROR)'


def run_race(php,fixture,app,php_binary,out):
    import datetime
    a=fixture['actors'];config={'sap.local_currencies':{str(fixture['source_id']):'IDR',str(fixture['peer_source_id']):'IDR'}}
    base={'bank_account_id':fixture['account_id'],'target_account_id':fixture['peer_account_id'],'cutoff':fixture['cutoff'],'expected_date':(datetime.date.fromisoformat(fixture['week_start'])+datetime.timedelta(days=2)).isoformat(),'amount':'200000','reason':'SYNTHETIC CONCURRENT FUNDING'}
    setup_code="config("+php_data(config)+");$admin=App\\Models\\User::findOrFail("+str(a['admin']['id'])+");$maker=App\\Models\\User::findOrFail("+str(a['maker']['id'])+");$reviewer=App\\Models\\User::findOrFail("+str(a['reviewer']['id'])+");$other=App\\Models\\User::factory()->create(['name'=>'QA concurrent WC approver']);Illuminate\\Support\\Facades\\DB::table('user_roles')->insert(['user_id'=>$other->id,'role_id'=>App\\Models\\Role::where('code','finance_accounting_manager')->value('id')]);foreach("+php_data(fixture['company_ids'])+" as $company)app(App\\Services\\SecurityAdministration::class)->grantCompany($admin,$other->id,$company,true,true);$w=app(App\\Services\\WorkingCapital\\CashWorkflowService::class);$cases=[];foreach([1,2] as $n){$input="+php_data(base)+";$input['request_key']=(string)Illuminate\\Support\\Str::uuid();$c=$w->create($maker,'funding',$input);$w->transition($maker,$c->id,'submit',1);$w->transition($reviewer,$c->id,'review',2);$cases[]=$c->id;}echo json_encode(['cases'=>$cases,'other_id'=>$other->id]);"
    setup=php(setup_code);fixture['actors']['raceApprover']={'id':setup['other_id']}
    barrier=Path(tempfile.mkdtemp(prefix='faros-cash-race-'));processes=[]
    bootstrap="<?php putenv('APP_ENV=testing');require 'vendor/autoload.php';$app=require 'bootstrap/app.php';$app->make(Illuminate\\Contracts\\Console\\Kernel::class)->bootstrap();if(config('database.connections.mysql.database')!=='faros_phase01_testing')exit(1);config("+php_data(config)+");"
    for i,actor in enumerate([a['approver']['id'],setup['other_id']]):
        code=bootstrap+"file_put_contents("+literal(barrier/(str(i)+'.ready'))+",'ready');$end=microtime(true)+10;while(!file_exists("+literal(barrier/'go')+")){if(microtime(true)>$end)exit(2);usleep(10000);}try{app(App\\Services\\WorkingCapital\\CashWorkflowService::class)->transition(App\\Models\\User::findOrFail("+str(actor)+"),"+literal(setup['cases'][i])+",'approve',3);echo json_encode(['status'=>'approved']);}catch(DomainException $e){echo json_encode(['status'=>'denied','code'=>preg_match('/^CASH_[A-Z0-9_]+$/D',$e->getMessage())?$e->getMessage():'REJECTED']);}catch(Throwable){echo json_encode(['status'=>'failed']);}"
        process=subprocess.Popen([php_binary],stdin=subprocess.PIPE,stdout=subprocess.PIPE,stderr=subprocess.PIPE,cwd=app,text=True,creationflags=subprocess.CREATE_NO_WINDOW);process.stdin.write(code);process.stdin.close();process.stdin=None;processes.append(process)
    try:
        deadline=time.monotonic()+10
        while not all((barrier/(str(i)+'.ready')).exists() for i in [0,1]):
            if time.monotonic()>deadline:raise RuntimeError('WC race barrier not ready')
            time.sleep(.01)
        (barrier/'go').write_text('go');results=[]
        for process in processes:
            stdout,stderr=process.communicate(timeout=40)
            if process.returncode:raise RuntimeError('WC race worker failed; sensitive output withheld')
            results.append(json.loads(stdout))
        proof=php("$sum='0.0000';foreach(App\\Models\\CashSnapshot::where('kind','funding')->where('bank_account_id',"+str(fixture['account_id'])+")->get() as $s){app(App\\Services\\WorkingCapital\\CashEvidence::class)->snapshot($s);$sum=App\\Support\\Decimal::add($sum,$s->payload['input']['data']['amount']);}echo json_encode(['total_proposed'=>$sum,'new_snapshots'=>App\\Models\\CashSnapshot::whereIn('cash_workflow_id',"+php_data(setup['cases'])+")->count(),'statuses'=>App\\Models\\CashWorkflow::whereIn('id',"+php_data(setup['cases'])+")->orderBy('id')->pluck('status')->all()]);")
        result={'workers':results,'proof':proof,'passed':sum(r['status']=='approved' for r in results)==1 and sum(r.get('code')=='CASH_FUNDING_CAPACITY_EXCEEDED' for r in results)==1 and proof['total_proposed']=='500000.0000' and proof['new_snapshots']==1};(out/'concurrency-results.json').write_text(json.dumps(result,indent=2),encoding='utf8')
        parameters={'company_ids':fixture['company_ids'],'environment':'Testing','currency':'IDR','cutoff':fixture['cutoff'],'as_of':fixture['as_of'],'weeks':2,'bank_account_id':None,'include_provisional':False}
        benchmark=php("config("+php_data(config)+");$svc=app(App\\Services\\WorkingCapital\\CashReportService::class);$d=$svc->parameters(App\\Models\\User::findOrFail("+str(a['maker']['id'])+"),"+php_data(parameters)+");Illuminate\\Support\\Facades\\DB::enableQueryLog();$start=microtime(true);$r=$svc->calculate($d);$elapsed=(microtime(true)-$start)*1000;$count=count(Illuminate\\Support\\Facades\\DB::getQueryLog());Illuminate\\Support\\Facades\\DB::disableQueryLog();Illuminate\\Support\\Facades\\DB::flushQueryLog();echo json_encode(['scope'=>'Actual local MySQL, private synthetic evidence; not live SAP/load certification','companies'=>count($d['company_ids']),'report_rows'=>count($r['rows']),'elapsed_ms'=>round($elapsed,2),'queries'=>$count]);")
        (out/'report-benchmark.json').write_text(json.dumps(benchmark,indent=2),encoding='utf8');return result
    finally:
        for process in processes:
            if process.poll() is None:process.terminate();process.wait(timeout=10)
