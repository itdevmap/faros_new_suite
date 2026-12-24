<?php
require __DIR__.'/../faros-app/vendor/autoload.php';$app=require __DIR__.'/../faros-app/bootstrap/app.php';$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();if(PHP_SAPI!=='cli'||!$app->environment('local')||count($argv)!==2)exit(2);
$actor=App\Models\User::findOrFail($argv[1]);$dir=__DIR__.'/../docs/evidence/closing/2026-12-17/automatic-01';$path=$dir.'/published-facts.json';if(file_exists($path))exit(3);$out=[];
foreach(App\Models\SapDataSource::where('is_active',true)->get()as$s){
 $p=json_decode(file_get_contents($dir.'/discovery-source-'.$s->id.'-retry-3.json'),true,flags:JSON_THROW_ON_ERROR);$id=$p['private_artifact_id'];if(!Illuminate\Support\Str::isUuid($id))throw new DomainException('INVALID_ARTIFACT');
 $encrypted=Illuminate\Support\Facades\Storage::disk('local')->get('closing-automatic/'.$id.'.enc');$e=App\Models\AuditEvent::findOrFail($p['audit_id']);
 if(!app(App\Services\AuditTrailService::class)->authenticate($e->id)||$e->entity_id!==$id||($e->after_data['checksum']??null)!==hash('sha256',$encrypted))throw new DomainException('INVALID_ARTIFACT');
 $facts=json_decode(Illuminate\Support\Facades\Crypt::decryptString($encrypted),true,flags:JSON_THROW_ON_ERROR);$stored=app(App\Services\Closing\ClosingFactStore::class)->publish($actor,$s,$facts);
 $row=['source_id'=>$s->id,'company_id'=>$s->company_id,'environment'=>$s->environment,'company_db'=>$s->company_db,'version'=>$s->version,'facts_id'=>$stored->id,'sap_version'=>$facts['sap_version'],'first_journal_date'=>$facts['first_journal_date'],'last_journal_date'=>$facts['last_journal_date'],'journal_id_watermark'=>$facts['journal_id_watermark'],'reads'=>[]];
 foreach($facts['reads']as$name=>$read){$row['reads'][$name]=array_intersect_key($read,array_flip(['status','reason','method']));if(isset($read['body']['value']))$row['reads'][$name]['count']=count($read['body']['value']);if($name==='CompanyService_GetAdminInfo')$row['currencies']=array_intersect_key($read['body']??[],array_flip(['LocalCurrency','SystemCurrency','ChartofAccountsTemplate']));if(in_array($name,['U_GROUP_CASHFLOW','JournalEntryDocumentTypes']))$row['reads'][$name]['rows']=$read['body']['value']??[];}
 $row['udf_metadata_count']=count($facts['udf_and_cash_items']['UserFieldsMD']??[]);$row['cash_flow_line_item_count']=count($facts['udf_and_cash_items']['CashFlowLineItems']??[]);
 $row['cash_flow_item_sample']=array_slice($facts['udf_and_cash_items']['CashFlowLineItems']??[],0,2);$out[]=$row;
}
file_put_contents($path,json_encode($out,JSON_PRETTY_PRINT|JSON_UNESCAPED_SLASHES));echo json_encode(array_map(fn($r)=>array_intersect_key($r,array_flip(['source_id','currencies','reads'])),$out),JSON_PRETTY_PRINT|JSON_UNESCAPED_SLASHES);
