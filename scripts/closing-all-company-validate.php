<?php
/** Actual all-company local read/managed-display observation. No SAP HTTP or financial mutation. */
require __DIR__.'/../faros-app/vendor/autoload.php';
$app=require __DIR__.'/../faros-app/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
if (PHP_SAPI!=='cli' || !$app->environment('local') || count($argv)!==3 || !preg_match('/^\d{4}-(0[1-9]|1[0-2])$/D',$argv[2])) { exit(2); }
$actor=App\Models\User::findOrFail($argv[1]);
app(App\Services\AccessControl::class)->authorize($actor,'sap.connection.manage');
Illuminate\Support\Facades\Http::preventStrayRequests();
$dir=__DIR__.'/../docs/evidence/closing/2026-12-22/all-companies-01';
if (is_file($dir.'/actual-all-companies.json')) { exit(3); }
$service=app(App\Services\Closing\ClosingDisplay::class);
$date=Carbon\CarbonImmutable::parse($argv[2].'-01');
$tasks=[]; $companies=[]; $catalogs=[];
foreach (App\Models\Company::where('is_active',true)->orderBy('company_code')->get() as $company) {
    $sources=App\Models\SapDataSource::where('company_id',$company->id)->where('is_active',true)->where('environment','Production')->get();
    $companies[$company->id]=['company_id'=>$company->id,'company'=>$company->company_code,'source_count'=>$sources->count()];
    if ($sources->count()!==1) { $companies[$company->id]['issue']=$sources->isEmpty()?'SOURCE_MISSING':'SOURCE_AMBIGUOUS'; continue; }
    $source=$sources->first();
    $currency=app(App\Services\Closing\ClosingFactStore::class)->currency($source);
    $companies[$company->id]+= ['source_id'=>$source->id,'company_db'=>$source->company_db,'version'=>$source->version,'currency'=>$currency];
    foreach (['cash-flow','profit-loss'] as $tab) {
        $input=['tab'=>$tab,'start_month'=>$date->format('Y-m'),'end_month'=>$date->format('Y-m'),'start'=>$date->toDateString(),'end'=>$date->endOfMonth()->toDateString(),'company_ids'=>[$company->id],'currency'=>$currency??'','coa'=>[],'trend_mode'=>'consolidated','interval'=>'monthly'];
        $tasks[$source->id.':'.$tab]=['company'=>$company->company_code,'source_id'=>$source->id,'input'=>$input,'scope'=>['ids'=>[$company->id],'environment'=>'Production','source_id'=>$source->id],'status'=>'NEW'];
    }
}
$began=microtime(true);$changes=[];
do {
    foreach (array_keys($tasks) as $key) {
        if (in_array($tasks[$key]['status'],['READY','FAILED','WORKER_REQUIRED'],true)) { continue; }
        $task=&$tasks[$key]; $before=$task['status'];
        try { $result=$service->read($actor,$task['input'],$task['scope']); }
        catch (Throwable $e) { $result=['status'=>'FAILED','code'=>$e instanceof DomainException?$e->getMessage():get_class($e)]; }
        $task['status']=$result['status']; $task['progress']=$result['progress']??null;
        $signature=json_encode([$task['status'],$task['progress'],$result['code']??null]);
        if (($changes[$key]??null)!==$signature) {
            $changes[$key]=$signature;
            $event=['at'=>gmdate('c'),'source_id'=>$task['source_id'],'tab'=>$task['input']['tab'],'status'=>$task['status'],'progress'=>$task['progress'],'code'=>$result['code']??null];
            file_put_contents($dir.'/actual-progress.jsonl',json_encode($event).PHP_EOL,FILE_APPEND|LOCK_EX);echo json_encode($event).PHP_EOL;
        }
        if ($task['status']==='READY') {
            $report=$result['value'];
            $task['report']=array_intersect_key($report,array_flip(['cfReady','plReady','opening','netCash','closing','adjustment','cashReconciled','metrics','cf','issues','cfIssues','plIssues','unallocated','periods','series','matrix']));
            $task['source_provenance']=$report['sources'];
            if ($task['input']['tab']==='cash-flow') {
                $candidates=array_filter($report['catalog'],fn($a)=>$a['basis']==='closing' && $a['sign']!==null);
                if (!$candidates) { $candidates=array_filter($report['catalog'],fn($a)=>$a['basis']==='movement' && $a['sign']!==null); }
                $account=array_key_first($candidates);
                if ($account!==null) {
                    $trend=$task; $trend['status']='NEW'; unset($trend['report'],$trend['source_provenance']);
                    $trend['input']['tab']='coa-trend';$trend['input']['start_month']=$date->subMonthNoOverflow()->format('Y-m');$trend['input']['start']=$date->subMonthNoOverflow()->toDateString();$trend['input']['coa']=[$account];
                    $trend['sample_account']=['key'=>$account,'code'=>$candidates[$account]['code'],'basis'=>$candidates[$account]['basis']];
                    $tasks[$task['source_id'].':coa-trend']=$trend;
                }
            }
            $snapshot=['at'=>gmdate('c'),'company'=>$task['company'],'source_id'=>$task['source_id'],'input'=>$task['input'],'status'=>$task['status'],'report'=>$task['report'],'source_provenance'=>$task['source_provenance']];
            file_put_contents($dir.'/source-'.$task['source_id'].'-'.$task['input']['tab'].'-actual.json',json_encode($snapshot,JSON_PRETTY_PRINT|JSON_UNESCAPED_SLASHES),LOCK_EX);
        } elseif (isset($result['code'])) { $task['code']=$result['code']; }
        unset($task);
    }
    $pending=array_filter($tasks,fn($t)=>!in_array($t['status'],['READY','FAILED','WORKER_REQUIRED'],true));
    if ($pending && microtime(true)-$began<1800) { usleep(15000000); }
} while ($pending && microtime(true)-$began<1800);
$out=['at'=>gmdate('c'),'basis'=>'Actual authorized local report service and existing managed worker, SAP HTTP fenced for this observer; no authenticated HTTP browser/official SAP comparator or Finance approval','elapsed_seconds'=>round(microtime(true)-$began,3),'companies'=>array_values($companies),'tasks'=>array_values($tasks),'sap_http_from_observer'=>0,'official_sap_report_matched'=>false,'financial_approval'=>false];
$out['audit_id']=app(App\Services\AuditTrailService::class)->append('closing','closing.all_company_read_checked','closing_evidence',actorId:$actor->id,after:['checksum'=>hash('sha256',json_encode($out,JSON_THROW_ON_ERROR)),'status'=>$pending?'OBSERVATION_PENDING':'OBSERVATION_COMPLETE','counts'=>['companies'=>count($companies),'reports'=>count($tasks)]]);
$out['authenticated']=app(App\Services\AuditTrailService::class)->authenticate($out['audit_id']);
file_put_contents($dir.'/actual-all-companies.json',json_encode($out,JSON_PRETTY_PRINT|JSON_UNESCAPED_SLASHES),LOCK_EX);
echo json_encode(['complete'=>!$pending,'reports'=>count($tasks),'audit_id'=>$out['audit_id'],'authenticated'=>$out['authenticated']]).PHP_EOL;
