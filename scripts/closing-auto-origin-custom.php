<?php
require __DIR__.'/../faros-app/vendor/autoload.php';$app=require __DIR__.'/../faros-app/bootstrap/app.php';$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();if(PHP_SAPI!=='cli'||!$app->environment('local')||count($argv)!==3)exit(2);
$actor=App\Models\User::findOrFail($argv[1]);$s=App\Models\SapDataSource::findOrFail($argv[2]);app(App\Services\Closing\ClosingAccess::class)->authorize($actor,'coa-trend',[$s->company_id],true);app(App\Services\AccessControl::class)->authorize($actor,'sap.connection.manage');
$snap=App\Models\SapSnapshot::where('sap_data_source_id',$s->id)->where('period_start','<=','2026-10-01')->where('period_end','>=','2026-11-30')->orderByDesc('captured_at')->firstOrFail();$unknown=[];
foreach(app(App\Services\Closing\ClosingSource::class)->rows($snap,'JournalEntries')as$j){if(($j['OriginalJournal']??null)===null&&substr($j['ReferenceDate'],0,10)>='2026-10-01'&&substr($j['ReferenceDate'],0,10)<='2026-11-30'){$unknown[]=$j;break;}}
$out=['source_id'=>$s->id,'source_version'=>$s->version,'at'=>gmdate('c'),'retained_unknown_sample_count'=>count($unknown)];
$read=app(App\Services\Sap\SapClient::class)->session($s,function($c)use($s,$unknown){$o=[];
 if($unknown){$id=$unknown[0]['JdtNum'];$reply=App\Support\DecimalJson::decode($c->send($s,'GET','JournalEntries',['$filter'=>'JdtNum eq '.(int)$id,'$select'=>'JdtNum,ReferenceDate,OriginalJournal,Original,DocumentType'])->body());$o['origin_sample']=$reply['value']??null;}
 $o['custom_udf_metadata']=app(App\Services\Closing\ClosingReadApi::class)->collection($c,$s,'UserFieldsMD',['$filter'=>"Name eq 'AA_CF_GROUP' or Name eq 'AA_GROUP_CF'"]);
 return$o;});
$out+=$read;$dir=__DIR__.'/../docs/evidence/closing/2026-12-17/automatic-01';$file=$dir.'/origin-custom-source-'.$s->id.'.json';if(file_exists($file))exit(3);file_put_contents($file,json_encode($out,JSON_PRETTY_PRINT|JSON_UNESCAPED_SLASHES));echo json_encode(['source_id'=>$s->id,'sample_count'=>count($read['origin_sample']??[]),'live_origin'=>$read['origin_sample'][0]['OriginalJournal']??null,'metadata_count'=>count($read['custom_udf_metadata'])]);
