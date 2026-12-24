<?php
/** Local read-only full HTML capture, including the production browser bootstrap. */
require __DIR__.'/../faros-app/vendor/autoload.php';
$app=require __DIR__.'/../faros-app/bootstrap/app.php';$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
if(PHP_SAPI!=='cli'||!app()->environment('local')||config('database.connections.mysql.host')!=='127.0.0.1'||(int)config('database.connections.mysql.port')!==3307||config('database.connections.mysql.database')!=='faros_phase01_local')exit(2);
Illuminate\Support\Facades\Http::preventStrayRequests();$actor=App\Models\User::findOrFail(4);Illuminate\Support\Facades\Auth::setUser($actor);app(App\Services\AccessControl::class)->authorize($actor,'sap.connection.manage');
view()->share('errors',new Illuminate\Support\ViewErrorBag());
if(in_array('--seal',$argv,true)){
 $dir=__DIR__.'/../docs/evidence/weekly-pending-bootstrap/2026-12-18';$file=$dir.'/manifest.json';$manifest=json_decode(file_get_contents($file),true,512,JSON_THROW_ON_ERROR);
 foreach($manifest['files']as $item){$path=$item['path'];if(str_contains($path,'..')||str_starts_with($path,'/')||str_contains($path,':')||!hash_equals($item['sha256'],hash_file('sha256',__DIR__.'/../'.$path)))throw new DomainException('MANIFEST_CHANGED');}
 $id=app(App\Services\AuditTrailService::class)->append('working_capital','cash.weekly_pending_bootstrap_verified','workspace',actorId:$actor->id,after:['checksum'=>hash_file('sha256',$file),'status'=>'ENGINEERING_VERIFIED','reason_code'=>'PENDING_SHELL_NULL_TOGGLE_FIXED']);
 $result=['at'=>gmdate('c'),'audit_id'=>$id,'authenticated'=>app(App\Services\AuditTrailService::class)->authenticate($id),'manifest_sha256'=>hash_file('sha256',$file),'financial_approval'=>false,'sap_write'=>false,'migration'=>false,'phase_advanced'=>false];file_put_contents($dir.'/completion.json',json_encode($result,JSON_PRETTY_PRINT));echo json_encode($result,JSON_PRETTY_PRINT);exit;
}
$context=app(App\Services\GlobalSourceContext::class)->select($actor,'faros:Production',null);
$r=Illuminate\Http\Request::create(rtrim(config('app.url'),'/').'/workspace/working-capital','GET',['tab'=>'Budget Mingguan','mode'=>'operational','environment'=>'Production','search'=>'BOOTSTRAP-QA-'.bin2hex(random_bytes(6))]);
$r->setLaravelSession(app('session.store'));$route=app('router')->getRoutes()->match($r);$route->bind($r);$r->setRouteResolver(fn()=>$route);$r->attributes->set('faros.context',$context);$r->attributes->set('faros.scope_financial',true);$app->instance('request',$r);$r->setUserResolver(fn()=>$actor);
$view=app(App\Http\Controllers\WeeklyWorkspaceController::class)->page($r,config('faros.modules.working-capital'),'Budget Mingguan');$status=$view->getData()['display']['status']??'READY';if($status!=='PREPARING')throw new DomainException('PENDING_CAPTURE_REQUIRED');
$html=$view->render();$html=preg_replace('/(<meta name="csrf-token" content=")[^"]*/','$1REDACTED',$html);$html=preg_replace('/(<input[^>]*name="(?:_token|_source_revision)"[^>]*value=")[^"]*/','$1REDACTED',$html);
$private=storage_path('app/private/weekly-pending-bootstrap-qa');if(!is_dir($private))mkdir($private,0700,true);file_put_contents($private.'/pending.html',$html);
echo json_encode(['status'=>$status,'toggle_present'=>str_contains($html,'data-v3-sidebar-toggle'),'full_production_bootstrap'=>str_contains($html,'js/premium.js')]);
