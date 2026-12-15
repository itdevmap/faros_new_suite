<?php
require __DIR__.'/../faros-app/vendor/autoload.php';$app=require __DIR__.'/../faros-app/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
if(PHP_SAPI!=='cli'||!$app->environment('local')||config('database.connections.mysql.database')!=='faros_phase01_local')exit(2);
$dir=__DIR__.'/../docs/evidence/parsing-recurrence/2026-12-14';$audit=app(App\Services\AuditTrailService::class);
$ids=['43475295-d915-4965-87b6-e73d21235f44','91956e6d-720c-4359-9634-54e6b4848336','b0fa989c-0612-4706-81a4-880d02e3a87d','f73baeeb-8f10-4c26-a73b-679ef0886a9c'];
if(in_array('--reload',$argv,true)){
 app(App\Services\Intake\ScannerHealth::class)->assertReady();
 $runtime=app(App\Services\Intake\IntakeRuntime::class);
 if(Illuminate\Support\Facades\DB::table('jobs')->whereIn('queue',['intake','parsing'])->exists())throw new RuntimeException('WAIT_FOR_INTAKE_DELIVERY');
 $audit->append('intake','worker.maintenance_reload_requested','intake_worker',after:['reason_code'=>'PARSER_CODE_POLICY_RELOAD']);
 file_put_contents($runtime->path().'.stop','stop',LOCK_EX);$deadline=time()+20;
 do{$state=$runtime->worker();if(!$state['locked']&&!$state['supervised'])break;usleep(250000);}while(time()<$deadline);
 if($state['locked']||$state['supervised'])throw new RuntimeException('COOPERATIVE_STOP_PENDING');
 $state=app(App\Services\Intake\IntakeWorkerControl::class)->startSystem();
 file_put_contents($dir.'/worker-reload.json',json_encode(['at'=>gmdate('c'),'state'=>$state],JSON_PRETTY_PRINT));echo json_encode($state);exit;
}
$out=[];
foreach($ids as $id){
 $i=App\Models\StatementImport::findOrFail($id);
 if($i->company_id!==4)throw new RuntimeException('UNEXPECTED_SOURCE_SCOPE');
 $prior=App\Models\StatementParseRun::where('statement_import_id',$id)->latest()->firstOrFail();
 if(in_array('--confirm-period',$argv,true)&&in_array($id,['b0fa989c-0612-4706-81a4-880d02e3a87d','f73baeeb-8f10-4c26-a73b-679ef0886a9c'],true)){
  $actor=App\Models\User::findOrFail($prior->actor_id);
  $selection=app(App\Services\Parsing\StatementUploadPeriod::class)->record($actor,$i,['start'=>'2026-12-01','end'=>'2026-12-10']);
  $run=app(App\Services\Parsing\StatementParsing::class)->request($actor,$id,['request_key'=>(string)Ramsey\Uuid\Uuid::uuid5(Ramsey\Uuid\Uuid::NAMESPACE_URL,'faros:confirmed-upload-period:'.$selection['event_id'])]);
 }elseif(in_array('--queue',$argv,true)){
  if(App\Models\BankStatement::where('approved_import_id',$id)->exists())throw new RuntimeException('APPROVED_SOURCE_LOCKED');
  $actor=App\Models\User::findOrFail($prior->actor_id);
  $input=['request_key'=>(string)Ramsey\Uuid\Uuid::uuid5(Ramsey\Uuid\Uuid::NAMESPACE_URL,'faros:parsing-policy-recovery:20261214:'.$id)];
  $run=app(App\Services\Parsing\StatementParsing::class)->request($actor,$id,$input);
 }else $run=$prior;
 $data=['import'=>$id,'run'=>$run->id,'status'=>$run->status,'error'=>$run->error_code,'source_checksum'=>$i->checksum,'source_unchanged'=>$i->checksum===hash_file('sha256',app(App\Services\Intake\StatementIntake::class)->privatePath($i)),'mapping_date_order'=>$run->mapping['date_order']??null];
 if($run->status==='completed'){
  $s=App\Models\BankStatement::where('statement_parse_run_id',$run->id)->firstOrFail();
  $proof=app(App\Services\Parsing\StatementEvidence::class)->check($s);
  $data+=['statement'=>$s->id,'statement_status'=>$s->status,'rows'=>count($proof['rows']),'checks'=>$proof['validation']['checks'],'upload_period'=>$proof['result']['upload_period']??null,'approved_at'=>$s->approved_at];
 }
 $out[]=$data;
}
$out=['at'=>gmdate('c'),'items'=>$out,'bank_transactions'=>App\Models\BankTransaction::count(),'migrations'=>Illuminate\Support\Facades\DB::table('migrations')->count()];
file_put_contents($dir.(in_array('--queue',$argv,true)?'/queued.json':'/actual-results.json'),json_encode($out,JSON_PRETTY_PRINT));echo json_encode($out,JSON_PRETTY_PRINT);
