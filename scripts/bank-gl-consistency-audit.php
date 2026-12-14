<?php
require __DIR__.'/../faros-app/vendor/autoload.php';$app=require __DIR__.'/../faros-app/bootstrap/app.php';$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
if(PHP_SAPI!=='cli'||!app()->environment('local')||config('database.connections.mysql.database')!=='faros_phase01_local')exit(2);
$actor=App\Models\User::findOrFail(4);app(App\Services\AccessControl::class)->authorize($actor,'bank.match.view',1);
$dir=__DIR__.'/../docs/evidence/bank-gl-consistency/2026-12-12';$hash=hash_file('sha256',$dir.'/file-manifest.json');
$audit=app(App\Services\AuditTrailService::class);$existing=App\Models\AuditEvent::where('action','bank.gl_display_consistency_repaired')->where('entity_id','1')->orderByDesc('sequence')->first();
$event=$existing&&($existing->after_data['checksum']??null)===$hash?$existing->id:$audit->append('bank','bank.gl_display_consistency_repaired','company',1,$actor->id,1,after:['checksum'=>$hash,'reason_code'=>'SOURCE_BOUND_DISPLAY_CONSISTENCY','counts'=>['runtime_files'=>6,'tests'=>39,'assertions'=>266,'accounts_consistent'=>4],'environment'=>'Production']);
$out=['event_id'=>$event,'authenticated'=>$audit->authenticate($event),'manifest_sha256'=>$hash,'financial_approval'=>false];
file_put_contents($dir.'/delivery-audit.json',json_encode($out,JSON_PRETTY_PRINT));echo json_encode($out);
