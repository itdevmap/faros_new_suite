<?php
// Engineering delivery audit only. Never changes financial approval or configuration.
require __DIR__.'/../faros-app/vendor/autoload.php';
$app=require __DIR__.'/../faros-app/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
if(PHP_SAPI!=='cli'||!$app->environment('local')||config('database.connections.mysql.host')!=='127.0.0.1'||(int)config('database.connections.mysql.port')!==3307||config('database.connections.mysql.database')!=='faros_phase01_local')exit(2);
Illuminate\Support\Facades\Http::preventStrayRequests();
$dir=__DIR__.'/../docs/evidence/bank-account-currency/2026-12-15';
if(is_file($dir.'/completion.json'))exit(2);
$bytes=file_get_contents($dir.'/manifest.json');$manifest=json_decode($bytes,true,flags:JSON_THROW_ON_ERROR);
foreach($manifest['files'] as $f)if(!hash_equals($f['sha256'],hash_file('sha256',__DIR__.'/../'.$f['path'])))throw new DomainException('REPAIR_DELIVERY_CHANGED');
$tests=json_decode(file_get_contents($dir.'/tests-summary.json'),true,flags:JSON_THROW_ON_ERROR);
if(!$tests['currency_integration_passed']||$tests['introduced_failures']!==0)throw new DomainException('REPAIR_CHECKS_INCOMPLETE');
$live=json_decode(file_get_contents($dir.'/'.$manifest['live_status']),true,flags:JSON_THROW_ON_ERROR);
$rows=0;foreach($live['accounts'] as $a){if($a['status']!=='completed'||$a['error_code']!==null||$a['processed']!==$a['total']||$a['results']!==$a['total']||!$a['result_proofs_authenticated']||$a['financial_automation_requested'])throw new DomainException('REPAIR_LIVE_INCOMPLETE');$rows+=$a['results'];}
if($rows!==33||$live['financial_before']!==$live['financial_after'])throw new DomainException('REPAIR_FINANCIAL_SCOPE_CHANGED');
$migrations=Illuminate\Support\Facades\DB::table('migrations')->count();if($migrations!==38)throw new DomainException('REPAIR_MIGRATIONS_CHANGED');
$audit=app(App\Services\AuditTrailService::class);
$id=$audit->append('engineering','engineering.bank_account_currency_repaired','sap_data_source',4,null,4,after:[
    'status'=>'LOCALLY_VERIFIED','source_id'=>4,'environment'=>'Production','checksum'=>hash('sha256',$bytes),'reason_code'=>'REGISTERED_BANK_CURRENCY_FIXED_GL_EVIDENCE',
    'counts'=>['bank_accounts'=>4,'processed_rows'=>33,'provisional_matched'=>16,'review'=>16,'unmatched'=>1,'tests_passed'=>$tests['unique_passed'],'assertions'=>$tests['passed_assertions'],'baseline_fixture_failures'=>$tests['baseline_failures'],'migrations'=>$migrations],
    'description'=>'Registered bank currency and authenticated fixed GL basis; original candidate-only runs, cooperative original worker reload, no persistent currency config change, financial approval or SAP HTTP. See manifest for focused test provenance.']);
Illuminate\Support\Facades\Http::assertNothingSent();
$out=['at_utc'=>gmdate('c'),'audit_id'=>$id,'audit_authenticated'=>$audit->authenticate($id),'manifest_sha256'=>hash('sha256',$bytes),'migrations'=>$migrations,'processed_rows'=>$rows,'tests'=>$tests,'sap_http'=>0];
file_put_contents($dir.'/completion.json',json_encode($out,JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR));
echo json_encode(['audit_id'=>$id,'authenticated'=>$out['audit_authenticated'],'manifest_sha256'=>$out['manifest_sha256'],'processed_rows'=>$rows,'tests_passed'=>$tests['unique_passed'],'baseline_fixture_failures'=>$tests['baseline_failures']]).PHP_EOL;
if(!$out['audit_authenticated'])exit(1);
