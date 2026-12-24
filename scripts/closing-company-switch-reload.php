<?php
/** Cooperative local-code reload after current jobs. No process kill, queue deletion or cache flush. */
require __DIR__.'/../faros-app/vendor/autoload.php';
$app = require __DIR__.'/../faros-app/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
if (PHP_SAPI !== 'cli' || ! $app->environment('local') || (count($argv) < 2 || count($argv) > 3) || config('database.connections.mysql.database') !== 'faros_phase01_local') { exit(2); }
$actor = App\Models\User::findOrFail($argv[1]);
app(App\Services\AccessControl::class)->authorize($actor, 'sap.connection.manage');
foreach (App\Models\Company::where('is_active',true)->pluck('id') as $id) { foreach (array_keys(App\Services\Closing\ClosingAccess::TABS) as $tab) { app(App\Services\Closing\ClosingAccess::class)->authorize($actor,$tab,[$id],true); } }
$label = $argv[2] ?? 'cooperative-sap-reload';
if (! preg_match('/^[a-z0-9-]+$/D', $label)) { exit(2); }
$file = __DIR__.'/../docs/evidence/closing/2026-12-23/company-switch-01/'.$label.'.json';
if (is_file($file)) { exit(3); }
$nonce = 'closing-balances-'.Illuminate\Support\Str::uuid(); $pending = []; $rows = [];
$supervisor = app(App\Services\ManagedWorkerSupervisor::class);
foreach (['display'] as $kind) {
    $runtime = $supervisor->runtime($kind); $path = $runtime->path();
    $worker = $runtime->worker(); $state = $supervisor->state($kind);
    $root = str_replace('\\','/',realpath(storage_path())); $parent = str_replace('\\','/',realpath(dirname($path)));
    if (! str_starts_with(strtolower($parent.'/'),strtolower($root.'/'))) { throw new DomainException('WORKER_RUNTIME_OUTSIDE_WORKSPACE_STORAGE'); }
    if (is_file($path.'.stop') || (!($worker['running']??false) && !($state['locked']??false))) { $rows[$kind] = ['status'=>'UNCHANGED_INACTIVE_OR_PREEXISTING_STOP']; continue; }
    $handle = @fopen($path.'.stop','x'); if (!$handle) { throw new DomainException('WORKER_STOP_FLAG_OWNERSHIP_UNPROVEN'); }
    fwrite($handle,$nonce); fclose($handle); $pending[$kind] = $path; $rows[$kind] = ['status'=>'COOPERATIVE_STOP_REQUESTED'];
}
$audit = app(App\Services\AuditTrailService::class)->append('closing','closing.worker_reload_requested','managed_worker',null,$actor->id,
    after:['status'=>'AFTER_CURRENT_JOB','reason_code'=>'CLOSING_DETAIL_PROJECTION_RELOAD','counts'=>['workers'=>count($pending),'forced_kills'=>0,'jobs_deleted'=>0]]);
$started = time();
while ($pending && time()-$started < 50) {
    foreach ($pending as $kind=>$path) {
        $lock = fopen($path.'.lock','c+'); $free = flock($lock,LOCK_EX|LOCK_NB); if($free)flock($lock,LOCK_UN); fclose($lock);
        $state = $supervisor->state($kind);
        if(!$free || ($state['locked']??false))continue;
        if(is_file($path.'.stop') && file_get_contents($path.'.stop') !== $nonce) { $rows[$kind]=['status'=>'OTHER_STOP_OWNER_RETAINED']; unset($pending[$kind]); continue; }
        $rows[$kind]=['status'=>'RESTART_REQUESTED','launcher'=>app(App\Services\ManagedWorkerLauncher::class)->ensure($kind)]; unset($pending[$kind]);
    }
    if($pending)usleep(250000);
}
foreach($pending as $kind=>$path)$rows[$kind]=['status'=>'WAITING_CURRENT_JOB','stop_flag_retained'=>true];
$out=['at'=>gmdate('c'),'audit_id'=>$audit,'authenticated'=>app(App\Services\AuditTrailService::class)->authenticate($audit),'forced_kills'=>0,'jobs_deleted'=>0,'cache_flush'=>false,'workers'=>$rows];
file_put_contents($file,json_encode($out,JSON_PRETTY_PRINT|JSON_UNESCAPED_SLASHES));
echo json_encode($out,JSON_PRETTY_PRINT|JSON_UNESCAPED_SLASHES);
