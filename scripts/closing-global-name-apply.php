<?php
/** Enable the explicit all-current/future-company instruction; append one private setting only. */
require __DIR__.'/../faros-app/vendor/autoload.php';
$app=require __DIR__.'/../faros-app/bootstrap/app.php';$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
if(PHP_SAPI!=='cli'||!$app->environment('local')||$app->configurationIsCached()||count($argv)!==3||$argv[2]!=='--apply'){exit(2);}
$actor=App\Models\User::findOrFail($argv[1]);app(App\Services\AccessControl::class)->authorize($actor,'sap.connection.manage');
$path=__DIR__.'/../docs/evidence/closing/2026-12-23/global-name-policy-01/configured-default.json';if(file_exists($path)){exit(3);}
$env=fopen($app->environmentFilePath(),'c+');if(!$env||!flock($env,LOCK_EX)){throw new DomainException('PRIVATE_CONFIG_LOCK_REQUIRED');}
try{
    $before=stream_get_contents($env);
    if(preg_match('/^FAROS_CLOSING_PNL_NAME_DEFAULT\s*=/m',$before)||config('closing.pnl_name_default')){throw new DomainException('PRESERVE_EXISTING_GLOBAL_NAME_DEFAULT');}
    $definition=['algorithm'=>App\Services\Closing\ClosingPnlNamePolicy::ALGORITHM,'scope'=>'all_registered_and_future_companies',
        'environments'=>['Testing','Production'],'finance_reference'=>'USER_ALL_CURRENT_FUTURE_COMPANIES_NAMES_20261223'];
    $id=app(App\Services\AuditTrailService::class)->append('closing','closing.pnl_name_default_configured','closing_policy','pnl_names',$actor->id,
        after:['checksum'=>hash('sha256',json_encode($definition,JSON_THROW_ON_ERROR)),'status'=>'USER_AUTHORIZED_ALL_CURRENT_FUTURE_COMPANIES']);
    $rule=$definition+['audit_id'=>$id];config(['closing.pnl_name_default'=>$rule]);
    foreach(App\Models\SapDataSource::where('is_active',true)->get()as$source){app(App\Services\Closing\ClosingPnlNamePolicy::class)->forSource($source);}
    $line='FAROS_CLOSING_PNL_NAME_DEFAULT=\''.json_encode($rule,JSON_THROW_ON_ERROR|JSON_UNESCAPED_SLASHES|JSON_HEX_APOS).'\'';
    $append=(str_ends_with($before,"\n")?'':PHP_EOL).$line.PHP_EOL;fseek($env,0,SEEK_END);
    if(fwrite($env,$append)!==strlen($append)){throw new DomainException('PRIVATE_CONFIG_WRITE_FAILED');}fflush($env);
    $out=['at'=>gmdate('c'),'rule'=>$rule,'authenticated'=>app(App\Services\AuditTrailService::class)->authenticate($id),
        'owned_setting_sha256'=>hash('sha256',$line),'existing_source_overrides_preserved'=>true,
        'financial_approval'=>false,'sap_business_or_configuration_writes'=>0];
    file_put_contents($path,json_encode($out,JSON_PRETTY_PRINT),LOCK_EX);echo json_encode($out,JSON_PRETTY_PRINT).PHP_EOL;
}finally{flock($env,LOCK_UN);fclose($env);}
