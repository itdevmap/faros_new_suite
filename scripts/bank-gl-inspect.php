<?php
/** Retained local SAP evidence only; no SAP transport, allocation or approval. */
if(PHP_SAPI!=='cli')exit(1);$root=dirname(__DIR__);require $root.'/faros-app/vendor/autoload.php';$app=require $root.'/faros-app/bootstrap/app.php';$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
try{
 $c=config('database.connections.mysql');if(!$app->environment('local')||$app->configurationIsCached()||$c['host']!=='127.0.0.1'||(int)$c['port']!==3307||$c['database']!=='faros_phase01_local')throw new DomainException('EXACT_LOCAL_REQUIRED');
 $actor=App\Models\User::findOrFail(4);app(App\Services\AccessControl::class)->authorize($actor,'bank.match.view',1);$engine=app(App\Services\Reconciliation\BankReconciliation::class);$out=['at'=>gmdate('c'),'migrations'=>Illuminate\Support\Facades\DB::table('migrations')->count(),'accounts'=>[]];
 foreach(App\Models\BankAccount::where('company_id',1)->where('environment','Testing')->where('is_active',true)->get() as $account){
  $snap=App\Models\SapSnapshot::where('sap_data_source_id',$account->sap_data_source_id)->orderByDesc('captured_at')->first();if(!$snap)continue;
  $e=app(App\Services\Reconciliation\SnapshotEvidence::class)->readFinancial($snap->id,['JournalEntries','ChartOfAccounts'],$snap->period_end);$lines=$engine->lines($e,$account,$snap->period_end);$row=['account_id'=>$account->id,'currency'=>$account->currency_code,'snapshot_id'=>$snap->id,'snapshot_window'=>[$snap->period_start,$snap->period_end],'coverage'=>$e['coverage'],'activity_start'=>app(App\Services\Reconciliation\SapActivityWindow::class)->start($e),'bank_gl_lines'=>count($lines),'statements'=>[]];
  foreach(App\Models\ApprovedStatementSnapshot::where('bank_account_id',$account->id)->orderByDesc('period_end')->limit(8)->get() as $s){try{$result=$engine->compare($account->id,$snap->id,$s->id,$s->period_end);$row['statements'][]=['id'=>$s->id,'window'=>[$s->period_start,$s->period_end],'result'=>$result];}catch(DomainException $x){$row['statements'][]=['id'=>$s->id,'window'=>[$s->period_start,$s->period_end],'reason'=>$x->getMessage()];}}
  $out['accounts'][]=$row;
 }
 $out['status']='INSPECTED';file_put_contents($root.'/docs/evidence/bank-gl/2026-11-22/inspection.json',json_encode($out,JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR));echo json_encode($out,JSON_THROW_ON_ERROR).PHP_EOL;
}catch(Throwable $e){echo json_encode(['status'=>'BLOCKED','class'=>get_class($e),'line'=>$e->getLine(),'reason'=>$e instanceof DomainException&&preg_match('/^[A-Z0-9_]+$/D',$e->getMessage())?$e->getMessage():'REDACTED']).PHP_EOL;exit(1);}
