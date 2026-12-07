<?php
/** Actual SMA cached-evidence checks, SELECT-only. Never imports, approves, posts or opens a SAP session. */
if(PHP_SAPI!=='cli'){exit(1);}
$root=dirname(__DIR__);require $root.'/faros-app/vendor/autoload.php';$app=require $root.'/faros-app/bootstrap/app.php';$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
if(!$app->environment('local')||config('database.connections.mysql.host')!=='127.0.0.1'||config('database.connections.mysql.database')!=='faros_phase01_local'){fwrite(STDERR,"Exact local target required.\n");exit(1);}
$out=['captured_at_utc'=>gmdate('c'),'scope'=>'Actual local SMA Testing cached source; SELECT only; no provider call or financial action','checks'=>[]];$start=microtime(true);$pdo=Illuminate\Support\Facades\DB::connection()->getPdo();
try{
    $pdo->exec('SET TRANSACTION READ ONLY');$pdo->beginTransaction();
    $out['migrations']=Illuminate\Support\Facades\DB::table('migrations')->count();
    $out['active_counts']=[];foreach(['companies','sap_data_sources','bank_accounts'] as $table){$out['active_counts'][$table]=Illuminate\Support\Facades\DB::table($table)->where('is_active',true)->count();}
    $out['business_counts']=[];foreach(['bank_transactions','reconciliation_cases','bank_allocations','reconciliation_snapshots','bank_match_current','bank_matching_runs','bank_allocation_reservations'] as $table){$out['business_counts'][$table]=Illuminate\Support\Facades\DB::table($table)->count();}
    $out['checks'][]=['name'=>'existing_259_canonical_transactions_preserved','passed'=>$out['business_counts']['bank_transactions']===259];
    $out['checks'][]=['name'=>'no_agent_financial_case_or_allocation','passed'=>$out['business_counts']['reconciliation_cases']===0&&$out['business_counts']['bank_allocations']===0&&$out['business_counts']['reconciliation_snapshots']===0];
    $out['checks'][]=['name'=>'each_canonical_transaction_has_one_initial_current_state','passed'=>App\Models\BankTransaction::whereNotIn('id',App\Models\BankMatchCurrent::select('bank_transaction_id'))->count()===0&&$out['business_counts']['bank_match_current']===$out['business_counts']['bank_transactions']];
    $statement=App\Models\BankStatement::where('company_id',1)->where('environment','Testing')->where('status','approved')->orderByDesc('approved_at')->firstOrFail();
    $verified=app(App\Services\Parsing\StatementEvidence::class)->check($statement);$source=App\Models\StatementImport::findOrFail($statement->statement_import_id);$run=App\Models\StatementParseRun::findOrFail($statement->statement_parse_run_id);
    $mapping=$run->mapping;$mapping['inventory_errors']=true;
    $parsed=app(App\Services\Parsing\StatementParser::class)->parse(app(App\Services\Intake\StatementIntake::class)->privatePath($source),$source->format,$mapping,static fn()=>null);
    $out['existing_csv_readonly_diagnostic']=['format'=>$source->format,'source_checksum'=>$source->checksum,'source_records'=>count($parsed['source_records']??[]),'normalized_rows'=>count($parsed['rows']),'rows_with_errors'=>count(array_filter($parsed['rows'],fn($row)=>!empty($row['errors']))),'approved_source_rows'=>count($verified['rows']),'note'=>'Read-only reparse comparison, not a new persisted parse/inventory or business UAT. Historical approved source remains locked.'];
    $out['checks'][]=['name'=>'actual_source_reparse_retains_approved_row_count','passed'=>count($parsed['rows'])===count($verified['rows'])&&count($parsed['rows'])===259&&$out['existing_csv_readonly_diagnostic']['rows_with_errors']===0];
    $bankProof=app(App\Services\Reconciliation\BankReconciliation::class)->bankBatch(App\Models\BankTransaction::where('company_id',1)->where('environment','Testing')->get(),$statement->period_end);
    $out['checks'][]=['name'=>'all_259_canonical_rows_still_match_original_approved_provenance','passed'=>count($bankProof)===259];unset($bankProof);
    if(in_array('--financial',$argv,true)){
        $snapshot=App\Models\SapSnapshot::where('sap_data_source_id',1)->where('environment','Testing')->orderByDesc('period_end')->orderByDesc('captured_at')->firstOrFail();$cutoff='2026-10-31';
        $e=app(App\Services\Reconciliation\SnapshotEvidence::class)->readFinancial($snapshot->id,['JournalEntries','ChartOfAccounts','Invoices','PurchaseInvoices'],$cutoff);
        $out['financial_cached_read']=['snapshot_id'=>$snapshot->id,'period_start'=>$snapshot->period_start,'period_end'=>$snapshot->period_end,'cutoff'=>$cutoff,'objects'=>array_map('count',$e['objects']),'control_results'=>[]];
        foreach(['ar'=>'Invoices','ap'=>'PurchaseInvoices'] as $module=>$object){
            $controls=[];foreach($e['objects'][$object] as $doc){if(($doc['DocCurrency']??null)==='IDR'&&isset($doc['ControlAccount'])){$controls[$doc['ControlAccount']]=true;}}
            foreach(array_keys($controls) as $control){
                try{$analysis=app(App\Services\Reconciliation\ReconciliationWorkflow::class)->documentEngine($module)->previewVerified($e,$cutoff,'IDR',$control);$out['financial_cached_read']['control_results'][]=['module'=>$module,'control_account'=>$control,'status'=>'ANALYZED','documents'=>$analysis['summary']['documents'],'unknown'=>$analysis['summary']['unknown'],'settled_evidenced'=>$analysis['summary']['settled_evidenced'],'history_complete'=>$analysis['gl']['history_complete'],'result'=>$analysis['result'],'drawn_downpayment_quarantined'=>count(array_filter($analysis['rows'],fn($r)=>($r['exposure_basis']??null)==='UNVERIFIED_DRAWN_DOWNPAYMENT'))];}
                catch(DomainException $error){$out['financial_cached_read']['control_results'][]=['module'=>$module,'control_account'=>$control,'status'=>'BLOCKED','reason_code'=>preg_match('/^[A-Z0-9_]+$/D',$error->getMessage())?$error->getMessage():'EVIDENCE_REFUSED'];}
            }
        }
        unset($e,$analysis);
    }
    $head=Illuminate\Support\Facades\DB::table('audit_streams')->where('id',1)->first();$previous=str_repeat('0',64);$sequence=0;$valid=true;
    foreach(Illuminate\Support\Facades\DB::table('audit_events')->orderBy('sequence')->cursor() as $event){if($event->sequence!==++$sequence||$event->prev_hash!==$previous||!app(App\Services\AuditTrailService::class)->authenticateRecord($event)){$valid=false;break;}$previous=$event->event_hash;}
    $out['audit']=['authenticated_events'=>$sequence,'valid'=>$valid&&$head&&$head->sequence===$sequence&&hash_equals($head->head_hash,$previous),'method'=>'Consistent SELECT snapshot, raw-record HMAC verification, sequence/head comparison; no FOR UPDATE'];
    $out['checks'][]=['name'=>'local_audit_chain_valid','passed'=>$out['audit']['valid']];
    $pdo->rollBack();$out['seconds']=round(microtime(true)-$start,3);$out['peak_bytes']=memory_get_peak_usage(true);$out['worker']=app(App\Services\Reconciliation\ReconciliationRuntime::class)->worker();
    file_put_contents($root.'/docs/faros-v2/evidence/phase-b/local-readiness.json',json_encode($out,JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR)."\n");
    echo json_encode(['checks'=>$out['checks'],'financial_controls'=>count($out['financial_cached_read']['control_results']??[]),'seconds'=>$out['seconds'],'peak_bytes'=>$out['peak_bytes'],'worker'=>$out['worker']],JSON_THROW_ON_ERROR)."\n";
    exit(in_array(false,array_column($out['checks'],'passed'),true)?1:0);
}catch(Throwable $error){if($pdo->inTransaction()){$pdo->rollBack();}$out['failure']=['class'=>get_class($error),'file'=>basename($error->getFile()),'line'=>$error->getLine(),'reason_code'=>$error instanceof DomainException&&preg_match('/^[A-Z0-9_]+$/D',$error->getMessage())?$error->getMessage():'READINESS_REFUSED'];file_put_contents($root.'/docs/faros-v2/evidence/phase-b/local-readiness-failed.json',json_encode($out,JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR)."\n");echo json_encode($out['failure'])."\n";exit(1);}
