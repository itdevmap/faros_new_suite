<?php
require __DIR__.'/../faros-app/vendor/autoload.php';$app=require __DIR__.'/../faros-app/bootstrap/app.php';$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
if(PHP_SAPI!=='cli'||!$app->environment('local')||config('database.connections.mysql.database')!=='faros_phase01_local')exit(2);
Illuminate\Support\Facades\Http::preventStrayRequests();Illuminate\Support\Facades\Cache::setDefaultDriver('array');
Illuminate\Support\Facades\DB::connection()->beforeExecuting(function($sql){if(preg_match('/^\s*(insert|update|delete|replace|alter|create|drop)\b/i',$sql)&&!preg_match('/^\s*(?:insert\s+into|update)\s+`?(audit_events|audit_streams)`?\b/i',$sql))throw new RuntimeException('NON_AUDIT_RENDER_MUTATION');});
$actor=App\Models\User::findOrFail(4);Illuminate\Support\Facades\Auth::setUser($actor);Illuminate\Support\Facades\View::share('errors',new Illuminate\Support\ViewErrorBag);
$context=app(App\Services\GlobalSourceContext::class)->select($actor,'sap:4',null);$out=[];
$dir=__DIR__.'/../docs/evidence/parsing-recurrence/2026-12-14';
foreach(['43475295-d915-4965-87b6-e73d21235f44','91956e6d-720c-4359-9634-54e6b4848336','b0fa989c-0612-4706-81a4-880d02e3a87d','f73baeeb-8f10-4c26-a73b-679ef0886a9c','upload'] as $id){
 $tab=$id==='upload'?'Upload Manual':'Spreadsheet Mapping';
 $r=Illuminate\Http\Request::create('http://127.0.0.1:8871/workspace/statements','GET',['tab'=>$tab,'mode'=>'operational','company_id'=>4,'environment'=>'Production','import_id'=>$id==='upload'?null:$id,'q'=>str_repeat('f',36)]);
 $r->setUserResolver(fn()=>$actor);$r->setLaravelSession(app('session')->driver());$route=new Illuminate\Routing\Route('GET','workspace/{module}',fn()=>null);$route->name('workspace.show');$route->bind($r);$r->setRouteResolver(fn()=>$route);
 $r->attributes->set('faros.context',$context);$r->attributes->set('faros.scope_financial',true);$app->instance('request',$r);
 $view=app(App\Http\Controllers\IntakeController::class)->page($r,config('faros.modules.statements'),$tab);$d=$view->getData();$html=$view->render();
 foreach($d['selectedEvidence']['rows']??[] as $row)foreach(['description','reference','native_id'] as $key)if($v=$row[$key]??'')$html=str_replace([e($v),$v],'Rincian privat',$html);
 foreach(App\Models\BankAccount::withoutGlobalScopes()->get() as $a)if($v=$a->account_number)$html=str_replace([e($v),$v],'REDACTED',$html);
 foreach(App\Models\User::get() as $u)foreach(['name','email'] as $key)if($v=$u->$key)$html=str_replace([e($v),$v],'Pengguna privat',$html);
 $html=preg_replace('/((?:content|value|data-source-revision|data-csrf-token)="?)([A-Za-z0-9]{40,})("?)/','$1REDACTED$3',$html);
 $prefix=substr($id,0,8);file_put_contents($dir.'/'.$prefix.'.html',$html);
 $p=app(App\Services\Parsing\ParsingProgress::class)->forRun($d['parseRuns']->first());
 $out[]=['import'=>$prefix,'parsing'=>$p['parsing_percent'],'validation'=>$p['validation_percent'],'has_period_form'=>str_contains($html,'data-csv-period-confirmation'),'date_policy_selected'=>str_contains($html,'value="dmy" selected'),'upload_summary'=>str_contains($html,'data-upload-period-summary'),'error'=>$d['parseError']];
}
Illuminate\Support\Facades\Http::assertNothingSent();file_put_contents($dir.'/actual-renders.json',json_encode($out,JSON_PRETTY_PRINT));echo json_encode($out);
