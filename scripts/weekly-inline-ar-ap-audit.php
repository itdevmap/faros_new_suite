<?php
/** Engineering evidence only; never creates or approves a financial document. */
require __DIR__.'/../faros-app/vendor/autoload.php';
$app=require __DIR__.'/../faros-app/bootstrap/app.php';$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
if(PHP_SAPI!=='cli'||!app()->environment('local')||config('database.connections.mysql.host')!=='127.0.0.1'||(int)config('database.connections.mysql.port')!==3307||config('database.connections.mysql.database')!=='faros_phase01_local')exit(2);
Illuminate\Support\Facades\Http::preventStrayRequests();$actor=App\Models\User::findOrFail(4);app(App\Services\AccessControl::class)->authorize($actor,'sap.connection.manage');
$dir=__DIR__.'/../docs/evidence/weekly-inline-ar-ap/2026-12-18';$file=$dir.'/manifest.json';$manifest=json_decode(file_get_contents($file),true,512,JSON_THROW_ON_ERROR);
foreach($manifest['files']as $item){$path=$item['path'];if(str_contains($path,'..')||str_starts_with($path,'/')||str_contains($path,':')||!hash_equals($item['sha256'],hash_file('sha256',__DIR__.'/../'.$path)))throw new DomainException('MANIFEST_CHANGED');}
$id=app(App\Services\AuditTrailService::class)->append('working_capital','cash.weekly_inline_ar_ap_verified','workspace',actorId:$actor->id,after:['checksum'=>hash_file('sha256',$file),'status'=>'ENGINEERING_VERIFIED','reason_code'=>'INLINE_AR_AP_SINGLE_DRAFT']);
$result=['at'=>gmdate('c'),'audit_id'=>$id,'authenticated'=>app(App\Services\AuditTrailService::class)->authenticate($id),'manifest_sha256'=>hash_file('sha256',$file),'financial_approval'=>false,'sap_write'=>false,'migration'=>false,'phase_advanced'=>false];file_put_contents($dir.'/completion.json',json_encode($result,JSON_PRETTY_PRINT));echo json_encode($result,JSON_PRETTY_PRINT);
