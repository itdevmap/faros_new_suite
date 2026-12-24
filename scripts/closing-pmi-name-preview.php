<?php
/** Authenticated mirror preview only; no SAP request, policy application or journal edit. */
require __DIR__.'/../faros-app/vendor/autoload.php';
$app=require __DIR__.'/../faros-app/bootstrap/app.php';$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
if(PHP_SAPI!=='cli'||!$app->environment('local')||count($argv)!==2){exit(2);}
Illuminate\Support\Facades\Http::preventStrayRequests();
$actor=App\Models\User::findOrFail($argv[1]);$c=App\Models\Company::where('company_code','PMI')->where('is_active',true)->sole();
$s=App\Models\SapDataSource::where('company_id',$c->id)->where('environment','Production')->where('is_active',true)->sole();
app(App\Services\Closing\ClosingAccess::class)->authorize($actor,'profit-loss',[$c->id]);
$scope=['ids'=>[$c->id],'source_id'=>$s->id,'environment'=>$s->environment];
$input=['tab'=>'profit-loss','start_month'=>'2026-11','end_month'=>'2026-11','start'=>'2026-11-01','end'=>'2026-11-30','company_ids'=>[$c->id],'currency'=>'IDR','coa'=>[],'trend_mode'=>'consolidated','interval'=>'monthly'];
$data=app(App\Services\Closing\ClosingSource::class)->load($scope,$input['start'],$input['end'],$input['currency'],'profit-loss');
if($data['issues']||count($data['members'])!==1){throw new DomainException('PREVIEW_SOURCE_INCOMPLETE');}
$m=&$data['members'][0];$m['profile']['pl_name_policy']=['finance_reference'=>'USER_PMI_ACCOUNT_NAMES_VALID_20261223'];
$m['profile']['accounts']=config('closing.profiles.'.$s->id.'.accounts',[]);
foreach($m['accounts'] as &$a){if(!array_key_exists('pl_group',$m['profile']['accounts'][$a['code']]??[])){$a['group']=null;}}unset($a);
[$m['accounts'],$m['profile']]=app(App\Services\Closing\ClosingPnlNamePolicy::class)->resolve($m['accounts'],$m['profile']);
$report=app(App\Services\Closing\ClosingReport::class)->build($data,$input);$counts=[];$unknown=[];$mapped=[];
foreach($m['accounts']as$a){if(in_array($a['type'],['at_Revenues','at_Expenses'],true)){$counts[$a['group']??'UNMAPPED']=($counts[$a['group']??'UNMAPPED']??0)+1;$mapped[]=['code'=>$a['code'],'name'=>$a['name'],'parent'=>$a['parent'],'group'=>$a['group']];}}
foreach(app(App\Services\Closing\ClosingSource::class)->lines($m,$input['end'],$input['start'])as$line){
    if(!isset($m['accounts'][$line['code']])||!$m['accounts'][$line['code']]['group']||$line['original_journal']!==null&&$line['original_journal']!==''){continue;}
    $unknown[$line['journal']]=['journal'=>$line['journal'],'date'=>$line['date'],'document_type'=>$line['document_type']];
}
$private='closing-pmi-name-mapping-20261223/preview.json';$disk=Illuminate\Support\Facades\Storage::disk('local');
if($disk->exists($private)){throw new DomainException('PRESERVE_PREVIEW');}
$disk->put($private,json_encode(['accounts'=>$mapped,'unknown_journals'=>array_values($unknown),'report'=>$report],JSON_THROW_ON_ERROR));
$out=['at'=>gmdate('c'),'source_id'=>$s->id,'company_id'=>$c->id,'counts'=>$counts,'posted_account_blockers'=>count(array_filter($report['plIssues'],fn($x)=>str_contains($x,'COA '))),
    'journal_type_blockers'=>count($unknown),'pl_ready'=>$report['plReady'],'private_evidence'=>$private,'configuration_changes'=>0,'sap_requests'=>0];
file_put_contents(__DIR__.'/../docs/evidence/closing/2026-12-23/pmi-name-mapping-01/preview.json',json_encode($out,JSON_PRETTY_PRINT),LOCK_EX);echo json_encode($out,JSON_PRETTY_PRINT).PHP_EOL;
