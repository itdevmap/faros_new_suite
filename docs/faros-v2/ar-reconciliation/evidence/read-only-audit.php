<?php
// Phase A evidence utility. No runtime code changes, no provider calls, SELECT-only transaction.
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { exit(2); }
$root = dirname(__DIR__, 4);
require $root.'/faros-app/vendor/autoload.php';
$app = require $root.'/faros-app/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
$out = ['captured_at_utc'=>gmdate('c'), 'method'=>'Consistent READ ONLY transaction; rollback; no SAP HTTP; aggregate/field-presence output only'];
$pdo = null;
try {
    if (!$app->environment('local') || config('database.connections.mysql.host') !== '127.0.0.1' || config('database.connections.mysql.database') !== 'faros_phase01_local') { throw new DomainException('EXACT_LOCAL_TARGET_REQUIRED'); }
    $pdo = Illuminate\Support\Facades\DB::connection()->getPdo();
    $pdo->exec('SET TRANSACTION READ ONLY'); $pdo->beginTransaction();
    $sql = static function(string $q) use ($pdo): array {
        if (!preg_match('/^SELECT\s/i', $q)) { throw new DomainException('SELECT_ONLY_REQUIRED'); }
        return $pdo->query($q)->fetchAll(PDO::FETCH_ASSOC);
    };
    $out['server'] = $sql('SELECT VERSION() AS version');
    $out['migrations'] = $sql('SELECT migration,batch FROM migrations ORDER BY id');
    $out['tables'] = $sql('SELECT TABLE_NAME AS name FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() ORDER BY TABLE_NAME');
    $out['columns'] = $sql('SELECT TABLE_NAME AS table_name,COLUMN_NAME AS name,COLUMN_TYPE AS type,IS_NULLABLE AS nullable,COLUMN_KEY AS key_type FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() ORDER BY TABLE_NAME,ORDINAL_POSITION');
    $out['indexes'] = $sql('SELECT TABLE_NAME AS table_name,INDEX_NAME AS name,NON_UNIQUE AS non_unique,SEQ_IN_INDEX AS seq,COLUMN_NAME AS column_name FROM information_schema.STATISTICS WHERE TABLE_SCHEMA=DATABASE() ORDER BY TABLE_NAME,INDEX_NAME,SEQ_IN_INDEX');
    $out['foreign_keys'] = $sql('SELECT TABLE_NAME AS table_name,COLUMN_NAME AS column_name,REFERENCED_TABLE_NAME AS referenced_table,REFERENCED_COLUMN_NAME AS referenced_column FROM information_schema.KEY_COLUMN_USAGE WHERE TABLE_SCHEMA=DATABASE() AND REFERENCED_TABLE_NAME IS NOT NULL ORDER BY TABLE_NAME,COLUMN_NAME');
    $out['active_sources'] = $sql('SELECT id,company_id,environment,version FROM sap_data_sources WHERE is_active=1 ORDER BY id');
    $out['active_companies'] = $sql('SELECT COUNT(*) AS count FROM companies WHERE is_active=1');
    $out['finance_counts'] = [];
    foreach (['reconciliation_cases','reconciliation_snapshots','ar_settlements','ap_settlements','bank_allocations','cash_workflows','cash_snapshots','cash_plan_lines'] as $t) {
        $out['finance_counts'][$t] = (int)$sql('SELECT COUNT(*) AS n FROM `'.$t.'`')[0]['n'];
    }
    $out['ar_case_states'] = $sql("SELECT status,COUNT(*) AS count FROM reconciliation_cases WHERE module='ar' GROUP BY status");
    $out['snapshot_windows'] = $sql('SELECT id,sap_data_source_id,company_id,environment,period_start,period_end,captured_at FROM sap_snapshots ORDER BY captured_at DESC LIMIT 12');
    $snapshot = App\Models\SapSnapshot::where('sap_data_source_id',1)->where('environment','Testing')->orderByDesc('period_end')->orderByDesc('captured_at')->first();
    if ($snapshot) {
        $e = app(App\Services\Reconciliation\SnapshotEvidence::class)->readFinancial($snapshot->id, app(App\Services\Reconciliation\ArReconciliation::class)->requiredObjects(), $snapshot->period_end);
        $out['verified_snapshot'] = ['id'=>$snapshot->id,'start'=>$snapshot->period_start,'end'=>$snapshot->period_end,'coverage'=>$e['coverage'],'objects'=>[]];
        $fields = [
            'Invoices'=>['DocEntry','DocNum','CardCode','CardName','DocDate','DocDueDate','DocCurrency','DocTotal','DocTotalFc','PaidToDate','DocStatus','DocumentStatus','Cancelled','UpdateDate','TransNum','ControlAccount','WTApplied','DownPaymentsToDraw'],
            'IncomingPayments'=>['DocEntry','DocNum','CardCode','DocDate','DocCurrency','Cancelled','CashSum','TransferSum','CheckSum','CreditSum','PaymentInvoices','JournalRemarks','CounterReference'],
            'CreditNotes'=>['DocEntry','CardCode','DocDate','DocCurrency','Cancelled','TransNum','DocumentLines'],
            'JournalEntries'=>['JdtNum','ReferenceDate','Original','OriginalJournal','UseAutoStorno','StornoDate','JournalEntryLines'],
            'DownPayments'=>['DocEntry','DocDate','DocCurrency','Cancelled','DocumentLines'],
            'InternalReconciliations'=>['ReconNum','ReconDate','InternalReconciliationRows']
        ];
        foreach ($e['objects'] as $type=>$rows) {
            $entry = ['rows'=>count($rows),'present_fields'=>[]];
            foreach ($fields[$type] ?? [] as $field) { $entry['present_fields'][$field]=count(array_filter($rows,fn($row)=>array_key_exists($field,$row))); }
            if ($type === 'IncomingPayments') {
                $entry['application_lines']=0; $entry['application_field_presence']=array_fill_keys(['DocEntry','InvoiceType','InstallmentId','SumApplied','AppliedFC','LinkDate','DiscountPercent','TotalDiscount'],0);
                foreach ($rows as $row) { foreach ($row['PaymentInvoices'] ?? [] as $line) { $entry['application_lines']++; foreach ($entry['application_field_presence'] as $field=>$_) { if(array_key_exists($field,$line)){$entry['application_field_presence'][$field]++;} } } }
            }
            $out['verified_snapshot']['objects'][$type]=$entry;
        }
        $out['verified_snapshot']['ar_by_control']=[];
        $controls=[];
        foreach ($e['objects']['Invoices'] as $row) { if(($row['DocCurrency']??null)==='IDR' && !empty($row['ControlAccount'])){$controls[$row['ControlAccount']]=true;} }
        foreach(array_keys($controls) as $control) {
            try {
                $a=app(App\Services\Reconciliation\ArReconciliation::class)->previewVerified($e,$snapshot->period_end,'IDR',(string)$control);
                $reasons=[];foreach($a['rows'] as $row){foreach($row['reasons'] as $reason){$reasons[$reason]=($reasons[$reason]??0)+1;}}
                $out['verified_snapshot']['ar_by_control'][]=['control_hash'=>hash('sha256',(string)$control),'summary'=>$a['summary'],'result'=>$a['result'],'history_complete'=>$a['gl']['history_complete'],'reason_counts'=>$reasons,'payment_rows'=>count($a['payments']),'payment_unapplied_known'=>count(array_filter($a['payments'],fn($row)=>$row['unapplied']!==null))];
                unset($a);
            } catch (DomainException $ex) { $out['verified_snapshot']['ar_by_control'][]=['control_hash'=>hash('sha256',(string)$control),'reason_code'=>preg_match('/^[A-Z0-9_]+$/D',$ex->getMessage())?$ex->getMessage():'ANALYSIS_REFUSED']; }
        }
        unset($e);
        // Financial projection deliberately omits display fields. Check original authenticated
        // snapshot rows separately before claiming the SAP source lacks a property.
        $rawFields=['Invoices'=>['CardName','DocStatus','DocumentStatus','PaidToDate','PaidToDateFC','Cancelled','CancelStatus'], 'IncomingPayments'=>['CheckSum','ChecksSum','CreditSum','CreditCards','Checks','CheckSumFC','ChecksSumFC','CreditSumFC','DocTotal','DocTotalFc','Reference1','Reference2','TransferReference','JournalRemarks','CounterReference']];
        $out['raw_field_presence']=[];
        foreach($rawFields as $type=>$names){
            $counts=array_fill_keys($names,0);$n=0;
            foreach(App\Models\SapSnapshotRow::where('sap_snapshot_id',$snapshot->id)->where('object_type',$type)->lazyById(50) as $row){$p=$row->payload;$n++;foreach($counts as $name=>$_){if(array_key_exists($name,$p)){$counts[$name]++;}}unset($p);}
            $out['raw_field_presence'][$type]=['rows'=>$n,'fields'=>$counts];
        }
        $contract=app(App\Services\Sap\SapMetadata::class)->current(App\Models\SapDataSource::findOrFail(1));
        $out['metadata_contract']=$contract?['id'=>$contract->id,'source_version'=>$contract->source_version,'families'=>array_keys($contract->definitions??[])]:null;
    }
    $head=$sql('SELECT sequence,head_hash FROM audit_streams WHERE id=1')[0]??null;
    $n=0;$prev=str_repeat('0',64);$valid=true;
    foreach(Illuminate\Support\Facades\DB::table('audit_events')->orderBy('sequence')->lazyById(1000,'sequence') as $event){if((int)$event->sequence!==++$n||$event->prev_hash!==$prev||!app(App\Services\AuditTrailService::class)->authenticateRecord($event)){$valid=false;break;}$prev=$event->event_hash;}
    $out['audit_chain']=['valid'=>$valid&&$head&&(int)$head['sequence']===$n&&hash_equals($head['head_hash'],$prev),'events'=>$n,'method'=>'All event HMACs, sequence, prev_hash and head in one consistent read-only snapshot'];
    $pdo->rollBack();
    $out['status']='COMPLETED_READ_ONLY';
} catch(Throwable $ex) {
    if($pdo&&$pdo->inTransaction()){$pdo->rollBack();}
    $out['status']='BLOCKED';$out['failure']=['class'=>get_class($ex),'file'=>basename($ex->getFile()),'line'=>$ex->getLine(),'reason_code'=>$ex instanceof DomainException&&preg_match('/^[A-Z0-9_]+$/D',$ex->getMessage())?$ex->getMessage():'READ_ONLY_AUDIT_REFUSED'];
}
$out['peak_bytes']=memory_get_peak_usage(true);
file_put_contents(__DIR__.'/database-local.json',json_encode($out,JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR));
echo json_encode(['status'=>$out['status'],'migrations'=>count($out['migrations']??[]),'tables'=>count($out['tables']??[]),'active_companies'=>$out['active_companies']??null,'sources'=>$out['active_sources']??null,'finance_counts'=>$out['finance_counts']??null,'audit'=>$out['audit_chain']??null,'failure'=>$out['failure']??null],JSON_THROW_ON_ERROR)."\n";
exit($out['status']==='COMPLETED_READ_ONLY'?0:1);
