<?php
require __DIR__.'/../faros-app/vendor/autoload.php';
$app=require __DIR__.'/../faros-app/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
if(PHP_SAPI!=='cli'||!$app->environment('local')||config('database.connections.mysql.database')!=='faros_phase01_local')exit(2);
Illuminate\Support\Facades\Http::preventStrayRequests();
Illuminate\Support\Facades\Cache::setDefaultDriver('array'); // Read-render helper only; no persistent cache writes.
Illuminate\Support\Facades\DB::connection()->beforeExecuting(function($sql){if(preg_match('/^\s*(insert|update|delete|replace|alter|create|drop)\b/i',$sql)&&!preg_match('/^\s*(?:insert\s+into|update)\s+`?(audit_events|audit_streams)`?\b/i',$sql))throw new RuntimeException('Non-audit mutation refused.');});
$actor=App\Models\User::findOrFail(4);
Illuminate\Support\Facades\Auth::setUser($actor);
Illuminate\Support\Facades\View::share('errors',new Illuminate\Support\ViewErrorBag);
$dir=__DIR__.'/../docs/evidence/statement-upload-accounts/2026-12-14';
$out=[];
$current=($argv[1]??'')==='current';
foreach($current?[4]:[4,3,2] as $sourceId){
 if(app()->bound('request')){request()->attributes->remove('faros.context');request()->attributes->remove('faros.scope_financial');}
 $context=app(App\Services\GlobalSourceContext::class)->select($actor,'sap:'.$sourceId,null);
 // Selector check only: omit expensive unrelated document-history verification.
 $request=Illuminate\Http\Request::create('http://127.0.0.1:8871/workspace/statements','GET',['tab'=>'Upload Manual','mode'=>'operational','company_id'=>$context['company_id'],'environment'=>$context['environment'],'q'=>str_repeat('f',36)]);
 $request->setUserResolver(fn()=>$actor);
 $request->setLaravelSession(app('session')->driver());
 $route=new Illuminate\Routing\Route('GET','workspace/{module}',fn()=>null);$route->name('workspace.show');$route->bind($request);$request->setRouteResolver(fn()=>$route);
 $request->attributes->set('faros.context',$context);$request->attributes->set('faros.scope_financial',true);
 $app->instance('request',$request);
 $t=microtime(true);
 $view=app(App\Http\Controllers\IntakeController::class)->page($request,config('faros.modules.statements'),'Upload Manual');
 $data=$view->getData();$html=$view->render();
 foreach(App\Models\BankAccount::withoutGlobalScopes()->get() as $account)if($number=$account->account_number)$html=str_replace([e($number),$number],'REDACTED',$html);
 foreach(App\Models\User::get() as $user)foreach(['name','email'] as $key)if($value=$user->$key)$html=str_replace([e($value),$value],'Pengguna privat',$html);
 foreach(App\Models\StatementImport::withoutGlobalScopes()->get(['original_filename']) as $import)if($value=$import->original_filename)$html=str_replace([e($value),$value],'rekening-koran-privat.csv',$html);
 $html=preg_replace('/(<meta name="csrf-token" content=")[^"]*/','$1REDACTED',$html);
 $html=preg_replace('/(<input[^>]*name="_token"[^>]*value=")[^"]*/','$1REDACTED',$html);
 $html=preg_replace('/((?:data-source-revision|data-csrf-token)=")[^"]*/','$1REDACTED',$html);
 $html=preg_replace('/(<input[^>]*name="_source_revision"[^>]*value=")[^"]*/','$1REDACTED',$html);
 file_put_contents($dir.'/source-'.$sourceId.($current?'-current':'').'.html',$html);
 $event=App\Models\AuditEvent::where('action','upload_accounts.viewed')->where('actor_id',$actor->id)->orderByDesc('sequence')->firstOrFail();
 $out[]=['source_id'=>$sourceId,'company_id'=>$context['company_id'],'environment'=>$context['environment'],'visible_accounts'=>$data['uploadAccounts']->count(),'reason'=>$data['uploadAvailability'],'seconds'=>round(microtime(true)-$t,3),'audit_authenticated'=>app(App\Services\AuditTrailService::class)->authenticate($event->id)];
}
Illuminate\Support\Facades\Http::assertNothingSent();
file_put_contents($dir.'/actual-renders'.($current?'-current':'').'.json',json_encode(['renders'=>$out,'non_audit_writes_blocked'=>true,'sap_http'=>0],JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR));
echo json_encode($out,JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR).PHP_EOL;
