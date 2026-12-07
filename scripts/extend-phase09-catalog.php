<?php
/** Add only the Phase09 permission extension; preserve existing/custom role grants and users. */
$mode=$argv[1]??'';
if(PHP_SAPI!=='cli'||!in_array($mode,['local','testing'],true))exit(1);
putenv('APP_ENV='.$mode);$_ENV['APP_ENV']=$_SERVER['APP_ENV']=$mode;
require dirname(__DIR__).'/faros-app/vendor/autoload.php';$app=require dirname(__DIR__).'/faros-app/bootstrap/app.php';$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
$c=config('database.connections.mysql');
if($app->configurationIsCached()||config('database.default')!=='mysql'||$c['host']!=='127.0.0.1'||(int)$c['port']!==3307||$c['database']!=='faros_phase01_'.$mode||!empty($c['url']))exit(2);
$codes=['working_capital.submit','working_capital.review','working_capital.classify','working_capital.override_provisional','working_capital.request_funding','working_capital.funding.approve','working_capital.export'];
Illuminate\Support\Facades\DB::transaction(function()use($codes){
    foreach($codes as $code){$permission=App\Models\Permission::firstOrCreate(['code'=>$code],['label'=>$code,'is_global'=>false]);if($permission->is_global)throw new RuntimeException('Existing permission scope differs; refusing a global finance grant.');}
    $changed=[];
    foreach(config('security.roles') as $code=>$definition){
        $role=App\Models\Role::where('code',$code)->firstOrFail();$add=array_values(array_intersect($codes,$definition['permissions']));
        $role->permissions()->syncWithoutDetaching(App\Models\Permission::whereIn('code',$add)->pluck('id'));if($add)$changed[]=$code;
    }
    app(App\Services\AuditTrailService::class)->append('security','cash.catalog_extended','security_catalog',after:['permission_codes'=>$codes,'role_codes'=>$changed,'counts'=>['permissions'=>count($codes)]]);
});
echo "Phase09 permission metadata extended; existing/custom grants retained; no user role or finance approval grant assigned.\n";
