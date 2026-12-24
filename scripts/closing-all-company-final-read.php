<?php
/** Fresh all-company report reads and explicit available-source consolidation; no SAP HTTP. */
require __DIR__.'/../faros-app/vendor/autoload.php';
$app=require __DIR__.'/../faros-app/bootstrap/app.php';$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
if(PHP_SAPI!=='cli'||!$app->environment('local')||count($argv)!==2){exit(2);}
$actor=App\Models\User::findOrFail($argv[1]);Illuminate\Support\Facades\Http::preventStrayRequests();
$dir=__DIR__.'/../docs/evidence/closing/2026-12-22/all-companies-01';if(is_file($dir.'/fresh-reports.json')){exit(3);}
$tasks=[];$ids=[];$currencies=[];$missing=[];
foreach(App\Models\Company::where('is_active',true)->orderBy('id')->get() as $company){
    $sources=App\Models\SapDataSource::where('company_id',$company->id)->where('environment','Production')->where('is_active',true)->get();
    if($sources->count()!==1){$missing[]=['company'=>$company->company_code,'reason'=>$sources->isEmpty()?'SOURCE_MISSING':'SOURCE_AMBIGUOUS'];continue;}
    $s=$sources->first();$currency=app(App\Services\Closing\ClosingFactStore::class)->currency($s);$currencies[]=$currency;$ids[]=$company->id;
    foreach(['cash-flow','profit-loss'] as $tab){$tasks[$s->id.':'.$tab]=['company'=>$company->company_code,'company_db'=>$s->company_db,'source_id'=>$s->id,'scope'=>['ids'=>[$company->id],'environment'=>'Production','source_id'=>$s->id],'input'=>['tab'=>$tab,'start_month'=>'2026-11','end_month'=>'2026-11','start'=>'2026-11-01','end'=>'2026-11-30','company_ids'=>[$company->id],'currency'=>$currency,'coa'=>[],'trend_mode'=>'consolidated','interval'=>'monthly'],'status'=>'NEW'];}
}
if($ids&&count(array_unique($currencies))===1){$t=reset($tasks);$t['company']='AVAILABLE_SOURCES_ONLY';$t['company_db']=null;$t['source_id']=null;$t['scope']=['ids'=>$ids,'environment'=>'Production','source_id'=>null];$t['input']['company_ids']=$ids;$tasks['available-consolidated']=$t;}
$start=microtime(true);$last=[];
do{
    foreach($tasks as $key=>&$t){
        if(in_array($t['status'],['READY','FAILED','WORKER_REQUIRED'],true)){continue;}
        $d=app(App\Services\Closing\ClosingDisplay::class)->read($actor,$t['input'],$t['scope']);$t['status']=$d['status'];
        if(($last[$key]??null)!==$t['status']){$last[$key]=$t['status'];echo json_encode(['task'=>$key,'status'=>$t['status'],'code'=>$d['code']??null]).PHP_EOL;}
        if($t['status']==='READY'){$t['report']=array_intersect_key($d['value'],array_flip(['opening','netCash','closing','adjustment','cf','pl','plReady','cfReady','cashReconciled','issues','cfIssues','plIssues','metrics']));$t['at']=gmdate('c');}elseif(isset($d['code'])){$t['code']=$d['code'];}
    }unset($t);
    $pending=array_filter($tasks,fn($t)=>!in_array($t['status'],['READY','FAILED','WORKER_REQUIRED'],true));if($pending&&microtime(true)-$start<900){usleep(15000000);}
}while($pending&&microtime(true)-$start<900);
$sum=['opening'=>'0.0000','netCash'=>'0.0000','closing'=>'0.0000'];$sumReady=true;
foreach($tasks as $key=>$t){if($key==='available-consolidated'||$t['input']['tab']!=='cash-flow'){continue;}if(!($t['report']['cfReady']??false)){$sumReady=false;continue;}foreach($sum as $f=>$v){$sum[$f]=App\Services\Closing\ClosingDecimal::add($v,$t['report'][$f]);}}
$same=$sumReady&&isset($tasks['available-consolidated']['report'])&&($tasks['available-consolidated']['report']['cfReady']??false);
foreach($sum as $f=>$v){$same=$same&&App\Services\Closing\ClosingDecimal::cmp($v,$tasks['available-consolidated']['report'][$f]??'0')===0;}
$out=['at'=>gmdate('c'),'elapsed_seconds'=>round(microtime(true)-$start,3),'tasks'=>$tasks,'excluded_missing_companies'=>$missing,'available_sum'=>$sum,'available_consolidation_equals_individual_sum'=>$same,'intercompany_elimination_claimed'=>false,'official_sap_report_matched'=>false,'financial_approval'=>false,'sap_http_from_observer'=>0];
$out['audit_id']=app(App\Services\AuditTrailService::class)->append('closing','closing.all_company_final_read','closing_evidence',actorId:$actor->id,after:['checksum'=>hash('sha256',json_encode($out,JSON_THROW_ON_ERROR)),'status'=>$pending?'OBSERVATION_PENDING':'OBSERVATION_COMPLETE','counts'=>['reports'=>count($tasks)]]);$out['authenticated']=app(App\Services\AuditTrailService::class)->authenticate($out['audit_id']);
file_put_contents($dir.'/fresh-reports.json',json_encode($out,JSON_PRETTY_PRINT|JSON_UNESCAPED_SLASHES),LOCK_EX);echo json_encode(['complete'=>!$pending,'consolidation_equals_sum'=>$same,'authenticated'=>$out['authenticated']]).PHP_EOL;
