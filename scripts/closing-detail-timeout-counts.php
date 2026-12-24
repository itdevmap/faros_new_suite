<?php
/** Compare exact read-only metadata aggregates, never replace integrity checks. */
require __DIR__.'/../faros-app/vendor/autoload.php';$app=require __DIR__.'/../faros-app/bootstrap/app.php';$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
if(PHP_SAPI!=='cli'||!$app->environment('local')||count($argv)!==2){exit(2);}
$actor=App\Models\User::findOrFail($argv[1]);app(App\Services\AccessControl::class)->authorize($actor,'sap.connection.manage');Illuminate\Support\Facades\Http::preventStrayRequests();
$out=[];
foreach(App\Models\SapDataSource::where('environment','Production')->where('is_active',true)->orderBy('id')->get() as $s){
    app(App\Services\Closing\ClosingAccess::class)->authorize($actor,'cash-flow',[$s->company_id],true);
    $ids=Illuminate\Support\Facades\DB::table('sap_snapshots')->where('sap_data_source_id',$s->id)->where('period_start','<=','2026-11-30')->pluck('id')->all();
    $out[]=Illuminate\Support\Facades\DB::transaction(function()use($s,$ids){
        $d=Illuminate\Support\Facades\DB::class;$start=microtime(true);$all=$d::table('sap_snapshot_rows as r')->join('sap_snapshots as p','p.id','=','r.sap_snapshot_id')->where('p.sap_data_source_id',$s->id)->count();$old=$d::table('sap_snapshot_rows')->whereIn('sap_snapshot_id',$ids)->selectRaw('COUNT(*) AS rows_count, MAX(id) AS last_id')->first();$oldTime=microtime(true)-$start;
        $q=$d::table('sap_snapshot_rows as r')->join('sap_snapshots as p','p.id','=','r.sap_snapshot_id')->where('p.sap_data_source_id',$s->id)->groupBy('r.sap_snapshot_id')->selectRaw('r.sap_snapshot_id, COUNT(*) AS rows_count, MAX(r.id) AS last_id');
        $start=microtime(true);$groups=$q->get();$elapsed=microtime(true)-$start;$count=$max=0;
        foreach($groups as $g){if(in_array($g->sap_snapshot_id,$ids,true)){$count+=(int)$g->rows_count;$max=max($max,(int)$g->last_id);}}
        $explain=$d::select('EXPLAIN '.$q->toSql(),$q->getBindings());
        return ['company'=>$s->company_id,'source'=>$s->id,'old_seconds'=>round($oldTime,3),'grouped_seconds'=>round($elapsed,3),'all_rows_equal'=>$all===$groups->sum('rows_count'),'relevant_rows_equal'=>(int)$old->rows_count===$count,'last_id_equal'=>(int)$old->last_id===$max,'groups'=>$groups->count(),'rows'=>$all,'plan'=>$explain];
    });echo json_encode(end($out)).PHP_EOL;
}
$file=__DIR__.'/../docs/evidence/closing/2026-12-22/detail-01/metadata-count-benchmark.json';if(is_file($file)){exit(3);}file_put_contents($file,json_encode($out,JSON_PRETTY_PRINT|JSON_UNESCAPED_SLASHES),LOCK_EX);
