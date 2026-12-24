<?php
require __DIR__.'/../faros-app/vendor/autoload.php';$app=require __DIR__.'/../faros-app/bootstrap/app.php';$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
if(PHP_SAPI!=='cli'||!$app->environment('local'))exit(2);Illuminate\Support\Facades\Http::preventStrayRequests();$actor=App\Models\User::findOrFail(4);$dir=__DIR__.'/../docs/evidence/closing/2026-12-23/company-switch-01';
$tasks=json_decode(file_get_contents($dir.'/after-global.json'),true)['tasks'];$out=[];
foreach($tasks as $t){$v=app(App\Services\Closing\ClosingDisplay::class)->version($actor,$t['input'],$t['scope'],'report',[]);$raw=Illuminate\Support\Facades\Cache::store('file')->get('faros:closing:display:'.$v);$d=is_string($raw)?json_decode(Illuminate\Support\Facades\Crypt::decryptString($raw),true):null;$out[]=['company'=>$t['company'],'cli_version'=>$v,'cached_status'=>$d['status']??null];}
$events=App\Models\AuditEvent::where('action','closing.display_prepared')->orderByDesc('sequence')->limit(8)->get()->map(fn($e)=>['at'=>$e->occurred_at->toIso8601String(),'request_id'=>$e->request_id,'data'=>$e->after_data])->all();
$file=$dir.'/versions-'.gmdate('His').'.json';$d=['at'=>gmdate('c'),'tasks'=>$out,'events'=>$events];file_put_contents($file,json_encode($d,JSON_PRETTY_PRINT));echo json_encode($d,JSON_PRETTY_PRINT);
