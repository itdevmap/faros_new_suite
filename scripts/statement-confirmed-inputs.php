<?php
require __DIR__.'/../faros-app/vendor/autoload.php';
$app=require __DIR__.'/../faros-app/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
if(PHP_SAPI!=='cli'||!$app->environment('local')||config('database.connections.mysql.database')!=='faros_phase01_local')throw new RuntimeException('LOCAL_SCOPE_REQUIRED');
Illuminate\Support\Facades\Http::preventStrayRequests();
$dir=__DIR__.'/../docs/evidence/statement-confirmed-inputs/2026-12-12';
$runtime=app(App\Services\Intake\IntakeRuntime::class);
$mode=$argv[1]??'status';
if($mode==='runtime'){
 $locks=[];
 foreach(['.lock','.supervisor.lock'] as $suffix){$f=@fopen($runtime->path().$suffix,'r');$free=!$f||flock($f,LOCK_EX|LOCK_NB);if($f){if($free)flock($f,LOCK_UN);fclose($f);}$locks[$suffix]=$free;}
 echo json_encode(['worker'=>$runtime->worker(),'locks_free'=>!in_array(false,$locks,true)]);exit;
}
$out=['worker'=>$runtime->worker(),'documents'=>[]];
foreach(['9c073e8d-9731-4265-8103-2032fb8e0069'=>[11,'PANIN','xls'],'4a9bb439-3d47-4811-a975-0c7891e1393b'=>[9,'DANAMON','csv']] as $id=>[$accountId,$bank,$format]){
 $i=App\Models\StatementImport::findOrFail($id);$a=app(App\Services\Parsing\StatementParsing::class)->ready($i);
 if($i->company_id!==3||$i->environment!=='Production'||$i->bank_account_id!==$accountId||$i->format!==$format||$a->bank_code!==$bank)throw new RuntimeException('EXACT_SOURCE_SCOPE_REQUIRED');
 $actor=App\Models\User::findOrFail($i->actor_id);
 app(App\Services\AccessControl::class)->authorize($actor,'bank.statement.upload',$i->company_id);
 if($mode==='request'){
  if(!$runtime->worker()['running'])throw new RuntimeException('WORKER_REQUIRED');
  if($bank==='DANAMON'){
   $s=App\Models\BankStatement::where('statement_import_id',$id)->whereIn('status',['draft','changes_requested'])->latest()->first();
   // Existing submitted result is repeat-safe; do not create another financial version.
   if($s){$event=app(App\Services\Parsing\StatementAccountConfirmation::class)->confirm($actor,$s->id);$out['identity_event']=$event;}
  }
  $existing=App\Models\BankStatement::where('statement_import_id',$id)->whereIn('status',['submitted','reviewed','approved'])->exists();
  if(!$existing){$r=app(App\Services\Parsing\StatementParsing::class)->request($actor,$id,['request_key'=>(string)Ramsey\Uuid\Uuid::uuid5(Ramsey\Uuid\Uuid::NAMESPACE_URL,'faros:confirmed-inputs:20261212:'.$id),'mapping'=>$bank==='PANIN'?['mode'=>'auto','date_order'=>'dmy']:['mode'=>'auto']]);}
 }
 $r=App\Models\StatementParseRun::where('statement_import_id',$id)->latest()->firstOrFail();
 $s=App\Models\BankStatement::where('statement_parse_run_id',$r->id)->first();
 $out['documents'][]=['bank'=>$bank,'import_id'=>$id,'run_id'=>$r->id,'status'=>$r->status,'error'=>$r->error_code,'checksum'=>$i->checksum,'date_order'=>$r->mapping['date_order']??'auto','progress'=>app(App\Services\Parsing\ParsingProgress::class)->forRun($r),'statement_id'=>$s?->id,'statement_status'=>$s?->status,'approved_at'=>$s?->approved_at,'approved_snapshots'=>$s?App\Models\ApprovedStatementSnapshot::where('bank_statement_id',$s->id)->count():0];
 if($mode==='verify'){
  $events=App\Models\AuditEvent::whereIn('entity_id',array_filter([$r->id,$s?->id,(string)$a->id]))->whereIn('action',['parse.completed','parse.date_order_confirmed','statement.auto_submitted','statement.account_identity_confirmed'])->get();
  $out['proofs'][$bank]=['source_checksum_valid'=>hash_file('sha256',app(App\Services\Intake\StatementIntake::class)->privatePath($i))===$i->checksum,
   'persisted_source_checks_passed'=>$s?count(array_filter($s->source_checks)):0,'account_number_length'=>strlen($a->account_number),
   'run_count'=>App\Models\StatementParseRun::where('statement_import_id',$id)->count(),
   'events'=>$events->map(fn($e)=>['id'=>$e->id,'action'=>$e->action,'authenticated'=>app(App\Services\AuditTrailService::class)->authenticate($e->id)])->all()];
 }
}
Illuminate\Support\Facades\Http::assertNothingSent();
file_put_contents($dir.'/'.$mode.'.json',json_encode($out,JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR));
echo json_encode($out,JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR);
