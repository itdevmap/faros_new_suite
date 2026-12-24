<?php
/** Narrow read-only triage of a newly observed scheduler blocker; no cursor/state changes. */
require __DIR__.'/../faros-app/vendor/autoload.php';$app=require __DIR__.'/../faros-app/bootstrap/app.php';$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
if(PHP_SAPI!=='cli'||!$app->environment('local')||count($argv)!==2){exit(2);}
$actor=App\Models\User::findOrFail($argv[1]);app(App\Services\AccessControl::class)->authorize($actor,'sap.connection.manage');$out=[];
foreach(App\Models\ClosingAutomaticSource::where('enabled',true)->where('reason_code','CLOSING_SYNC_CURSOR_INVALID')->get() as $row){
    $s=App\Models\SapDataSource::findOrFail($row->sap_data_source_id);app(App\Services\Closing\ClosingAccess::class)->authorize($actor,'cash-flow',[$s->company_id],true);$cursor=$row->state['cursor']??null;
    if(!is_int($cursor)||$cursor<0){$out[]=['source_id'=>$s->id,'code'=>'LOCAL_CURSOR_SHAPE_INVALID'];continue;}
    $body=app(App\Services\Sap\SapClient::class)->session($s,fn($client)=>App\Support\DecimalJson::decode($client->send($s,'GET','JournalEntries',['$select'=>'JdtNum,ReferenceDate','$orderby'=>'JdtNum asc','$filter'=>'JdtNum gt '.$cursor,'$top'=>50],50)->body()));
    $last=$cursor;$issues=[];
    foreach($body['value']??[] as $j){$id=$j['JdtNum']??null;$date=substr($j['ReferenceDate']??'',0,10);$d=DateTimeImmutable::createFromFormat('!Y-m-d',$date);$reasons=[];if(!is_int($id)){$reasons[]='ID_TYPE';}elseif($id<=$last){$reasons[]='ID_ORDER';}if(!$d||$d->format('Y-m-d')!==$date){$reasons[]='DATE_SHAPE';}elseif($date>now('Asia/Jakarta')->toDateString()){$reasons[]='FUTURE_POSTING_DATE';}if($reasons){$issues[]=['journal_id'=>$id,'posting_date'=>$date,'reasons'=>$reasons];}if(is_int($id)){$last=$id;}}
    $out[]=['source_id'=>$s->id,'company_id'=>$s->company_id,'version'=>$s->version,'cursor'=>$cursor,'rows'=>count($body['value']??[]),'more_pages'=>isset($body['@odata.nextLink'])||isset($body['odata.nextLink']),'issues'=>$issues,'sap_business_writes'=>0,'cursor_changed_by_audit'=>false];
}
$file=__DIR__.'/../docs/evidence/closing/2026-12-22/detail-01/cursor-triage.json';if(is_file($file)){exit(3);}file_put_contents($file,json_encode(['at'=>gmdate('c'),'sources'=>$out],JSON_PRETTY_PRINT|JSON_UNESCAPED_SLASHES),LOCK_EX);echo json_encode($out).PHP_EOL;
