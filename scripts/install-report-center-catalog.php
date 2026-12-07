<?php

/** Append permission metadata only. Never assign a role/company grant or reset an account. */
$mode=in_array('--testing',$argv,true)?'testing':'local';
putenv('APP_ENV='.$mode);$_ENV['APP_ENV']=$_SERVER['APP_ENV']=$mode;
require dirname(__DIR__).'/faros-app/vendor/autoload.php';
$app=require dirname(__DIR__).'/faros-app/bootstrap/app.php';$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
$c=config('database.connections.mysql');
if(PHP_SAPI!=='cli'||$c['host']!=='127.0.0.1'||(int)$c['port']!==3307||$c['database']!=='faros_phase01_'.$mode||$app->configurationIsCached()||!empty($c['url'])){exit(2);}
$fingerprint=function(){return hash('sha256',json_encode([
    Illuminate\Support\Facades\DB::table('users')->orderBy('id')->get(),
    Illuminate\Support\Facades\DB::table('user_roles')->orderBy('user_id')->orderBy('role_id')->get(),
    Illuminate\Support\Facades\DB::table('user_company_access')->orderBy('user_id')->orderBy('company_id')->get(),
    Illuminate\Support\Facades\DB::table('role_permissions')->orderBy('role_id')->orderBy('permission_id')->get(),
],JSON_THROW_ON_ERROR));};
$before=$fingerprint();
try{
    $added=Illuminate\Support\Facades\DB::transaction(function(){
        $added=0;foreach(config('security.permissions') as $code=>$global){
            if(!str_starts_with($code,'reports.')||in_array($code,['reports.view','reports.export'],true)){continue;}
            $p=App\Models\Permission::firstOrCreate(['code'=>$code],['label'=>$code,'is_global'=>false]);
            if($p->is_global){throw new RuntimeException('Report metadata global flag invalid.');}
            $added+=(int)$p->wasRecentlyCreated;
        }
        if($added){app(App\Services\AuditTrailService::class)->append('security','report_center.catalog_extended','permission_catalog',after:['counts'=>['permissions_added'=>$added]]);}
        return $added;
    });
    if(!hash_equals($before,$fingerprint())){throw new RuntimeException('Existing user/role grants unexpectedly changed.');}
    echo json_encode(['environment'=>$mode,'permissions_added'=>$added,'account_role_company_grants_preserved'=>true],JSON_THROW_ON_ERROR)."\n";
}catch(Throwable $e){fwrite(STDERR,'Catalog extension failed; details withheld: '.get_class($e)."\n");exit(1);}
