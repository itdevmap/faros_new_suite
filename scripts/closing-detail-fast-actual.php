<?php
/** All available-company actual CF item -> search/page -> original journal verification. */
require __DIR__.'/../faros-app/vendor/autoload.php';$app=require __DIR__.'/../faros-app/bootstrap/app.php';$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
if(PHP_SAPI!=='cli'||!$app->environment('local')||count($argv)!==4){exit(2);}
$actor=App\Models\User::findOrFail($argv[1]);Illuminate\Support\Facades\Http::preventStrayRequests();
$dir=__DIR__.'/../docs/evidence/closing/2026-12-23/detail-fast-01';if(is_file($dir.'/actual.json')){exit(3);}
$tasks=[];$missing=[];$private=[];
foreach(App\Models\Company::where('is_active',true)->orderBy('id')->get() as $c){
    $ss=App\Models\SapDataSource::where('company_id',$c->id)->where('environment','Production')->where('is_active',true)->get();
    if($ss->count()!==1){$missing[]=['company'=>$c->company_code,'code'=>$ss->isEmpty()?'SOURCE_MISSING':'SOURCE_AMBIGUOUS'];continue;}
    $s=$ss->first();$currency=app(App\Services\Closing\ClosingFactStore::class)->currency($s);
    $tasks[$s->id.':report']=['company'=>$c->company_code,'source_id'=>$s->id,'kind'=>'report','status'=>'NEW','input'=>['tab'=>'cash-flow','start_month'=>'2026-11','end_month'=>'2026-11','start'=>'2026-11-01','end'=>'2026-11-30','company_ids'=>[$c->id],'currency'=>$currency,'coa'=>[],'trend_mode'=>'consolidated','interval'=>'monthly'],'scope'=>['ids'=>[$c->id],'source_id'=>null,'environment'=>'Production'],'filter'=>[]];
}
$last=[];$start=microtime(true);$codeHash=hash_file('sha256',app_path('Services/Closing/ClosingReadGeneration.php'));
do{
    if(!hash_equals($codeHash,hash_file('sha256',app_path('Services/Closing/ClosingReadGeneration.php')))){throw new DomainException('OBSERVER_CODE_CHANGED');}
    foreach(array_keys($tasks) as $key){
        if(in_array($tasks[$key]['status'],['READY','FAILED','WORKER_REQUIRED'],true)){continue;}
        $t=&$tasks[$key];$readStarted=microtime(true);$d=app(App\Services\Closing\ClosingDisplay::class)->read($actor,$t['input'],$t['scope'],$t['kind'],$t['filter']);$t['status']=$d['status'];$t['last_read_seconds']=round(microtime(true)-$readStarted,3);
        if(($last[$key]??null)!==$t['status']){$last[$key]=$t['status'];$event=['at'=>gmdate('c'),'task'=>$key,'status'=>$t['status'],'code'=>$d['code']??null];file_put_contents($dir.'/actual-progress.jsonl',json_encode($event).PHP_EOL,FILE_APPEND|LOCK_EX);echo json_encode($event).PHP_EOL;}
        if($t['status']==='READY'){
            $t['at']=gmdate('c');$v=$d['value'];
            if($t['kind']==='report'){
                $t['result']=array_intersect_key($v,array_flip(['cfReady','cashReconciled','opening','netCash','closing','issues']));
                if(!$v['cfReady']){throw new DomainException('CASH_FLOW_NOT_AVAILABLE');}
                $chosen=null;
                foreach($v['cfItems'] as $items){foreach($items as $id=>$item){
                    if(App\Services\Closing\ClosingDecimal::cmp($item['amount'],'0')===0){continue;}
                    if($chosen===null){$chosen=['target'=>'item:'.$id,'amount'=>$item['amount']];}
                    if((string)$t['source_id']===$argv[2]&&'item:'.$id===$argv[3]){$chosen=['target'=>'item:'.$id,'amount'=>$item['amount']];break 2;}
                }}
                if(!$chosen){throw new DomainException('NO_ACTUAL_ITEM_AVAILABLE');}
                if((string)$t['source_id']===$argv[2]&&$chosen['target']!==$argv[3]){throw new DomainException('REPORTED_ITEM_NOT_AVAILABLE');}
                $next=$t;$next['kind']='detail';$next['status']='NEW';$next['filter']=['target'=>$chosen['target'],'page'=>1];$next['expected']=$chosen['amount'];unset($next['result']);$tasks[$t['source_id'].':detail']=$next;
            }elseif($t['kind']==='detail'){
                $t['result']=array_intersect_key($v,array_flip(['count','page','pages','report_total','filtered_total','page_subtotal']));
                $t['report_total_matches']=App\Services\Closing\ClosingDecimal::cmp($v['report_total'],$t['expected'])===0;
                if(!isset($t['variant'])){
                    $t['filtered_matches_report']=App\Services\Closing\ClosingDecimal::cmp($v['filtered_total'],$t['expected'])===0;
                    $p='closing-detail-fast/source-'.$t['source_id'].'-actual-detail.json';Illuminate\Support\Facades\Storage::disk('local')->put($p,json_encode($v,JSON_THROW_ON_ERROR));$private[$t['source_id']]=$p;
                    $next=$t;$next['status']='NEW';$next['variant']='empty-search';$next['filter']['q']='closing-nonexistent-'.Illuminate\Support\Str::uuid();unset($next['result']);$tasks[$t['source_id'].':search']=$next;
                    if($v['pages']>1){$next=$t;$next['status']='NEW';$next['variant']='page2';$next['filter']['page']=2;unset($next['result']);$tasks[$t['source_id'].':page2']=$next;}
                    if($v['rows']){$next=$t;$next['kind']='journal';$next['status']='NEW';$next['filter']=['journal'=>$v['rows'][0]['journal'],'journal_source'=>$t['source_id']];unset($next['result']);$tasks[$t['source_id'].':journal']=$next;}
                }elseif($t['variant']==='empty-search'){$t['empty_search_verified']=$v['count']===0&&$v['rows']===[]&&App\Services\Closing\ClosingDecimal::cmp($v['filtered_total'],'0')===0;}
                else{$t['page2_verified']=$v['page']===2&&count($v['rows'])>0;}
            }else{$t['result']=['rows'=>count($v['rows']),'read_only'=>$v['read_only']];}
        }elseif(isset($d['code'])){$t['code']=$d['code'];}
        unset($t);
    }
    $pending=array_filter($tasks,fn($t)=>!in_array($t['status'],['READY','FAILED','WORKER_REQUIRED'],true));if($pending&&microtime(true)-$start<1800){usleep(15000000);}
}while($pending&&microtime(true)-$start<1800);
$out=['at'=>gmdate('c'),'elapsed_seconds'=>round(microtime(true)-$start,3),'tasks'=>array_values($tasks),'missing'=>$missing,'private_detail_bodies'=>$private,'sap_http_from_observer'=>0,'official_sap_report_matched'=>false,'financial_approval'=>false];
$out['audit_id']=app(App\Services\AuditTrailService::class)->append('closing','closing.detail_fast_actual_checked','closing_evidence',actorId:$actor->id,after:['checksum'=>hash('sha256',json_encode($out,JSON_THROW_ON_ERROR)),'status'=>$pending?'OBSERVATION_PENDING':'OBSERVATION_COMPLETE','counts'=>['tasks'=>count($tasks)]]);$out['authenticated']=app(App\Services\AuditTrailService::class)->authenticate($out['audit_id']);
file_put_contents($dir.'/actual.json',json_encode($out,JSON_PRETTY_PRINT|JSON_UNESCAPED_SLASHES),LOCK_EX);echo json_encode(['complete'=>!$pending,'authenticated'=>$out['authenticated']]).PHP_EOL;
