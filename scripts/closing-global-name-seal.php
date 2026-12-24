<?php
/** Authenticated engineering receipt only; never approves finance or writes SAP. */
require __DIR__.'/../faros-app/vendor/autoload.php';
$app=require __DIR__.'/../faros-app/bootstrap/app.php';$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
if(PHP_SAPI!=='cli'||!$app->environment('local')||count($argv)!==2){exit(2);}
$actor=App\Models\User::findOrFail($argv[1]);app(App\Services\AccessControl::class)->authorize($actor,'sap.connection.manage');
$dir=__DIR__.'/../docs/evidence/closing/2026-12-23/global-name-policy-01';if(file_exists($dir.'/completion.json')){exit(3);}
$manifest=json_decode(file_get_contents($dir.'/manifest.json'),true,flags:JSON_THROW_ON_ERROR);
foreach($manifest['files']as$file=>$hash){if(!hash_equals($hash,hash_file('sha256',__DIR__.'/../'.$file))){throw new DomainException('DELIVERY_FILE_CHANGED');}}
$policy=app(App\Services\Closing\ClosingPnlNamePolicy::class);
$count=0;foreach(App\Models\SapDataSource::where('is_active',true)->get()as$source){if(!$policy->forSource($source)){throw new DomainException('NAME_POLICY_NOT_ACTIVE');}$count++;}
$summary=json_decode(file_get_contents($dir.'/verification-summary.json'),true,flags:JSON_THROW_ON_ERROR);
$hash=hash_file('sha256',$dir.'/manifest.json');
$id=app(App\Services\AuditTrailService::class)->append('closing','closing.pnl_name_default_verified','closing_evidence',actorId:$actor->id,
    after:['checksum'=>$hash,'status'=>'GLOBAL_DEFAULT_APPLIED','counts'=>['active_sources'=>$count,
        'backend_tests'=>$summary['backend_tests'],'assertions'=>$summary['assertions']]]);
$out=['at'=>gmdate('c'),'audit_id'=>$id,'authenticated'=>app(App\Services\AuditTrailService::class)->authenticate($id),'manifest_sha256'=>$hash,
    'official_pnl_complete'=>false,'financial_approval'=>false,'sap_business_or_configuration_writes'=>0];
file_put_contents($dir.'/completion.json',json_encode($out,JSON_PRETTY_PRINT),LOCK_EX);echo json_encode($out,JSON_PRETTY_PRINT).PHP_EOL;
