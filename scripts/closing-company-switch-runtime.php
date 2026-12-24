<?php
/** Lightweight read-only queue state, no expensive display version calculations. */
require __DIR__.'/../faros-app/vendor/autoload.php';$app=require __DIR__.'/../faros-app/bootstrap/app.php';$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
if(PHP_SAPI!=='cli'||!$app->environment('local')||count($argv)!==3||!preg_match('/^[a-z0-9-]+$/D',$argv[2])){exit(2);}
$actor=App\Models\User::findOrFail($argv[1]);app(App\Services\AccessControl::class)->authorize($actor,'sap.connection.manage');
$jobs=[];foreach(Illuminate\Support\Facades\DB::table('jobs')->where('queue',config('v2.display_queue','reconciliation_display'))->orderBy('id')->get() as $r){
    $p=json_decode($r->payload,true);$v=['id'=>$r->id,'class'=>$p['displayName']??null,'reserved_at'=>$r->reserved_at,'created_at'=>$r->created_at,'attempts'=>$r->attempts];
    if(in_array($v['class'],[App\Jobs\WarmClosingDisplay::class,App\Jobs\PrepareClosingPublication::class],true)){$j=unserialize($p['data']['command'],['allowed_classes'=>[App\Jobs\WarmClosingDisplay::class,App\Jobs\PrepareClosingPublication::class]]);$v+=['company_ids'=>$j->input['company_ids']??null,'kind'=>$j->kind,'target'=>$j->filter['target']??null];if($j instanceof App\Jobs\PrepareClosingPublication){$v['task_states']=array_map(fn($t)=>app(App\Services\Closing\ClosingPublicationPreparation::class)->state($t)['status'],$j->tasks());}}
    if(isset($j)&&in_array($v['class'],[App\Jobs\WarmClosingDisplay::class,App\Jobs\PrepareClosingPublication::class],true)){
        $raw=Illuminate\Support\Facades\Cache::store('file')->get('faros:closing:display:'.$j->version.':progress');
        if(is_string($raw)){try{$v['progress']=json_decode(Illuminate\Support\Facades\Crypt::decryptString($raw),true);}catch(Throwable){}}
    }
    unset($j);$jobs[]=$v;
}
$out=['at'=>gmdate('c'),'display_jobs'=>$jobs,'events'=>App\Models\AuditEvent::where('module','closing')->orderByDesc('sequence')->limit(12)->get()->map(fn($r)=>['at'=>$r->occurred_at->toIso8601String(),'action'=>$r->action,'data'=>array_intersect_key($r->after_data??[],array_flip(['status','reason_code','source_id']))])->all(),'connections'=>array_values(array_map(fn($r)=>['db'=>$r->db,'command'=>$r->Command,'seconds'=>$r->Time,'state'=>$r->State],array_filter(Illuminate\Support\Facades\DB::select('SHOW PROCESSLIST'),fn($r)=>str_starts_with($r->db??'','faros_phase01_'))))];
$file=__DIR__.'/../docs/evidence/closing/2026-12-23/company-switch-01/'.$argv[2].'.json';if(is_file($file)){exit(3);}file_put_contents($file,json_encode($out,JSON_PRETTY_PRINT|JSON_UNESCAPED_SLASHES),LOCK_EX);echo json_encode($out,JSON_PRETTY_PRINT|JSON_UNESCAPED_SLASHES).PHP_EOL;
