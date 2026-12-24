<?php
/** Signed implementation receipt only; not Finance approval or SAP report matching. */
require __DIR__.'/../faros-app/vendor/autoload.php';
$app=require __DIR__.'/../faros-app/bootstrap/app.php';$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
if(PHP_SAPI!=='cli'||!$app->environment('local')||count($argv)!==2){exit(2);}
$actor=App\Models\User::findOrFail($argv[1]);app(App\Services\AccessControl::class)->authorize($actor,'sap.connection.manage');
$dir=__DIR__.'/../docs/evidence/closing/2026-12-23/confirmed-closing-01';if(file_exists($dir.'/completion.json')){exit(3);}
$manifest=json_decode(file_get_contents($dir.'/manifest.json'),true,flags:JSON_THROW_ON_ERROR);
foreach($manifest['files']as$file=>$hash){if(!hash_equals($hash,hash_file('sha256',__DIR__.'/../'.$file))){throw new DomainException('DELIVERY_FILE_CHANGED');}}
foreach(array_keys(config('closing.confirmed_closing_journals',[]))as$id){$s=App\Models\SapDataSource::findOrFail($id);
    app(App\Services\Closing\ClosingAccess::class)->authorize($actor,'profit-loss',[$s->company_id]);
    if(!app(App\Services\Closing\ClosingPnlClosingPolicy::class)->forSource($s)){throw new DomainException('CONFIRMED_POLICY_MISSING');}}
$hash=hash_file('sha256',$dir.'/manifest.json');$counts=json_decode(file_get_contents($dir.'/verification-summary.json'),true,flags:JSON_THROW_ON_ERROR);
$audit=app(App\Services\AuditTrailService::class);$id=$audit->append('closing','closing.confirmed_journals_verified','closing_evidence',actorId:$actor->id,
    after:['checksum'=>$hash,'status'=>'CONFIRMED_CLOSING_EXCLUSIONS_APPLIED','counts'=>$counts]);
$out=['at'=>gmdate('c'),'audit_id'=>$id,'authenticated'=>$audit->authenticate($id),'manifest_sha256'=>$hash,
    'financial_approval'=>false,'official_sap_report_matched'=>false,'sap_business_or_configuration_writes'=>0];
file_put_contents($dir.'/completion.json',json_encode($out,JSON_PRETTY_PRINT),LOCK_EX);echo json_encode($out,JSON_PRETTY_PRINT).PHP_EOL;
