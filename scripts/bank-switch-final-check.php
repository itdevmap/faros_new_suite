<?php
/** Final SELECT-only provenance, signed state/audit and schema verification. */
if(PHP_SAPI!=='cli'){exit(1);}$testing=in_array('--testing',$argv,true);if($testing){putenv('APP_ENV=testing');}$root=dirname(__DIR__);require $root.'/faros-app/vendor/autoload.php';$app=require $root.'/faros-app/bootstrap/app.php';$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
$out=['captured_at_utc'=>gmdate('c'),'environment'=>$app->environment(),'checks'=>[]];$start=microtime(true);$pdo=null;
try{
 if($testing){App\Services\TestDatabaseGuard::assertSafe($app->environment(),config('database.connections.mysql'),$app->configurationIsCached());}
 elseif(!$app->environment('local')||config('database.connections.mysql.host')!=='127.0.0.1'||config('database.connections.mysql.database')!=='faros_phase01_local'){throw new DomainException('EXACT_LOCAL_TARGET_REQUIRED');}
 $pdo=Illuminate\Support\Facades\DB::connection()->getPdo();$pdo->exec('SET TRANSACTION READ ONLY');$pdo->beginTransaction();
 $out['migrations']=Illuminate\Support\Facades\DB::table('migrations')->count();$out['tables']=count(Illuminate\Support\Facades\DB::select('SHOW TABLES'));$out['checks']['additive_schema']=$out['migrations']===28&&$out['tables']===64;
 if(!$testing){
  $snapshot=App\Models\ApprovedStatementSnapshot::where('company_id',1)->where('environment','Testing')->orderByDesc('approved_at')->firstOrFail();$statement=App\Models\BankStatement::findOrFail($snapshot->bank_statement_id);$proof=app(App\Services\Parsing\StatementEvidence::class)->check($statement);
  $tx=App\Models\BankTransaction::where('company_id',1)->where('environment','Testing')->get();$bank=app(App\Services\Reconciliation\BankReconciliation::class)->bankBatch($tx,$statement->period_end);
  $out['canonical_transactions']=$tx->count();$out['verified_source_rows']=count($proof['rows']);$out['checks']['canonical_provenance']=$tx->count()===259&&count($bank)===259&&count($proof['rows'])===259;
  $states=App\Models\BankMatchCurrent::whereIn('bank_transaction_id',$tx->pluck('id'))->get();app(App\Services\Reconciliation\BankMatchingState::class)->verifyMany($states);$out['checks']['all_current_states_authenticated']=$states->count()===259;
  $tasks=App\Models\ReconciliationTask::where('company_id',1)->where('sap_data_source_id',1)->get();app(App\Services\Reconciliation\ReconciliationTasks::class)->verifyMany($tasks);$out['authenticated_tasks']=$tasks->count();$out['checks']['all_actual_tasks_authenticated']=true;
  $out['states']=$states->groupBy('matching_status')->map->count()->all();$out['actual_financial_counts']=['cases'=>App\Models\ReconciliationCase::where('sap_data_source_id',1)->count(),'allocations'=>App\Models\BankAllocation::where('sap_data_source_id',1)->count(),'approved_snapshots'=>App\Models\ReconciliationSnapshot::where('sap_data_source_id',1)->count()];
  $contract=app(App\Services\Sap\SapMetadata::class)->current(App\Models\SapDataSource::findOrFail(1));$out['checks']['current_source_metadata_authenticated']=$contract!==null;
 }
 $head=Illuminate\Support\Facades\DB::table('audit_streams')->where('id',1)->first();$previous=str_repeat('0',64);$sequence=0;$valid=true;
 foreach(Illuminate\Support\Facades\DB::table('audit_events')->orderBy('sequence')->lazyById(1000,'sequence') as $e){if($e->sequence!==++$sequence||$e->prev_hash!==$previous||!app(App\Services\AuditTrailService::class)->authenticateRecord($e)){$valid=false;break;}$previous=$e->event_hash;}
 $out['audit']=['authenticated_events'=>$sequence,'valid'=>$valid&&$head&&$head->sequence===$sequence&&hash_equals($head->head_hash,$previous),'method'=>'Consistent read-only snapshot, complete raw-event HMAC/sequence/head verification'];$out['checks']['audit_chain']=$out['audit']['valid'];$pdo->rollBack();
 if(!$testing){$out['reconciliation_worker']=app(App\Services\Reconciliation\ReconciliationRuntime::class)->worker();$out['intake_worker']=app(App\Services\Intake\IntakeRuntime::class)->worker();}
}catch(Throwable $e){if($pdo&&$pdo->inTransaction()){$pdo->rollBack();}$out['failure']=['class'=>get_class($e),'file'=>basename($e->getFile()),'line'=>$e->getLine(),'reason_code'=>$e instanceof DomainException&&preg_match('/^[A-Z0-9_]+$/D',$e->getMessage())?$e->getMessage():'FINAL_CHECK_REFUSED'];}
$out['seconds']=round(microtime(true)-$start,3);$out['peak_bytes']=memory_get_peak_usage(true);file_put_contents($root.'/docs/evidence/bank-switch-performance/2026-11-19/final-'.($testing?'testing':'local').'.json',json_encode($out,JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR));echo json_encode($out,JSON_THROW_ON_ERROR)."\n";exit(isset($out['failure'])||in_array(false,$out['checks'],true)?1:0);
