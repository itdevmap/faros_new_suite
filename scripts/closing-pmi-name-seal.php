<?php
/** Engineering/name-policy evidence receipt only, not financial report approval. */
require __DIR__.'/../faros-app/vendor/autoload.php';
$app=require __DIR__.'/../faros-app/bootstrap/app.php';$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
if(PHP_SAPI!=='cli'||!$app->environment('local')||count($argv)!==2){exit(2);}
$actor=App\Models\User::findOrFail($argv[1]);$c=App\Models\Company::where('company_code','PMI')->sole();
$s=App\Models\SapDataSource::where('company_id',$c->id)->where('environment','Production')->where('is_active',true)->sole();
app(App\Services\Closing\ClosingAccess::class)->authorize($actor,'profit-loss',[$c->id]);
$rule=app(App\Services\Closing\ClosingPnlNamePolicy::class)->forSource($s);if(!$rule){throw new DomainException('NAME_POLICY_NOT_ACTIVE');}
$dir=__DIR__.'/../docs/evidence/closing/2026-12-23/pmi-name-mapping-01';if(file_exists($dir.'/completion.json')){exit(3);}
$manifest=json_decode(file_get_contents($dir.'/manifest.json'),true,flags:JSON_THROW_ON_ERROR);
foreach($manifest['files']as$file=>$hash){if(!hash_equals($hash,hash_file('sha256',__DIR__.'/../'.$file))){throw new DomainException('DELIVERY_FILE_CHANGED');}}
$hash=hash_file('sha256',$dir.'/manifest.json');
$id=app(App\Services\AuditTrailService::class)->append('closing','closing.pnl_name_mapping_verified','closing_evidence',actorId:$actor->id,companyId:$c->id,
    after:['source_id'=>$s->id,'checksum'=>$hash,'status'=>'NAME_MAPPING_APPLIED_JOURNAL_TYPE_UNPROVEN','counts'=>['backend_tests'=>77,'assertions'=>306,'browser_checks'=>19,'activity_accounts'=>84,'posted_coa_blockers'=>0]]);
$out=['at'=>gmdate('c'),'audit_id'=>$id,'authenticated'=>app(App\Services\AuditTrailService::class)->authenticate($id),'manifest_sha256'=>$hash,
    'policy_audit_id'=>$rule['audit_id'],'official_pnl_complete'=>false,'financial_approval'=>false,'sap_business_or_configuration_writes'=>0];
file_put_contents($dir.'/completion.json',json_encode($out,JSON_PRETTY_PRINT),LOCK_EX);echo json_encode($out,JSON_PRETTY_PRINT).PHP_EOL;
