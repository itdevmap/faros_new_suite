<?php
/** Apply the user's explicit PMI name-mapping instruction to FAROS only. */
require __DIR__.'/../faros-app/vendor/autoload.php';
$app=require __DIR__.'/../faros-app/bootstrap/app.php';$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
if(PHP_SAPI!=='cli'||!$app->environment('local')||$app->configurationIsCached()||count($argv)!==3||$argv[2]!=='--apply'){exit(2);}
$actor=App\Models\User::findOrFail($argv[1]);$c=App\Models\Company::where('company_code','PMI')->where('is_active',true)->sole();
$s=App\Models\SapDataSource::where('company_id',$c->id)->where('environment','Production')->where('is_active',true)->sole();
app(App\Services\AccessControl::class)->authorize($actor,'sap.connection.manage');app(App\Services\Closing\ClosingAccess::class)->authorize($actor,'profit-loss',[$c->id],true);
$path=__DIR__.'/../docs/evidence/closing/2026-12-23/pmi-name-mapping-01/configured-rule.json';if(file_exists($path)){exit(3);}
$env=fopen($app->environmentFilePath(),'c+');if(!$env||!flock($env,LOCK_EX)){throw new DomainException('PRIVATE_CONFIG_LOCK_REQUIRED');}
try{
    $before=stream_get_contents($env);
    if(preg_match('/^FAROS_CLOSING_PNL_NAME_RULES\s*=/m',$before)||config('closing.pnl_name_rules')){throw new DomainException('PRESERVE_EXISTING_NAME_RULES');}
    $definition=['sap_data_source_id'=>$s->id,'company_id'=>$s->company_id,'source_version'=>$s->version,'environment'=>$s->environment,'company_db'=>$s->company_db,
        'algorithm'=>App\Services\Closing\ClosingPnlNamePolicy::ALGORITHM,'finance_reference'=>'USER_PMI_ACCOUNT_NAMES_VALID_20261223'];
    $id=app(App\Services\AuditTrailService::class)->append('closing','closing.pnl_name_rule_configured','sap_data_source',$s->id,$actor->id,$s->company_id,
        after:['source_id'=>$s->id,'checksum'=>hash('sha256',json_encode($definition,JSON_THROW_ON_ERROR)),'status'=>'USER_AUTHORIZED_NAME_MAPPING']);
    $rule=$definition+['audit_id'=>$id];config(['closing.pnl_name_rules'=>[$s->id=>$rule]]);app(App\Services\Closing\ClosingPnlNamePolicy::class)->forSource($s);
    $line='FAROS_CLOSING_PNL_NAME_RULES=\''.json_encode([$s->id=>$rule],JSON_THROW_ON_ERROR|JSON_UNESCAPED_SLASHES|JSON_HEX_APOS).'\'';
    $append=(str_ends_with($before,"\n")?'':PHP_EOL).$line.PHP_EOL;fseek($env,0,SEEK_END);
    if(fwrite($env,$append)!==strlen($append)){throw new DomainException('PRIVATE_CONFIG_WRITE_FAILED');}fflush($env);
    $out=['at'=>gmdate('c'),'rule'=>$rule,'authenticated'=>app(App\Services\AuditTrailService::class)->authenticate($id),
        'owned_setting_sha256'=>hash('sha256',$line),'sap_business_or_configuration_writes'=>0,'financial_workflow_approval'=>false];
    file_put_contents($path,json_encode($out,JSON_PRETTY_PRINT),LOCK_EX);echo json_encode($out,JSON_PRETTY_PRINT).PHP_EOL;
}finally{flock($env,LOCK_UN);fclose($env);}
