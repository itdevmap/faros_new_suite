<?php
require __DIR__.'/../faros-app/vendor/autoload.php';$app=require __DIR__.'/../faros-app/bootstrap/app.php';$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
if(PHP_SAPI!=='cli'||!app()->environment('local')||config('database.connections.mysql.database')!=='faros_phase01_local')exit(2);
$actor=App\Models\User::findOrFail(4);app(App\Services\AccessControl::class)->authorize($actor,'bank.statement.view',1);
$dir=__DIR__.'/../docs/evidence/bank-account-last-six/2026-12-12';$hash=hash_file('sha256',$dir.'/file-manifest.json');$audit=app(App\Services\AuditTrailService::class);$prior=App\Models\AuditEvent::where('action','bank.account_suffix_display_updated')->orderByDesc('sequence')->first();
$id=$prior&&($prior->after_data['checksum']??null)===$hash?$prior->id:$audit->append('bank','bank.account_suffix_display_updated','bank_account_display',actorId:$actor->id,companyId:1,after:['checksum'=>$hash,'reason_code'=>'USER_AUTHORIZED_LAST_SIX_DISPLAY','counts'=>['runtime_files'=>28,'tests'=>12,'assertions'=>96,'display_characters'=>6]]);
$out=['event_id'=>$id,'authenticated'=>$audit->authenticate($id),'manifest_sha256'=>$hash,'financial_action'=>false];file_put_contents($dir.'/delivery-audit.json',json_encode($out,JSON_PRETTY_PRINT));echo json_encode($out);
