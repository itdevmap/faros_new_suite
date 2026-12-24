<?php
/** Serial authorized retained-source checks; no SAP HTTP or source/approval mutation. */
require __DIR__.'/../faros-app/vendor/autoload.php';
$app=require __DIR__.'/../faros-app/bootstrap/app.php';$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
if(PHP_SAPI!=='cli'||!$app->environment('local')||count($argv)!==2){exit(2);}
$actor=App\Models\User::findOrFail($argv[1]);app(App\Services\AccessControl::class)->authorize($actor,'sap.connection.manage');
Illuminate\Support\Facades\Http::preventStrayRequests();
$dir=__DIR__.'/../docs/evidence/closing/2026-12-23/global-name-policy-01';if(file_exists($dir.'/actual-sources.json')){exit(3);}
$out=['at'=>gmdate('c'),'companies'=>[],'sources'=>[],'sap_http_requests'=>0,'financial_writes'=>0];$private=[];
foreach(App\Models\Company::where('is_active',true)->orderBy('id')->get()as$c){
    app(App\Services\Closing\ClosingAccess::class)->authorize($actor,'profit-loss',[$c->id]);
    $sources=App\Models\SapDataSource::where('company_id',$c->id)->where('is_active',true)->orderBy('id')->get();
    $out['companies'][]=['company'=>$c->company_code,'company_id'=>$c->id,'active_sources'=>$sources->count(),'default_applies_when_source_added'=>true];
    foreach($sources as$s){
        $start=microtime(true);$policy=app(App\Services\Closing\ClosingPnlNamePolicy::class)->forSource($s);
        $row=['company'=>$c->company_code,'source_id'=>$s->id,'environment'=>$s->environment,'company_db'=>$s->company_db,'source_version'=>$s->version,
            'policy_origin'=>$policy['policy_origin']??'source_override','policy_active'=>$policy!==null,'financial_report_ready'=>false];
        $currency=app(App\Services\Closing\ClosingFactStore::class)->currency($s);
        if($currency){
            $input=['tab'=>'profit-loss','start'=>'2026-11-01','end'=>'2026-11-30','currency'=>$currency,'coa'=>[]];
            $data=app(App\Services\Closing\ClosingSource::class)->load(['ids'=>[$c->id],'source_id'=>$s->id,'environment'=>$s->environment],$input['start'],$input['end'],$currency,'profit-loss');
            $report=app(App\Services\Closing\ClosingReport::class)->build($data,$input);
            $row+=['source_issues'=>$report['issues'],'posted_coa_blockers'=>count(array_filter($report['plIssues'],fn($x)=>str_contains($x,'COA '))),
                'pnl_issue_count'=>count($report['plIssues']),'activity_accounts'=>count($report['plActivity']??[])];
            $row['financial_report_ready']=$report['plReady'];$private[(string)$s->id]=$report;unset($data,$report);
        }else{$row['source_issues']=[['code'=>'REPORT_CURRENCY_UNPROVEN']];}
        $row['seconds']=round(microtime(true)-$start,3);$out['sources'][]=$row;echo json_encode($row).PHP_EOL;
    }
}
$out['peak_php_bytes']=memory_get_peak_usage(true);$out['private_reports']='closing-global-name-policy-20261223/reports.json';
Illuminate\Support\Facades\Storage::disk('local')->put($out['private_reports'],json_encode($private,JSON_THROW_ON_ERROR));
file_put_contents($dir.'/actual-sources.json',json_encode($out,JSON_PRETTY_PRINT|JSON_UNESCAPED_SLASHES),LOCK_EX);
