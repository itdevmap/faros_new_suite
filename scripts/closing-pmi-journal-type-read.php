<?php
/** Two metadata-confirmed SAP entity GETs only; never posts or edits a business document. */
require __DIR__.'/../faros-app/vendor/autoload.php';
$app=require __DIR__.'/../faros-app/bootstrap/app.php';$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
if(PHP_SAPI!=='cli'||!$app->environment('local')||!in_array(count($argv),[2,3],true)||isset($argv[2])&&$argv[2]!=='collection'){exit(2);}
$actor=App\Models\User::findOrFail($argv[1]);$c=App\Models\Company::where('company_code','PMI')->where('is_active',true)->sole();
$s=App\Models\SapDataSource::where('company_id',$c->id)->where('environment','Production')->where('is_active',true)->sole();
app(App\Services\AccessControl::class)->authorize($actor,'sap.connection.manage');app(App\Services\Closing\ClosingAccess::class)->authorize($actor,'profit-loss',[$c->id],true);
$facts=app(App\Services\Closing\ClosingFactStore::class)->current($s)->facts;
$props=$facts['schema']['entities']['JournalEntries']['properties']??[];
foreach(['JdtNum','OriginalJournal','DocumentType','ReferenceDate']as$field){if(!isset($props[$field])){throw new DomainException('CONFIRMED_METADATA_REQUIRED');}}
$path=__DIR__.'/../docs/evidence/closing/2026-12-23/pmi-name-mapping-01/journal-type-live-read'.(isset($argv[2])?'-collection':'').'.json';if(file_exists($path)){exit(3);}
$out=['at'=>gmdate('c'),'source_id'=>$s->id,'source_version'=>$s->version,'environment'=>$s->environment,'company_db'=>$s->company_db,'rows'=>[],'sap_business_writes'=>0];
try{
    $out['rows']=app(App\Services\Sap\SapClient::class)->session($s,function($client)use($s){
        $p=App\Support\DecimalJson::decode($client->send($s,'GET','JournalEntries',['$select'=>'JdtNum,ReferenceDate,OriginalJournal,DocumentType','$filter'=>'JdtNum eq 364141 or JdtNum eq 368126','$top'=>2,'$orderby'=>'JdtNum'])->body());
        return array_map(fn($row)=>array_intersect_key($row,array_flip(['JdtNum','ReferenceDate','OriginalJournal','DocumentType'])),$p['value']??[]);});
}catch(DomainException$e){$out['code']=preg_match('/^[A-Z0-9_]{1,100}$/D',$e->getMessage())?$e->getMessage():'READ_UNAVAILABLE';}
file_put_contents($path,json_encode($out,JSON_PRETTY_PRINT),LOCK_EX);echo json_encode($out,JSON_PRETTY_PRINT).PHP_EOL;
