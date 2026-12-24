<?php
/** Read-only authenticated COA evidence and private Finance candidate register for every active source. */
require __DIR__.'/../faros-app/vendor/autoload.php';
$app=require __DIR__.'/../faros-app/bootstrap/app.php';$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
if (PHP_SAPI!=='cli'||!$app->environment('local')||count($argv)!==3||!preg_match('/^\d{4}-(0[1-9]|1[0-2])$/D',$argv[2])) { exit(2); }
$actor=App\Models\User::findOrFail($argv[1]);app(App\Services\AccessControl::class)->authorize($actor,'sap.connection.manage');
Illuminate\Support\Facades\Http::preventStrayRequests();
$dir=__DIR__.'/../docs/evidence/closing/2026-12-22/all-companies-01';
if (is_file($dir.'/metadata-mapping.json')) { exit(3); }
$private='closing-all-companies/finance-mapping-candidates.csv';
$disk=Illuminate\Support\Facades\Storage::disk('local');if ($disk->exists($private)) { throw new DomainException('PRESERVE_EXISTING_PRIVATE_REGISTER'); }
$stream=fopen('php://temp','w+');
fputcsv($stream,['Company','CompanyDB','Source','Period','COA','COA name','Parent','Type','Native group','UDF','Suggested category REVIEW ONLY','Reason','Status','Finance approved category'],escape:'');
$out=['at'=>gmdate('c'),'period'=>$argv[2],'sources'=>[],'sap_http_from_observer'=>0,'automatic_mapping_changes'=>0];
$date=Carbon\CarbonImmutable::parse($argv[2].'-01');
foreach (App\Models\Company::where('is_active',true)->orderBy('company_code')->get() as $company) {
    $sources=App\Models\SapDataSource::where('company_id',$company->id)->where('environment','Production')->where('is_active',true)->get();
    if ($sources->count()!==1) { $out['sources'][]=['company'=>$company->company_code,'status'=>$sources->isEmpty()?'SOURCE_MISSING':'SOURCE_AMBIGUOUS']; continue; }
    $s=$sources->first();app(App\Services\Closing\ClosingAccess::class)->authorize($actor,'profit-loss',[$company->id],true);
    $currency=app(App\Services\Closing\ClosingFactStore::class)->currency($s);
    $data=app(App\Services\Closing\ClosingSource::class)->load(['ids'=>[$company->id],'source_id'=>$s->id,'environment'=>'Production'],$date->toDateString(),$date->endOfMonth()->toDateString(),$currency??'','profit-loss');
    if ($data['issues']) { $out['sources'][]=['company'=>$company->company_code,'source_id'=>$s->id,'issues'=>$data['issues']]; continue; }
    $m=$data['members'][0];$raw=iterator_to_array(app(App\Services\Closing\ClosingSource::class)->rows($m['snapshot'],'ChartOfAccounts'),false);
    $candidates=app(App\Services\Closing\ClosingPnlCandidates::class)->build($raw,$m['profile']);$unmapped=array_filter($candidates,fn($a)=>$a['requires_finance_confirmation']);
    $distribution=[];$cash=[];
    foreach ($raw as $row) {
        if (($row['CashAccount']??null)==='tYES') { $cash[]=$row['Code']; }
        foreach (array_unique([...array_values(config('closing.udf_fields')),'AccountType','CashAccount','U_AA_GROUP_CF']) as $field) {
            $value=!array_key_exists($field,$row)?'(missing)':($row[$field]===null?'(null)':(string)$row[$field]);
            $distribution[$field][$value]=($distribution[$field][$value]??0)+1;
        }
    }
    foreach ($unmapped as $a) {
        $safe=fn($v)=>is_string($v)&&preg_match('/^[=+\-@\t\r]/',$v)?"'".$v:$v;
        fputcsv($stream,array_map($safe,[$company->company_code,$s->company_db,$s->id,$argv[2],$a['account_code'],$a['account_name'],$a['parent_account'],$a['account_type'],json_encode($a['native_group']),json_encode($a['udf']),$a['recommendation'],$a['reason'],'UNMAPPED','']),escape:'');
    }
    $facts=app(App\Services\Closing\ClosingFactStore::class)->current($s);
    $out['sources'][]=['company'=>$company->company_code,'company_db'=>$s->company_db,'source_id'=>$s->id,'version'=>$s->version,'environment'=>$s->environment,'currency'=>$currency,'facts_at'=>$facts?->collected_at?->toIso8601String(),'coa_count'=>count($raw),'cash_accounts'=>count($cash),'candidates'=>count($candidates),'unmapped_candidates'=>count($unmapped),'distribution'=>$distribution,'classification_changes'=>0];
    echo json_encode(['company'=>$company->company_code,'coa'=>count($raw),'cash_accounts'=>count($cash),'unmapped_candidates'=>count($unmapped)]).PHP_EOL;
}
rewind($stream);$body=stream_get_contents($stream);fclose($stream);$disk->put($private,$body);
$out['private_register']=$private;$out['private_register_sha256']=hash('sha256',$body);
$out['audit_id']=app(App\Services\AuditTrailService::class)->append('closing','closing.metadata_mapping_checked','closing_evidence',actorId:$actor->id,after:['checksum'=>hash('sha256',json_encode($out,JSON_THROW_ON_ERROR)),'status'=>'FINANCE_MAPPING_REVIEW_REQUIRED','counts'=>['companies'=>count($out['sources'])]]);
$out['authenticated']=app(App\Services\AuditTrailService::class)->authenticate($out['audit_id']);
file_put_contents($dir.'/metadata-mapping.json',json_encode($out,JSON_PRETTY_PRINT|JSON_UNESCAPED_SLASHES),LOCK_EX);
