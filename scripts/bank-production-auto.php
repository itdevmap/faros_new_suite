<?php
require __DIR__.'/../faros-app/vendor/autoload.php';$app=require __DIR__.'/../faros-app/bootstrap/app.php';$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
if(PHP_SAPI!=='cli'||!app()->environment('local')||config('database.connections.mysql.database')!=='faros_phase01_local')exit(2);
Illuminate\Support\Facades\Http::preventStrayRequests();$actor=App\Models\User::findOrFail(4);$access=app(App\Services\AccessControl::class);$access->authorize($actor,'bank.match.view',1);$a=App\Models\BankAccount::where('company_id',1)->where('sap_data_source_id',2)->where('environment','Production')->findOrFail(3);
$mode=$argv[1]??'status';if(!in_array($mode,['status','baseline','enable','request','verify','disable'],true))exit(2);
$svc=app(App\Services\Reconciliation\BankMatchingAutomation::class);
if($mode==='enable'){$prior=$svc->policy();$svc->configure($actor,true,$prior['definition']['maximum_per_transaction']??null,true);}
if($mode==='disable'){$prior=$svc->policy();$svc->configure($actor,$prior['definition']['enabled']??false,$prior['definition']['maximum_per_transaction']??null,false);}
$p=$svc->policy();$run=App\Models\BankMatchingRun::where('bank_account_id',$a->id)->orderByDesc('generation')->first();
if($mode==='request'){
 $s=App\Models\SapSnapshot::where('company_id',1)->where('sap_data_source_id',2)->where('environment','Production')->orderByDesc('period_end')->orderByDesc('captured_at')->firstOrFail();
 $run=$svc->request($actor,3,$s->id,$s->period_end);
}
$out=['source'=>2,'account'=>3,'production_switch'=>config('sap.production_enabled'),'automatic_flag'=>config('v2.automatic_approval'),'policy'=>$p?['id'=>$p['event']->id,'enabled'=>$p['definition']['enabled'],'executor'=>$p['definition']['executor_id'],'production_exact'=>$p['definition']['production_exact_approval']??false]:null,'available'=>$svc->available(2),'run'=>$run?$run->only(['id','actor_id','status','generation','sap_snapshot_id','cutoff','total','processed','source_version']):null,'automation'=>$run?$svc->state($run->id):null,'sync_pending'=>App\Models\SapSyncRun::where('sap_data_source_id',2)->whereIn('status',['queued','running'])->get(['id','status','updated_at'])->toArray(),'states'=>App\Models\BankMatchCurrent::where('bank_account_id',3)->selectRaw('matching_status,workflow_status,count(*) as total')->groupBy('matching_status','workflow_status')->get()->toArray(),'cases'=>App\Models\ReconciliationCase::where('bank_account_id',3)->selectRaw('status,count(*) as total')->groupBy('status')->get()->toArray(),'final_allocations'=>App\Models\BankAllocation::whereIn('bank_transaction_id',App\Models\BankTransaction::where('bank_account_id',3)->select('id'))->count(),'worker'=>app(App\Services\Reconciliation\ReconciliationRuntime::class)->worker()];
if($mode==='verify'){
 $states=App\Models\BankMatchCurrent::where('bank_account_id',3)->get();app(App\Services\Reconciliation\BankMatchingState::class)->verifyMany($states);$out['state_signatures_valid']=true;
 $out['automatic_snapshots']=[];
 foreach(App\Models\ReconciliationCase::where('bank_account_id',3)->where('status','approved')->get() as $case){app(App\Services\Reconciliation\ReconciliationWorkflow::class)->integrity($case);$snapshot=App\Models\ReconciliationSnapshot::where('reconciliation_case_id',$case->id)->sole();$out['automatic_snapshots'][]=['id'=>$snapshot->id,'case'=>$case->id,'allocations'=>count($snapshot->payload['allocations']),'authenticated'=>$svc->recordedApproval($case,$snapshot),'report_readable'=>(new ReflectionMethod(App\Services\Reporting\ManagementReports::class,'review'))->invoke(app(App\Services\Reporting\ManagementReports::class),$snapshot)===$snapshot->payload];}
 $out['matching_counts']=app(App\Services\Reconciliation\BankWorkspaceSummary::class)->read($actor,$a,App\Models\SapSnapshot::findOrFail($run->sap_snapshot_id),$run->cutoff,deferBuild:false)['counts'];
 $out['same_original_run']=$run->id==='98f25234-97b7-4279-9c41-5a7135eb188e';
 $ga=app(App\Services\Reconciliation\BankGlAnalysis::class)->read($actor,$a,$run->sap_snapshot_id,$run->cutoff,deferBuild:false);
 $out['bank_gl']=$ga?['window'=>$ga['comparison']['window'],'bank_final'=>$ga['bank_allocation']['fully_allocated'],'bank_open'=>$ga['bank_allocation']['open_count'],'gl_final'=>$ga['gl_allocation']['fully_allocated'],'gl_open'=>$ga['gl_allocation']['open_count'],'same_balance_difference'=>$ga['comparison']['closing_difference']==='150000000.0000']:null;
 $out['allocations_equal_bank_amounts']=true;$D=App\Support\Decimal::class;
 foreach($states->where('workflow_status','FINALIZED') as $state){$t=App\Models\BankTransaction::findOrFail($state->bank_transaction_id);$amount=App\Models\BankAllocation::where('bank_transaction_id',$t->id)->sum('amount');if($D::cmp($D::abs($D::sub($t->credit_amount,$t->debit_amount)),(string)$amount)!==0)$out['allocations_equal_bank_amounts']=false;}
}
$dir=__DIR__.'/../docs/evidence/bank-production-auto-approval/2026-12-12';if(!is_dir($dir))mkdir($dir,0777,true);file_put_contents($dir.'/'.$mode.'.json',json_encode($out,JSON_PRETTY_PRINT));Illuminate\Support\Facades\Http::assertNothingSent();echo json_encode($out);
