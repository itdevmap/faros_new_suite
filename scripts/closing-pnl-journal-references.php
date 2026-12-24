<?php
/** Authorized local journal references, from retained verified data only. */
require __DIR__.'/../faros-app/vendor/autoload.php';
$app=require __DIR__.'/../faros-app/bootstrap/app.php';$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
if(PHP_SAPI!=='cli'||!$app->environment('local')||count($argv)!==2){exit(2);}
$actor=App\Models\User::findOrFail($argv[1]);
app(App\Services\AccessControl::class)->authorize($actor,'sap.connection.manage');
Illuminate\Support\Facades\Http::preventStrayRequests();
$dir=__DIR__.'/../docs/evidence/closing/2026-12-23/pnl-journal-reference-01';
if(file_exists($dir.'/actual.json')){exit(3);}
$out=['at'=>gmdate('c'),'period'=>'2026-11','sources'=>[],'sap_requests'=>0,'financial_writes'=>0];$all=[];
foreach(App\Models\SapDataSource::where('is_active',true)->orderBy('id')->get()as$s){
    app(App\Services\Closing\ClosingAccess::class)->authorize($actor,'profit-loss',[$s->company_id]);
    $currency=app(App\Services\Closing\ClosingFactStore::class)->currency($s);if(!$currency){continue;}
    $input=['tab'=>'profit-loss','start'=>'2026-11-01','end'=>'2026-11-30','currency'=>$currency,'coa'=>[]];
    $data=app(App\Services\Closing\ClosingSource::class)->load(['ids'=>[$s->company_id],'source_id'=>$s->id,'environment'=>$s->environment],$input['start'],$input['end'],$currency,'profit-loss');
    $r=app(App\Services\Closing\ClosingReport::class)->build($data,$input);
    $out['sources'][]=['source_id'=>$s->id,'issues'=>$r['issues'],'plIssues'=>$r['plIssues'],'plReady'=>$r['plReady'],
        'journals'=>array_values($r['plUnprovenJournals'])];
    $all+=$r['plUnprovenJournals'];unset($data,$r);
}
$out['journal_count']=count($all);
$html=view('closing.pnl-journal-references',['report'=>['plUnprovenJournals'=>$all]])->render();
$css=file_get_contents($app->publicPath('css/closing.css'));
file_put_contents($dir.'/actual.html','<!doctype html><html lang="id"><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>Actual retained journal references — component replay</title><style>body{margin:20px;background:#effaf5;font-family:Arial,sans-serif}.closing{max-width:1440px;margin:auto}th,td{padding:10px}small{display:block}</style><style>'.$css.'</style><main class="closing">'.$html.'</main></html>');
file_put_contents($dir.'/actual.json',json_encode($out,JSON_PRETTY_PRINT|JSON_UNESCAPED_SLASHES),LOCK_EX);
echo json_encode(['sources'=>count($out['sources']),'journals'=>count($all),'sap_requests'=>0,'financial_writes'=>0]).PHP_EOL;
