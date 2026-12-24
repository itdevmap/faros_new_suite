<?php
// Read original retained SAP evidence. This is not an official SAP report comparison.
require __DIR__.'/../faros-app/vendor/autoload.php';
$app=require __DIR__.'/../faros-app/bootstrap/app.php';$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
if(PHP_SAPI!=='cli'||!app()->environment('local'))exit(2);
Illuminate\Support\Facades\Http::preventStrayRequests();
$actor=App\Models\User::findOrFail(4);
$source=App\Models\SapDataSource::findOrFail(2);
app(App\Services\AccessControl::class)->authorize($actor,'reports.view',$source->company_id);
Illuminate\Support\Facades\DB::statement('SET TRANSACTION READ ONLY');
$out=Illuminate\Support\Facades\DB::transaction(function()use($source){
    $reader=app(App\Services\Closing\ClosingSource::class);$t=microtime(true);
    $scope=['companies'=>App\Models\Company::whereKey($source->company_id)->get(),'ids'=>[$source->company_id],'source_id'=>$source->id,'environment'=>$source->environment];
    $input=['tab'=>'coa-trend','start'=>'2026-10-01','end'=>'2026-11-30','start_month'=>'2026-10','end_month'=>'2026-11','currency'=>'IDR','coa'=>[],'company_ids'=>$scope['ids'],'trend_mode'=>'consolidated'];
    $data=$reader->load($scope,$input['start'],$input['end'],$input['currency']);
    if(!$data['members'])return ['status'=>'UNAVAILABLE','issues'=>$data['issues']];
    $member=$data['members'][0];$chosen=[];
    foreach(['at_Revenues'=>1,'at_Expenses'=>2] as $type=>$maximum){$count=0;
        foreach($member['accounts'] as $a)if($a['basis']==='movement'&&$a['type']===$type&&$count<$maximum){$chosen[$a['code']]=$a;$count++;}
    }
    $input['coa']=array_column($chosen,'key');
    $report=app(App\Services\Closing\ClosingReport::class)->build($data,$input);
    $independent=[];
    foreach($reader->rows($member['snapshot'],'JournalEntries') as $j){
        $date=substr($j['ReferenceDate'],0,10);if($date<$input['start']||$date>$input['end'])continue;
        foreach($j['JournalEntryLines'] as $line){if(!isset($chosen[$line['AccountCode']]))continue;$a=$chosen[$line['AccountCode']];$month=substr($date,0,7);
            $amount=$a['sign']===1?bcsub((string)$line['Debit'],(string)$line['Credit'],4):bcsub((string)$line['Credit'],(string)$line['Debit'],4);
            $independent[$a['key']][$month]=bcadd($independent[$a['key']][$month]??'0',$amount,4);
        }
    }
    $checks=[];
    foreach($chosen as $a)foreach($report['periods'] as $month){$value=$report['series'][$a['key']][$source->company_id][$month];$raw=$independent[$a['key']][$month]??'0.0000';$checks[]=['coa'=>$a['code'],'period'=>$month,'report'=>$value,'independent_journal_sum'=>$raw,'equal'=>bccomp($value,$raw,4)===0];}
    return ['at'=>gmdate('c'),'status'=>'RETAINED_SOURCE_ARITHMETIC_CHECK_ONLY','snapshot'=>$member['snapshot']->id,'company_id'=>$source->company_id,'source_id'=>$source->id,'environment'=>$source->environment,'period'=>[$input['start'],$input['end']],
        'checks'=>$checks,'pnl_available'=>$report['plReady'],'cash_flow_available'=>$report['cfReady'],'cash_flow_gaps'=>$report['cfIssues'],'pnl_gap_count'=>count($report['plIssues']),
        'official_sap_report_comparison'=>false,'live_sap_http_requests'=>0,'financial_or_sap_mutation'=>false,'elapsed_seconds'=>round(microtime(true)-$t,3)];
});
$out['provenance']='Existing actor with reports.view; DB transaction read only; original signed snapshot integrity; independent raw-journal arithmetic. No new Closing role grant.';
file_put_contents(__DIR__.'/../docs/evidence/closing/2026-12-17/actual-source-check.json',json_encode($out,JSON_PRETTY_PRINT));
echo json_encode($out,JSON_PRETTY_PRINT);
