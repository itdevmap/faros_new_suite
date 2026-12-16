<?php
require __DIR__.'/../faros-app/vendor/autoload.php';$app=require __DIR__.'/../faros-app/bootstrap/app.php';$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
if(PHP_SAPI!=='cli'||!$app->environment('local')||config('database.connections.mysql.database')!=='faros_phase01_local')exit(2);
Illuminate\Support\Facades\Http::preventStrayRequests();
Illuminate\Support\Facades\DB::connection()->beforeExecuting(function($sql){if(preg_match('/^\s*(insert|update|delete|replace|alter|create|drop)\b/i',$sql)&&!preg_match('/^\s*(?:insert\s+into|update)\s+`?(audit_events|audit_streams)`?\b/i',$sql))throw new RuntimeException('Non-audit mutation refused.');});
$dir=__DIR__.'/../docs/evidence/weekly-single-tab/2026-12-15';$manifest=json_decode(file_get_contents($dir.'/delivery-manifest.json'),true,flags:JSON_THROW_ON_ERROR);
foreach($manifest['files'] as $name=>$hash)if(!hash_equals($hash['after_sha256'],hash_file('sha256',__DIR__.'/../'.$name)))throw new RuntimeException('Owned source changed.');
if($manifest['tests']!==13||$manifest['assertions']!==354||$manifest['browser_checks']!==41)throw new RuntimeException('Evidence incomplete.');
$actor=App\Models\User::findOrFail(4);app(App\Services\AccessControl::class)->authorize($actor,'admin.audit');$audit=app(App\Services\AuditTrailService::class);
$id=$audit->append('engineering','engineering.weekly_budget_tabs_consolidated','workspace',actorId:$actor->id,after:['checksum'=>hash_file('sha256',$dir.'/delivery-manifest.json'),'reason_code'=>'UI_PLANNING_TABS_CONSOLIDATED','counts'=>['tests'=>13,'assertions'=>354,'browser_checks'=>41,'tabs'=>6],'label'=>'AR/AP selection, non-AP costs and projection grouped under Budget Mingguan; original finance/ACL retained']);
$out=['at_wib'=>now('Asia/Jakarta')->toIso8601String(),'audit_id'=>$id,'authenticated'=>$audit->authenticate($id),'manifest_checksum'=>hash_file('sha256',$dir.'/delivery-manifest.json'),'non_audit_writes_blocked'=>true,'sap_http'=>0];
Illuminate\Support\Facades\Http::assertNothingSent();file_put_contents($dir.'/completion.json',json_encode($out,JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR));echo json_encode($out).PHP_EOL;
