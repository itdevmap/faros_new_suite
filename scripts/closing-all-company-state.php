<?php
/** Scoped read-only runtime observation; no credentials, raw payloads or user identities. */
require __DIR__.'/../faros-app/vendor/autoload.php';
$app = require __DIR__.'/../faros-app/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
if (PHP_SAPI !== 'cli' || ! $app->environment('local') || count($argv) !== 3 || ! preg_match('/^[a-z0-9-]+$/D', $argv[2])) { exit(2); }
$actor = App\Models\User::findOrFail($argv[1]);
app(App\Services\AccessControl::class)->authorize($actor, 'sap.connection.manage');
$dir = __DIR__.'/../docs/evidence/closing/2026-12-22/all-companies-01';
if (! is_dir($dir)) { mkdir($dir, 0777, true); }
$file = $dir.'/'.$argv[2].'.json';
if (is_file($file)) { exit(3); }
$db = Illuminate\Support\Facades\DB::class;
$out = ['at' => gmdate('c'), 'free_bytes' => disk_free_space(storage_path()), 'runtime' => ['environment' => app()->environment(), 'async' => config('closing.async_display'), 'display_queue' => config('v2.display_queue'), 'integrity_cache' => config('closing.integrity_cache')]];
$out['companies'] = $db::table('companies')->orderBy('id')->get(['id','company_code','is_active'])->all();
$out['sources'] = $db::table('sap_data_sources')->orderBy('id')->get(['id','company_id','version','environment','company_db','is_active'])->all();
$out['automatic'] = $db::table('closing_automatic_sources')->get()->map(fn ($r) => array_intersect_key((array)$r, array_flip(['id','sap_data_source_id','company_id','source_version','environment','company_db','enabled','status','mode','updated_at','next_run_at','last_run_at','last_error_code'])))->all();
$out['runs'] = $db::table('sap_sync_runs')->orderByDesc('created_at')->limit(12)->get(['id','sap_data_source_id','status','coverage_mode','period_start','period_end','created_at','completed_at'])->all();
$out['snapshots'] = $db::table('sap_snapshots')->orderByDesc('captured_at')->limit(10)->get(['id','sap_data_source_id','period_start','period_end','captured_at'])->all();
$out['queue'] = $db::table('jobs')->selectRaw('queue, count(*) as jobs, min(created_at) as oldest, max(reserved_at) as latest_reserved')->groupBy('queue')->get()->all();
$out['display_jobs'] = $db::table('jobs')->where('queue', config('v2.display_queue', 'reconciliation_display'))->orderBy('id')->limit(12)->get(['id','created_at','reserved_at','attempts','payload'])->map(function ($r) {
    $p = json_decode($r->payload, true); $v = ['id'=>$r->id,'created_at'=>$r->created_at,'reserved_at'=>$r->reserved_at,'attempts'=>$r->attempts,'class'=>$p['displayName']??null];
    if (in_array($p['displayName']??null, [App\Jobs\WarmClosingDisplay::class,App\Jobs\PrepareClosingPublication::class],true)) {
        $job = unserialize($p['data']['command'], ['allowed_classes'=>[App\Jobs\WarmClosingDisplay::class,App\Jobs\PrepareClosingPublication::class]]);
        $v['input'] = array_intersect_key($job->input, array_flip(['tab','start','end','company_ids','currency']));
        $v['kind'] = $job->kind; $v['source_id'] = $job->scope['source_id']; $v['target'] = $job->filter['target']??null;
        if ($job instanceof App\Jobs\PrepareClosingPublication) { $v['publications']=array_map(fn($t)=>['source_id'=>$t['source']['id'],'cutoff'=>$t['cutoff'],'state'=>app(App\Services\Closing\ClosingPublicationPreparation::class)->state($t)['status']],$job->tasks()); }
        try { $v['current'] = hash_equals($job->version, app(App\Services\Closing\ClosingDisplay::class)->version(App\Models\User::findOrFail($job->actorId), $job->input, $job->scope, $job->kind, $job->filter)); }
        catch (Throwable $e) { $v['version_error'] = get_class($e); }
        $raw=Illuminate\Support\Facades\Cache::store('file')->get('faros:closing:display:'.$job->version.':progress');
        if(is_string($raw)){try{$v['progress']=json_decode(Illuminate\Support\Facades\Crypt::decryptString($raw),true);}catch(Throwable){}}
    }
    return $v;
})->all();
$out['events'] = App\Models\AuditEvent::where('module','closing')->orderByDesc('sequence')->limit(15)->get(['id','action','occurred_at','after_data'])->map(fn ($e) => ['id'=>$e->id,'action'=>$e->action,'at'=>$e->occurred_at->toIso8601String(),'data'=>array_intersect_key($e->after_data??[],array_flip(['status','reason_code','company_id','sap_data_source_id','count','version','snapshot_id']))])->all();
$out['failed_jobs'] = $db::table('failed_jobs')->orderByDesc('failed_at')->limit(8)->get(['id','queue','failed_at','exception'])->map(fn ($r)=>['id'=>$r->id,'queue'=>$r->queue,'at'=>$r->failed_at,'type'=>strtok($r->exception, ':')])->all();
$out['connections'] = array_values(array_map(fn ($r) => ['id'=>$r->Id,'db'=>$r->db,'command'=>$r->Command,'seconds'=>$r->Time,'state'=>$r->State], array_filter($db::select('SHOW PROCESSLIST'),fn ($r)=>str_starts_with($r->db??'', 'faros_phase01_'))));
file_put_contents($file,json_encode($out,JSON_PRETTY_PRINT|JSON_UNESCAPED_SLASHES), LOCK_EX);
echo json_encode(['at'=>$out['at'],'display_jobs'=>$out['display_jobs'],'display_events'=>array_values(array_filter($out['events'],fn ($e)=>str_starts_with($e['action'],'closing.display_')))],JSON_PRETTY_PRINT|JSON_UNESCAPED_SLASHES).PHP_EOL;
