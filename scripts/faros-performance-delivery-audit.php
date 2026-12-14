<?php
/** Signed engineering delivery only; no financial approval or SAP operation. */
require __DIR__.'/../faros-app/vendor/autoload.php';$app=require __DIR__.'/../faros-app/bootstrap/app.php';$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
if(PHP_SAPI!=='cli'||!app()->environment('local')||config('database.connections.mysql.host')!=='127.0.0.1'||(int)config('database.connections.mysql.port')!==3307||config('database.connections.mysql.database')!=='faros_phase01_local')exit(2);
Illuminate\Support\Facades\Http::preventStrayRequests();
$dir=__DIR__.'/../docs/evidence/faros-v2-performance/2026-12-12/implementation';
$summary=json_decode(file_get_contents($dir.'/verification-summary.json'),true,flags:JSON_THROW_ON_ERROR);
$manifest=json_decode(file_get_contents($dir.'/owned-files.json'),true,flags:JSON_THROW_ON_ERROR);
if(($summary['regression']['failed']??1)!==0||!isset($summary['regression']['unique_tests'])||in_array(false,$summary['preservation'],true))exit(2);
foreach(array_merge($manifest['runtime_and_new_tests'],$manifest['docs_and_helpers']) as $file){$expected=$file['after_sha256']??$file['sha256'];if(!hash_equals($expected,hash_file('sha256',dirname(__DIR__).'/'.$file['file'])))throw new DomainException('DELIVERY_SOURCE_CHANGED');}
$checksum=hash('sha256',file_get_contents($dir.'/owned-files.json').file_get_contents($dir.'/verification-summary.json'));
$actor=App\Models\User::findOrFail(4);$account=App\Models\BankAccount::findOrFail(3);app(App\Services\AccessControl::class)->authorize($actor,'bank.match.view',$account->company_id);
$audit=app(App\Services\AuditTrailService::class);
$id=$audit->append('bank','bank.performance_repair_delivered','bank_account',$account->id,$actor->id,$account->company_id,after:['checksum'=>$checksum,'reason_code'=>'LOCAL_TECHNICAL_REPAIR_NO_FINANCIAL_APPROVAL','counts'=>['tests'=>$summary['regression']['unique_tests'],'assertions'=>$summary['regression']['assertions'],'browser_checks'=>$summary['browser_checks'],'preserved_tables'=>count($summary['preservation'])]]);
$authenticated=$audit->authenticate($id);if(!$authenticated)throw new DomainException('DELIVERY_AUDIT_INVALID');
Illuminate\Support\Facades\Http::assertNothingSent();$out=['at_utc'=>gmdate('c'),'audit_id'=>$id,'authenticated'=>$authenticated,'checksum'=>$checksum,'financial_approval'=>false,'external_production_deployment'=>false];
file_put_contents($dir.'/delivery-audit.json',json_encode($out,JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR));echo json_encode($out,JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR);
