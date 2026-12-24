<?php
/** Apply user-confirmed classification to the exact44 previously displayed journals only. */
require __DIR__.'/../faros-app/vendor/autoload.php';
$app=require __DIR__.'/../faros-app/bootstrap/app.php';$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
if(PHP_SAPI!=='cli'||!$app->environment('local')||$app->configurationIsCached()||count($argv)!==3||!in_array($argv[2],['--prepare','--apply'],true)){exit(2);}
$actor=App\Models\User::findOrFail($argv[1]);app(App\Services\AccessControl::class)->authorize($actor,'sap.connection.manage');
Illuminate\Support\Facades\Http::preventStrayRequests();
$dir=__DIR__.'/../docs/evidence/closing/2026-12-23/confirmed-closing-01';
if(file_exists($dir.'/configured.json')||config('closing.confirmed_closing_journals')){throw new DomainException('PRESERVE_EXISTING_CONFIRMATIONS');}
$references=json_decode(file_get_contents(__DIR__.'/../docs/evidence/closing/2026-12-23/pnl-journal-reference-01/actual.json'),true,flags:JSON_THROW_ON_ERROR);
$definitions=[];$total=0;
foreach($references['sources']as$reference){
    if(!$reference['journals']){continue;}
    $source=App\Models\SapDataSource::findOrFail($reference['source_id']);
    app(App\Services\Closing\ClosingAccess::class)->authorize($actor,'profit-loss',[$source->company_id]);
    $currency=app(App\Services\Closing\ClosingFactStore::class)->currency($source);
    $input=['tab'=>'profit-loss','start'=>'2026-11-01','end'=>'2026-11-30','currency'=>$currency,'coa'=>[]];
    $data=app(App\Services\Closing\ClosingSource::class)->load(['ids'=>[$source->company_id],'source_id'=>$source->id,'environment'=>$source->environment],$input['start'],$input['end'],$currency,'profit-loss');
    if($data['issues']||count($data['members'])!==1){throw new DomainException('CONFIRMATION_SOURCE_INCOMPLETE');}
    $member=$data['members'][0];
    $report=app(App\Services\Closing\ClosingReport::class)->build($data,$input);
    $expected=[];foreach($reference['journals']as$j){
        if($j['company_db']!==$source->company_db||$j['environment']!==$source->environment||$j['company']!==$member['company']->company_code){throw new DomainException('DISPLAYED_SOURCE_CHANGED');}
        $expected[(string)$j['journal']]=$j['date'];
    }
    $actual=[];foreach($report['plUnprovenJournals']as$j){$actual[(string)$j['journal']]=$j['date'];}
    ksort($expected,SORT_NATURAL);ksort($actual,SORT_NATURAL);
    if($expected!==$actual){throw new DomainException('DISPLAYED_JOURNALS_CHANGED');}
    $journals=[];
    foreach(app(App\Services\Closing\ClosingSource::class)->rows($member['snapshot'],'JournalEntries','2026-10-01')as$payload){
        $id=(string)($payload['JdtNum']??'');if(!isset($expected[$id])){continue;}
        if(substr($payload['ReferenceDate']??'',0,10)!==$expected[$id]||!empty($payload['OriginalJournal'])&&$payload['OriginalJournal']!=='ttClosingBalance'){
            throw new DomainException('CONFIRMATION_NATIVE_TYPE_CONFLICT');
        }
        if(isset($journals[$id])){throw new DomainException('CONFIRMATION_DUPLICATE_JOURNAL');}
        $journals[$id]=['date'=>$expected[$id],'hash'=>app(App\Services\Reconciliation\SnapshotEvidence::class)->hash($payload)];
    }
    ksort($journals,SORT_NATURAL);if(array_keys($journals)!==array_keys($expected)){throw new DomainException('CONFIRMATION_JOURNAL_MISSING');}
    $definitions[$source->id]=['source_id'=>$source->id,'company_id'=>$source->company_id,'source_version'=>$source->version,
        'environment'=>$source->environment,'company_db'=>$source->company_db,
        'finance_reference'=>'USER_ALL_DISPLAYED_NA_JOURNALS_ARE_CLOSING_20261223','journals'=>$journals];
    $total+=count($journals);unset($member,$data,$report);
}
if($total!==44){throw new DomainException('CONFIRMATION_SCOPE_CHANGED');}
if($argv[2]==='--prepare'){
    if(file_exists($dir.'/prepared.json')){exit(3);}
    file_put_contents($dir.'/prepared.json',json_encode($definitions,JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR),LOCK_EX);
    echo json_encode(['prepared_journals'=>$total,'sources'=>count($definitions),'sap_requests'=>0]).PHP_EOL;exit;
}
$prepared=json_decode(file_get_contents($dir.'/prepared.json'),true,flags:JSON_THROW_ON_ERROR);
if($definitions!==$prepared){throw new DomainException('PREPARED_CONFIRMATION_CHANGED');}
$env=fopen($app->environmentFilePath(),'c+');if(!$env||!flock($env,LOCK_EX)){throw new DomainException('PRIVATE_CONFIG_LOCK_REQUIRED');}
try{
    $before=stream_get_contents($env);if(preg_match('/^FAROS_CLOSING_CONFIRMED_JOURNALS\s*=/m',$before)){throw new DomainException('PRESERVE_EXISTING_CONFIRMATIONS');}
    $rules=[];$audit=app(App\Services\AuditTrailService::class);
    foreach($definitions as$id=>$definition){
        $auditId=$audit->append('closing','closing.pnl_closing_journals_confirmed','closing_policy',$id,$actor->id,$definition['company_id'],
            after:['checksum'=>hash('sha256',json_encode($definition,JSON_THROW_ON_ERROR)),'status'=>'USER_CONFIRMED_CLOSING','counts'=>['journals'=>count($definition['journals'])]]);
        $rules[$id]=$definition+['audit_id'=>$auditId];
    }
    config(['closing.confirmed_closing_journals'=>$rules]);
    foreach(array_keys($rules)as$id){app(App\Services\Closing\ClosingPnlClosingPolicy::class)->forSource(App\Models\SapDataSource::findOrFail($id));}
    $line='FAROS_CLOSING_CONFIRMED_JOURNALS=\''.json_encode($rules,JSON_THROW_ON_ERROR|JSON_UNESCAPED_SLASHES|JSON_HEX_APOS).'\'';
    $append=(str_ends_with($before,"\n")?'':PHP_EOL).$line.PHP_EOL;fseek($env,0,SEEK_END);
    if(fwrite($env,$append)!==strlen($append)){throw new DomainException('PRIVATE_CONFIG_WRITE_FAILED');}fflush($env);
    $receipt=['at'=>gmdate('c'),'sources'=>array_map(fn($r)=>['source_id'=>$r['source_id'],'company_db'=>$r['company_db'],
        'journals'=>count($r['journals']),'audit_id'=>$r['audit_id'],'authenticated'=>$audit->authenticate($r['audit_id'])],array_values($rules)),
        'total_journals'=>$total,'owned_setting_sha256'=>hash('sha256',$line),'financial_approval'=>false,'sap_business_or_configuration_writes'=>0];
    file_put_contents($dir.'/configured.json',json_encode($receipt,JSON_PRETTY_PRINT),LOCK_EX);echo json_encode($receipt,JSON_PRETTY_PRINT).PHP_EOL;
}finally{flock($env,LOCK_UN);fclose($env);}
