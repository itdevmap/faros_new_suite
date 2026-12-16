<?php
require __DIR__.'/../faros-app/vendor/autoload.php';
$app=require __DIR__.'/../faros-app/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
if(PHP_SAPI!=='cli'||!$app->environment('local')||config('database.connections.mysql.database')!=='faros_phase01_local')exit(2);
Illuminate\Support\Facades\Http::preventStrayRequests();
$dir=__DIR__.'/../docs/evidence/statement-upload-accounts/2026-12-14';
$before=json_decode(file_get_contents($dir.'/diagnosis.json'),true,flags:JSON_THROW_ON_ERROR);
$protected=[];
foreach($before['protected_hashes'] as $table=>$hash){
 if(!in_array($table,['bank_accounts','user_company_access','user_roles','role_permissions'],true))exit(2);
 $rows=Illuminate\Support\Facades\DB::table($table)->get()->map(fn($r)=>(array)$r)->all();usort($rows,fn($a,$b)=>strcmp(json_encode($a),json_encode($b)));
 $protected[$table]=hash_equals($hash,hash('sha256',json_encode($rows,JSON_THROW_ON_ERROR)));
}
$manifest=json_decode(file_get_contents($dir.'/delivery-manifest.json'),true,flags:JSON_THROW_ON_ERROR);
foreach($manifest['files'] as $name=>$hashes)if(!hash_equals($hashes['after_sha256'],hash_file('sha256',__DIR__.'/../'.$name)))throw new RuntimeException('Owned file changed.');
$actor=App\Models\User::findOrFail(4);app(App\Services\AccessControl::class)->authorize($actor,'admin.audit');
$audit=app(App\Services\AuditTrailService::class);
$external=App\Models\AuditEvent::where('action','company.access_changed')->where('company_id',4)->where('entity_id','4')->orderByDesc('sequence')->firstOrFail();
if($external->actor_id===$actor->id||!$audit->authenticate($external->id)||!($external->after_data['can_view']??false))throw new RuntimeException('Independent access-change proof missing.');
if(!$protected['bank_accounts']||!$protected['user_roles']||!$protected['role_permissions'])throw new RuntimeException('Unexpected protected changes.');
$id=$audit->append('engineering','engineering.statement_upload_accounts_diagnosed','bank_accounts',actorId:$actor->id,after:['checksum'=>hash_file('sha256',$dir.'/delivery-manifest.json'),'reason_code'=>'SELECTED_COMPANY_ACCESS_MISSING','counts'=>['tests'=>$manifest['tests'],'assertions'=>$manifest['assertions'],'browser_checks'=>$manifest['browser_checks']],'label'=>'MAP selector presentation repaired; existing financial ACL retained; no company grant changed']);
$out=['at_wib'=>now('Asia/Jakarta')->toIso8601String(),'audit_id'=>$id,'authenticated'=>$audit->authenticate($id),'manifest_checksum'=>hash_file('sha256',$dir.'/delivery-manifest.json'),'protected_unchanged'=>$protected,'independent_company_access_change'=>['audit_id'=>$external->id,'actor_id'=>$external->actor_id,'authenticated'=>true],'sap_http'=>0];
Illuminate\Support\Facades\Http::assertNothingSent();file_put_contents($dir.'/completion.json',json_encode($out,JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR));echo json_encode($out).PHP_EOL;
