<?php
require __DIR__.'/../faros-app/vendor/autoload.php';$app=require __DIR__.'/../faros-app/bootstrap/app.php';$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
if(PHP_SAPI!=='cli'||!$app->environment('local')||config('database.connections.mysql.database')!=='faros_phase01_local')exit(2);
Illuminate\Support\Facades\Http::preventStrayRequests();
$i=App\Models\StatementImport::findOrFail('48780d22-b8d5-4239-aa0c-969e5048d22d');$a=App\Models\BankAccount::findOrFail($i->bank_account_id);$actor=App\Models\User::findOrFail($i->actor_id);app(App\Services\AccessControl::class)->authorize($actor,'bank.statement.upload',$i->company_id);
if($i->company_id!==3||$i->bank_account_id!==10||$i->environment!=='Production'||$a->bank_code!=='MAYBANK'||$i->format!=='csv')throw new RuntimeException('EXACT_SCOPE_REQUIRED');
$mode=$argv[1]??'audit';$dir=__DIR__.'/../docs/evidence/maybank-48780d22/2026-12-13';
if(in_array($mode,['dry','request','status'],true)){
 if($i->checksum!=='18815e9c79ba7157140d4c6d5d72565b32c239d1878a6248a3cfcaa6941a4770')throw new RuntimeException('SOURCE_CHECKSUM_CHANGED');
 app(App\Services\Parsing\StatementParsing::class)->ready($i);
 $mapping=['mode'=>'auto','layout'=>App\Services\Parsing\MaybankCsvLayout::NAME,'layout_confirmed'=>true];
 if($mode==='dry'){
  $r=app(App\Services\Parsing\StatementParser::class)->parse(app(App\Services\Intake\StatementIntake::class)->privatePath($i),'csv',$mapping+['inventory_errors'=>true],static fn()=>null);
  $out=['rows'=>count($r['rows']),'validation'=>app(App\Services\Parsing\StatementValidation::class)->check($a,$r,$r['rows'],$i->checksum),'period'=>[$r['metadata']['period_start'],$r['metadata']['period_end']],'date'=>$r['rows'][0]['date']??null,'source_unchanged'=>hash_file('sha256',app(App\Services\Intake\StatementIntake::class)->privatePath($i))===$i->checksum];
 }else{
  if($mode==='request'){
   if(!app(App\Services\Intake\IntakeRuntime::class)->worker()['running'])throw new RuntimeException('WORKER_REQUIRED');
   $run=app(App\Services\Parsing\StatementParsing::class)->request($actor,$i->id,['request_key'=>(string)Ramsey\Uuid\Uuid::uuid5(Ramsey\Uuid\Uuid::NAMESPACE_URL,'faros:maybank-confirmed-23:20261213:'.$i->id),'mapping'=>$mapping]);
  }else $run=App\Models\StatementParseRun::where('statement_import_id',$i->id)->latest()->firstOrFail();
  $statement=App\Models\BankStatement::where('statement_parse_run_id',$run->id)->first();
  $events=App\Models\AuditEvent::whereIn('entity_id',array_filter([$run->id,$statement?->id]))->whereIn('action',['parse.layout_confirmed','parse.completed','statement.auto_submitted'])->get();
  $out=['run_id'=>$run->id,'status'=>$run->status,'error'=>$run->error_code,'progress'=>app(App\Services\Parsing\ParsingProgress::class)->forRun($run),
   'statement_id'=>$statement?->id,'statement_status'=>$statement?->status,'approved_at'=>$statement?->approved_at,
   'approved_snapshots'=>$statement?App\Models\ApprovedStatementSnapshot::where('bank_statement_id',$statement->id)->count():0,
   'inventory'=>app(App\Services\Parsing\RowInventory::class)->counts($run->id),'runs'=>App\Models\StatementParseRun::where('statement_import_id',$i->id)->count(),
   'source_unchanged'=>hash_file('sha256',app(App\Services\Intake\StatementIntake::class)->privatePath($i))===$i->checksum,
   'events'=>$events->map(fn($e)=>['id'=>$e->id,'action'=>$e->action,'authenticated'=>app(App\Services\AuditTrailService::class)->authenticate($e->id)])->all()];
 }
 Illuminate\Support\Facades\Http::assertNothingSent();file_put_contents($dir.'/'.$mode.'.json',json_encode($out,JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR));echo json_encode($out,JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR);exit;
}
$path=app(App\Services\Intake\StatementIntake::class)->privatePath($i);$bytes=file_get_contents($path);
$runs=App\Models\StatementParseRun::where('statement_import_id',$i->id)->latest()->get();
$out=['import_id'=>$i->id,'scan'=>$i->scan_status,'source_checksum'=>$i->checksum,'source_unchanged'=>hash('sha256',$bytes)===$i->checksum,'worker'=>app(App\Services\Intake\IntakeRuntime::class)->worker(),
 'runs'=>$runs->map(fn($r)=>['id'=>$r->id,'status'=>$r->status,'error'=>$r->error_code])->all(),'grid'=>[]];
$grid=app(App\Services\Parsing\SourceExtractor::class)->extract($path,'csv',[],static fn()=>null)['grid'];
$out['candidate_financial_fields']=[];
foreach([8,9,16,17,22] as $index){$value=trim($grid[0]['cells'][$index]??'');if(preg_match('/^(?:\d{1,3}(?:,\d{3})*|\d+)?\.\d{2}$/D',$value))$out['candidate_financial_fields'][$index]=str_starts_with($value,'.')?'0'.$value:$value;}
foreach($grid as $row){$cells=[];foreach($row['cells'] as $n=>$cell){$shape=preg_replace('/[0-9]/','#',preg_replace('/[A-Za-z]/','x',$cell));$cells[]=['index'=>$n,'shape'=>$shape,'safe_literal'=>in_array(trim($cell),['Current Account','IDR','SERVICE CHARGE','D','C','DR','CR','DB'],true)?trim($cell):null,'account_match'=>preg_replace('/\D/','',$cell)===$a->account_number,'date'=>preg_match('/^\d{1,4}[\/-]\d{1,2}[\/-]\d{1,4}$/D',trim($cell))?trim($cell):null];}$out['grid'][]=['source_row'=>$row['source_row'],'cells'=>$cells];}
$dir=__DIR__.'/../docs/evidence/maybank-48780d22/2026-12-13';if(!is_dir($dir))mkdir($dir,0700,true);file_put_contents($dir.'/audit.json',json_encode($out,JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR));echo json_encode($out,JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR);
