<?php
/** Isolated CLI lifecycle probe. Exact Testing schema, synthetic session/cache key only. */
putenv('APP_ENV=testing');$_ENV['APP_ENV']=$_SERVER['APP_ENV']='testing';putenv('LOG_CHANNEL=stderr');$_ENV['LOG_CHANNEL']=$_SERVER['LOG_CHANNEL']='stderr';
require dirname(__DIR__,2).'/vendor/autoload.php';$app=require dirname(__DIR__,2).'/bootstrap/app.php';$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
$mode=$argv[1]??'';$id=$argv[2]??'';$probe=$argv[3]??'';$c=config('database.connections.mysql');
try{App\Services\TestDatabaseGuard::assertSafe($app->environment(),$c,$app->configurationIsCached());}catch(LogicException){exit(90);}
if(!preg_match('/^[A-Za-z0-9]{40}$/D',$id)||!preg_match('/^qa-session-[a-f0-9]{32}$/D',$probe)||!in_array($mode,['exit','fatal','rollback'],true))exit(90);
config(['cache.default'=>'database']);$request=Illuminate\Http\Request::create('/qa-session-termination','GET');$request->cookies->set(config('session.cookie'),$id);$route=(new Illuminate\Routing\Route(['GET'],'qa-session-termination',fn()=>null))->block(20,0);$request->setRouteResolver(fn()=>$route);
$middleware=app(App\Http\Middleware\RecoverableStartSession::class);
$middleware->handle($request,function()use($mode,$probe){
 if($mode==='rollback'){
  Illuminate\Support\Facades\DB::beginTransaction();Illuminate\Support\Facades\DB::table('cache')->insert(['key'=>$probe,'value'=>'uncommitted-synthetic-probe','expiration'=>time()+30]);exit(23);
 }
 if($mode==='fatal'){set_time_limit(1);while(true){hash('sha256','synthetic-loop');}}
 exit(23);
});
exit(91);
