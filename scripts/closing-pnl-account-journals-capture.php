<?php
/** Local authorized retained-data component capture. No SAP request. */
require __DIR__.'/../faros-app/vendor/autoload.php';
$app=require __DIR__.'/../faros-app/bootstrap/app.php';$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
if(PHP_SAPI!=='cli'||!$app->environment('local')||count($argv)!==2){exit(2);}
$actor=App\Models\User::findOrFail($argv[1]);app(App\Services\AccessControl::class)->authorize($actor,'sap.connection.manage');
Illuminate\Support\Facades\Http::preventStrayRequests();
$dir=__DIR__.'/../docs/evidence/closing/2026-12-23/pnl-account-journals-01';if(file_exists($dir.'/actual.html')){exit(3);}
$company=App\Models\Company::where('company_code','PMI')->sole();
app(App\Services\Closing\ClosingAccess::class)->authorize($actor,'profit-loss',[$company->id]);
$s=App\Models\SapDataSource::where('company_id',$company->id)->where('environment','Production')->where('is_active',true)->sole();
$currency=app(App\Services\Closing\ClosingFactStore::class)->currency($s);
$input=['tab'=>'profit-loss','start'=>'2026-11-01','end'=>'2026-11-30','end_month'=>'2026-11','currency'=>$currency,'coa'=>[]];
$data=app(App\Services\Closing\ClosingSource::class)->load(['ids'=>[$company->id],'source_id'=>$s->id,'environment'=>$s->environment],$input['start'],$input['end'],$currency,'profit-loss');
$report=app(App\Services\Closing\ClosingReport::class)->build($data,$input);
request()->setUserResolver(fn()=>$actor);
$html=view('closing.pnl-activity',compact('report','input'))->render();
$css=file_get_contents($app->publicPath('css/closing.css'));
file_put_contents($dir.'/actual.html','<!doctype html><html lang="id"><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>Retained PMI account journal references — component replay</title><style>body{margin:20px;background:#effaf5;font-family:Arial,sans-serif}.closing{max-width:1440px;margin:auto}th,td{padding:10px}small{display:block}</style><style>'.$css.'</style><main class="closing">'.$html.'</main></html>');
$out=['at'=>gmdate('c'),'company'=>'PMI','source_id'=>$s->id,'period'=>'2026-11','accounts'=>count($report['plActivity']),
    'accounts_with_references'=>count(array_filter($report['plActivity'],fn($a)=>!empty($a['journals']['current'])||!empty($a['journals']['previous']))),
    'plReady'=>$report['plReady'],'sap_requests'=>0,'financial_writes'=>0];
file_put_contents($dir.'/actual.json',json_encode($out,JSON_PRETTY_PRINT),LOCK_EX);echo json_encode($out).PHP_EOL;
