<?php
/** Actual operating group detail and original journal checks for every ready Production source. */
require __DIR__.'/../faros-app/vendor/autoload.php';$app=require __DIR__.'/../faros-app/bootstrap/app.php';$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
if (PHP_SAPI!=='cli'||!$app->environment('local')||count($argv)!==2) { exit(2); }
$actor=App\Models\User::findOrFail($argv[1]);Illuminate\Support\Facades\Http::preventStrayRequests();
$dir=__DIR__.'/../docs/evidence/closing/2026-12-22/all-companies-01';if(is_file($dir.'/actual-details.json')) { exit(3); }
$tasks=[];
foreach (App\Models\SapDataSource::where('is_active',true)->where('environment','Production')->orderBy('id')->get() as $source) {
    $file=$dir.'/source-'.$source->id.'-cash-flow-actual.json';if(!is_file($file)) { throw new DomainException('WAIT_FOR_ALL_SOURCE_REPORTS'); }
    $r=json_decode(file_get_contents($file),true,flags:JSON_THROW_ON_ERROR);if(!$r['report']['cfReady']) { continue; }
    $tasks[$source->id.':detail']=['source_id'=>$source->id,'company_id'=>$source->company_id,'input'=>$r['input'],'scope'=>['ids'=>[$source->company_id],'environment'=>'Production','source_id'=>$source->id],'kind'=>'detail','filter'=>['target'=>'group:operating','page'=>1],'expected'=>$r['report']['cf']['operating'],'status'=>'NEW'];
}
$began=microtime(true);$last=[];
do {
    foreach (array_keys($tasks) as $key) {
        if(in_array($tasks[$key]['status'],['READY','FAILED','WORKER_REQUIRED'],true)) { continue; }
        $t=&$tasks[$key];$d=app(App\Services\Closing\ClosingDisplay::class)->read($actor,$t['input'],$t['scope'],$t['kind'],$t['filter']);$t['status']=$d['status'];
        if(($last[$key]??null)!==$t['status']) { $last[$key]=$t['status'];echo json_encode(['source_id'=>$t['source_id'],'kind'=>$t['kind'],'status'=>$t['status']]).PHP_EOL; }
        if($t['status']==='READY') {
            if($t['kind']==='detail') {
                $v=$d['value'];$t['result']=array_intersect_key($v,array_flip(['count','report_total','filtered_total','page_subtotal']));
                $t['total_matches']=App\Services\Closing\ClosingDecimal::cmp($t['expected'],$v['report_total'])===0 && App\Services\Closing\ClosingDecimal::cmp($v['report_total'],$v['filtered_total'])===0;
                if($v['rows']) { $row=$v['rows'][0];$next=$t;$next['kind']='journal';$next['filter']=['journal'=>$row['journal'],'journal_source'=>$t['source_id']];$next['status']='NEW';unset($next['result'],$next['total_matches']);$tasks[$t['source_id'].':journal']=$next; }
            } else { $t['result']=['rows'=>count($d['value']['rows']),'read_only'=>$d['value']['read_only']]; }
        } elseif(isset($d['code'])) { $t['code']=$d['code']; }
        unset($t);
    }
    $pending=array_filter($tasks,fn($t)=>!in_array($t['status'],['READY','FAILED','WORKER_REQUIRED'],true));if($pending&&microtime(true)-$began<900) { usleep(15000000); }
} while($pending&&microtime(true)-$began<900);
$out=['at'=>gmdate('c'),'elapsed_seconds'=>round(microtime(true)-$began,3),'tasks'=>array_values($tasks),'official_sap_report_matched'=>false,'sap_http_from_observer'=>0];
$out['audit_id']=app(App\Services\AuditTrailService::class)->append('closing','closing.all_company_detail_checked','closing_evidence',actorId:$actor->id,after:['checksum'=>hash('sha256',json_encode($out,JSON_THROW_ON_ERROR)),'status'=>$pending?'OBSERVATION_PENDING':'OBSERVATION_COMPLETE','counts'=>['details'=>count($tasks)]]);
$out['authenticated']=app(App\Services\AuditTrailService::class)->authenticate($out['audit_id']);file_put_contents($dir.'/actual-details.json',json_encode($out,JSON_PRETTY_PRINT|JSON_UNESCAPED_SLASHES),LOCK_EX);
