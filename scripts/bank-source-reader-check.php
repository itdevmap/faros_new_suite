<?php
// Local read-only, aggregate diagnostics. Never returns financial document payloads or secrets.
if (PHP_SAPI !== 'cli') { exit(2); }
require __DIR__.'/../faros-app/vendor/autoload.php';
$app = require __DIR__.'/../faros-app/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
use Illuminate\Support\Facades\DB;
if (!app()->environment('local') || DB::connection()->getDatabaseName() !== 'faros_phase01_local') { exit(2); }
try {
DB::statement('SET SESSION TRANSACTION READ ONLY');
$out = DB::transaction(function () {
    $out = ['observed_at_wib'=>now('Asia/Jakarta')->toIso8601String(), 'mode'=>'read-only local consistent aggregate', 'migration_count'=>DB::table('migrations')->count()];
    foreach (['companies','sap_data_sources','bank_accounts','bank_matching_runs','sap_snapshots','sap_sync_runs','bank_match_results','bank_statements'] as $table) {
        $out['columns'][$table] = Illuminate\Support\Facades\Schema::getColumnListing($table);
    }
    $out['sources'] = DB::table('sap_data_sources')->get(['id','company_id','environment','company_db','version','is_active','last_test_at']);
    $out['accounts'] = DB::table('bank_accounts')->get(['id','company_id','sap_data_source_id','environment','currency_code','gl_account','is_active']);
    $out['sync_runs'] = DB::table('sap_sync_runs')->orderByDesc('created_at')->limit(25)->get(['id','company_id','sap_data_source_id','environment','company_db','source_version','status','period_start','period_end','fetched_count','completed_objects','error_code','started_at','completed_at']);
    $out['snapshots'] = DB::table('sap_snapshots')->orderByDesc('captured_at')->get(['id','company_id','sap_data_source_id','environment','company_db','period_start','period_end','captured_at','sap_sync_run_id']);
    $out['bank_totals'] = DB::table('bank_transactions')->selectRaw('company_id,bank_account_id,environment,COUNT(*) AS transactions,MIN(transaction_date) AS first_date,MAX(transaction_date) AS last_date')->groupBy('company_id','bank_account_id','environment')->get();
    $out['current_status'] = DB::table('bank_match_current')->selectRaw('company_id,sap_data_source_id,bank_account_id,environment,matching_status,workflow_status,COUNT(*) AS transactions,SUM(bank_match_result_id IS NOT NULL) AS with_result')->groupBy('company_id','sap_data_source_id','bank_account_id','environment','matching_status','workflow_status')->get();
    $out['runs'] = DB::table('bank_matching_runs')->orderByDesc('created_at')->limit(30)->get(['id','company_id','sap_data_source_id','bank_account_id','environment','company_db','source_version','sap_snapshot_id','cutoff','generation','status','error_code','created_at','started_at','completed_at']);
    $out['jobs'] = DB::table('jobs')->selectRaw('queue,COUNT(*) AS pending,SUM(reserved_at IS NOT NULL) AS reserved,MAX(attempts) AS max_attempts')->groupBy('queue')->get();
    $out['job_types'] = [];
    foreach (DB::table('jobs')->get(['payload']) as $job) {
        $p=json_decode($job->payload,true,flags:JSON_THROW_ON_ERROR);
        $type=$p['data']['commandName']??$p['displayName']??'unknown';
        $out['job_types'][$type]=($out['job_types'][$type]??0)+1;
    }
    $out['automation']=['enabled'=>(bool)config('v2.automatic_approval'),'source2_available'=>app(App\Services\Reconciliation\BankMatchingAutomation::class)->available(2),'source2_local_currency'=>config('sap.local_currencies.2')];
    $out['row_sizes']=DB::table('sap_snapshot_rows')->where('sap_snapshot_id','3841020c-a775-4abe-8b85-5a780a12f9fe')->selectRaw('object_type,MAX(OCTET_LENGTH(payload)) AS largest')->groupBy('object_type')->get();
    if (($GLOBALS['argv'][1]??'')==='engine') {
        $s=App\Models\SapSnapshot::where('sap_data_source_id',2)->orderByDesc('captured_at')->firstOrFail();
        $out['engine_probe']=['accounts'=>[]];
        foreach(App\Models\BankAccount::where('sap_data_source_id',2)->when(isset($GLOBALS['argv'][2]),fn($q)=>$q->whereKey((int)$GLOBALS['argv'][2]))->get() as $a){
            try {
                $began=microtime(true);
                $e=app(App\Services\Reconciliation\SnapshotEvidence::class)->readBank($s->id,$a->id,'2026-12-10');
                $summary=['bank_account_id'=>$a->id,'snapshot_read'=>'valid','retained_bytes'=>$e['bank_projection']['retained_bytes'],'retained_journals'=>count($e['objects']['JournalEntries'])];
                try{$lines=app(App\Services\Reconciliation\BankReconciliation::class)->lines($e,$a,'2026-12-10');$summary+=['status'=>'valid','lines'=>count($lines)];}
                catch(DomainException $err){$summary+=['status'=>'blocked','code'=>$err->getMessage()];}
                $summary['seconds']=round(microtime(true)-$began,3);$out['engine_probe']['accounts'][]=$summary;unset($e,$lines);
            } catch(DomainException $err){$out['engine_probe']['accounts'][]=['bank_account_id'=>$a->id,'snapshot_read'=>'blocked','code'=>$err->getMessage()];}
        }
    }
    if (($GLOBALS['argv'][1]??'')==='verify') {
        $snap=App\Models\SapSnapshot::where('sap_data_source_id',2)->orderByDesc('captured_at')->firstOrFail();
        $run=App\Models\SapSyncRun::findOrFail($snap->sap_sync_run_id);
        $hash=hash_init('sha256');hash_update($hash,'{');$firstObject=true;$valid=true;$counts=[];$coa=[];$gl=[];$scanned=0;$projectedBytes=0;$largestEncrypted=0;
        $accounts=DB::table('bank_accounts')->where('sap_data_source_id',2)->get(['id','gl_account','currency_code']);
        foreach($run->object_types as $type){
            hash_update($hash,($firstObject?'':',').json_encode($type,JSON_THROW_ON_ERROR).':[');$firstObject=false;$firstRow=true;$counts[$type]=0;
            foreach(App\Models\SapSnapshotRow::where('sap_snapshot_id',$snap->id)->where('object_type',$type)->forceIndex('sap_rows_snapshot_object_id')->lazyById(50) as $row){
                $p=$row->payload;$json=json_encode($p,JSON_THROW_ON_ERROR);
                $largestEncrypted=max($largestEncrypted,strlen($row->getRawOriginal('payload')));
                $projectedBytes+=strlen(json_encode(app(App\Services\Reconciliation\FinancialEvidenceProjection::class)->row($type,$p),JSON_THROW_ON_ERROR));
                $valid=$valid&&hash_equals($row->version_hash,hash('sha256',$json))&&$row->company_id===$snap->company_id&&$row->sap_data_source_id===$snap->sap_data_source_id&&$row->environment===$snap->environment&&$row->company_db===$snap->company_db;
                hash_update($hash,($firstRow?'':',').$json);$firstRow=false;$counts[$type]++;
                if($type==='ChartOfAccounts'){
                    foreach($accounts as $a)if(($p['Code']??null)===$a->gl_account)$coa[$a->id]=['present'=>true,'currency'=>$p['AcctCurrency']??$p['Currency']??null];
                }
                if($type==='JournalEntries'){
                    foreach($p['JournalEntryLines']??[] as $line){
                        $scanned++;
                        foreach($accounts as $a)if(($line['AccountCode']??null)===$a->gl_account){
                            $date=substr($p['ReferenceDate']??'',0,10);
                            if($date<'2026-12-01'||$date>'2026-12-10')continue;
                            $signed=App\Support\Decimal::sub(App\Support\Decimal::of($line['Debit'],'sap',false),App\Support\Decimal::of($line['Credit'],'sap',false));
                            $gl[$a->id][]=['date'=>$date,'signed'=>$signed];
                        }
                    }
                }
                unset($p,$json);
            }
            hash_update($hash,']');
        }
        hash_update($hash,'}');
        $events=DB::table('audit_events')->whereIn('entity_id',[$snap->id,$run->id])->where('module','sap')->get();$audits=[];
        foreach($events as $event)$audits[]=['action'=>$event->action,'authenticated'=>app(App\Services\AuditTrailService::class)->authenticateRecord($event)];
        $checks=[];
        foreach($accounts as $a){
            $lines=$gl[$a->id]??[];$exact=0;$withAmount=0;$txCount=0;
            foreach(App\Models\BankTransaction::where('bank_account_id',$a->id)->get(['transaction_date','debit_amount','credit_amount']) as $tx){
                $txCount++;$signed=App\Support\Decimal::sub($tx->credit_amount,$tx->debit_amount);$sameAmount=false;$sameDate=false;
                foreach($lines as $line)if(App\Support\Decimal::cmp($line['signed'],$signed)===0){$sameAmount=true;if($line['date']===$tx->transaction_date)$sameDate=true;}
                if($sameAmount)$withAmount++;if($sameDate)$exact++;
            }
            $checks[]=['bank_account_id'=>$a->id,'coa'=>$coa[$a->id]??['present'=>false],'bank_transactions'=>$txCount,'sap_bank_gl_lines_dec1_10'=>count($lines),'transactions_with_same_signed_amount'=>$withAmount,'transactions_with_same_date_and_signed_amount'=>$exact];
        }
        $out['verification']=['snapshot_id'=>$snap->id,'object_counts'=>$counts,'total_rows'=>array_sum($counts),'count_matches'=>array_sum($counts)===$run->fetched_count,'all_row_hashes_and_namespaces_valid'=>$valid,'canonical_digest_valid'=>hash_equals($snap->content_hash,hash_final($hash)),'audit_checks'=>$audits,'financial_projection_bytes'=>$projectedBytes,'financial_projection_limit'=>(int)config('sap.snapshot_financial_max_bytes',16*1024*1024),'largest_encrypted_row_bytes'=>$largestEncrypted,'journal_lines_entire_snapshot'=>$scanned,'account_checks'=>$checks,'note'=>'Amount/date overlaps prove data availability only, not unique candidates, residual capacity or financial approval.'];
    }
    $out['current_reasons'] = DB::table('bank_match_current as c')->leftJoin('bank_match_results as r','r.id','=','c.bank_match_result_id')->selectRaw('c.bank_account_id,c.matching_status,r.reason_code,COUNT(*) AS transactions,SUM(r.candidate_count) AS candidates')->groupBy('c.bank_account_id','c.matching_status','r.reason_code')->get();
    $out['finance_counts'] = [];
    foreach (['bank_transactions','reconciliation_cases','reconciliation_snapshots','bank_allocations','sap_snapshots','sap_sync_runs'] as $t) { $out['finance_counts'][$t]=DB::table($t)->count(); }
    return $out;
});
echo json_encode($out, JSON_PRETTY_PRINT|JSON_UNESCAPED_SLASHES|JSON_THROW_ON_ERROR).PHP_EOL;
} catch (Throwable $error) {
    echo json_encode(['status'=>'diagnostic_failed','error_class'=>get_class($error)],JSON_THROW_ON_ERROR).PHP_EOL;
    exit(1);
}
