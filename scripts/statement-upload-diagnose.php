<?php
require __DIR__.'/../faros-app/vendor/autoload.php';
$app = require __DIR__.'/../faros-app/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
if (PHP_SAPI !== 'cli' || !$app->environment('local') || config('database.connections.mysql.database') !== 'faros_phase01_local') exit(2);
Illuminate\Support\Facades\Http::preventStrayRequests();
Illuminate\Support\Facades\DB::statement('SET SESSION TRANSACTION READ ONLY');
$actor = App\Models\User::findOrFail(4);
$access = app(App\Services\AccessControl::class);
$out = ['at_wib'=>now('Asia/Jakarta')->toIso8601String(), 'actor_id'=>$actor->id, 'view_companies'=>$access->companyIds($actor,'bank.statement.view'), 'upload_companies'=>$access->companyIds($actor,'bank.statement.upload'), 'accounts'=>[],'recent_contexts'=>[], 'session_encrypted'=>config('session.encrypt')];
foreach(App\Models\BankAccount::orderBy('id')->get(['id','company_id','sap_data_source_id','environment','bank_code','is_active']) as $a) $out['accounts'][]=$a->toArray();
foreach(Illuminate\Support\Facades\DB::table('sessions')->whereNotNull('user_id')->orderByDesc('last_activity')->limit(5)->get(['payload','last_activity','user_id']) as $s) {
 $raw=base64_decode($s->payload);
 if(config('session.encrypt'))$raw=app('encrypter')->decrypt($raw);
 $data=config('session.serialization')==='json'?json_decode($raw,true):@unserialize($raw,['allowed_classes'=>false]);
 $user=App\Models\User::findOrFail($s->user_id);
 $context=data_get($data,App\Services\GlobalSourceContext::KEY);
 $out['recent_contexts'][]=['user_id'=>$s->user_id,'last_activity_wib'=>Carbon\Carbon::createFromTimestamp($s->last_activity)->setTimezone('Asia/Jakarta')->toIso8601String(),'context'=>is_array($context)?array_intersect_key($context,array_flip(['mode','company_id','source_id','environment'])):null,'upload_companies'=>$access->companyIds($user,'bank.statement.upload')];
}
$out['protected_hashes']=[];
foreach(['bank_accounts','user_company_access','user_roles','role_permissions'] as $table){$rows=Illuminate\Support\Facades\DB::table($table)->get()->map(fn($r)=>(array)$r)->all();usort($rows,fn($a,$b)=>strcmp(json_encode($a),json_encode($b)));$out['protected_hashes'][$table]=hash('sha256',json_encode($rows,JSON_THROW_ON_ERROR));}
$out['latest_map_access_events']=[];
foreach(App\Models\AuditEvent::where('action','company.access_changed')->where('company_id',4)->where('entity_id',(string)$actor->id)->orderByDesc('sequence')->limit(3)->get() as $event)$out['latest_map_access_events'][]=['id'=>$event->id,'actor_id'=>$event->actor_id,'company_id'=>$event->company_id,'before'=>$event->before_data,'after'=>$event->after_data,'at'=>$event->occurred_at,'authenticated'=>app(App\Services\AuditTrailService::class)->authenticate($event->id)];
Illuminate\Support\Facades\Http::assertNothingSent();
$dir=__DIR__.'/../docs/evidence/statement-upload-accounts/2026-12-14';
if(!is_dir($dir))mkdir($dir,0777,true);
file_put_contents($dir.'/'.(($argv[1]??'')==='current'?'diagnosis-current.json':'diagnosis.json'),json_encode($out,JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR));
echo json_encode($out,JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR).PHP_EOL;
