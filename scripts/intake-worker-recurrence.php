<?php
// Local read-only diagnosis / authorized managed-worker activation. Never dumps file contents or credentials.
if (PHP_SAPI!=='cli') exit(1);
require __DIR__.'/../faros-app/vendor/autoload.php';$app=require __DIR__.'/../faros-app/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
use Illuminate\Support\Facades\DB;
use App\Models\{StatementImport,StatementParseRun};
$c=config('database.connections.mysql');
if (!app()->environment('local')||$app->configurationIsCached()||$c['host']!=='127.0.0.1'||(int)$c['port']!==3307||$c['database']!=='faros_phase01_local'||$c['username']!=='faros_p01_local'||!empty($c['url'])) throw new DomainException('EXACT_LOCAL_REQUIRED');
$runtime=app(App\Services\Intake\IntakeRuntime::class);$out=__DIR__.'/../docs/evidence/intake-worker-recurrence/2026-12-12/';
if (!is_dir($out)) mkdir($out,0700,true);$mode=$argv[1]??'status';
if ($mode==='start') {
    $state=app(App\Services\Intake\IntakeWorkerControl::class)->start(App\Models\User::findOrFail(1));
    file_put_contents($out.'worker-start.json',json_encode($state,JSON_PRETTY_PRINT));echo json_encode($state).PHP_EOL;exit;
}
if($mode==='record'){
    $actor=App\Models\User::findOrFail(1);app(App\Services\AccessControl::class)->authorize($actor,'admin.companies');
    $checksum=hash_file('sha256',$out.'manifest.json');
    $id=app(App\Services\AuditTrailService::class)->append('intake','maintenance.worker_recurrence_delivered','maintenance','intake-worker-recurrence-20261212',actorId:$actor->id,
        after:['checksum'=>$checksum,'status'=>'delivered','reason_code'=>'USER_AUTHORIZED_WORKER_RECOVERY','description'=>'Bounded supervised intake runtime and source-confirmed parsing; independent financial approval unchanged.']);
    $report=['id'=>$id,'manifest_sha256'=>$checksum,'authenticated'=>app(App\Services\AuditTrailService::class)->authenticate($id)];
    file_put_contents($out.'delivery-audit.json',json_encode($report,JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR));echo json_encode($report);exit;
}
if($mode==='runtime-proof'){
    $cutoff=Carbon\CarbonImmutable::parse(json_decode(file_get_contents($out.'before.json'),true)['at'])->utc();
    $events=App\Models\AuditEvent::where('entity_type','intake_worker')->where('occurred_at','>=',$cutoff)->orderBy('sequence')->get();
    $report=['worker'=>$runtime->worker(),'supervisor'=>json_decode(file_get_contents($runtime->path().'.supervisor.json'),true),
        'events'=>$events->map(fn($e)=>['id'=>$e->id,'action'=>$e->action,'actor_id'=>$e->actor_id,'occurred_at'=>$e->occurred_at?->toIso8601String(),
            'status'=>$e->after_data['status']??null,'reason_code'=>$e->after_data['reason_code']??null,'authenticated'=>app(App\Services\AuditTrailService::class)->authenticate($e->id)])];
    file_put_contents($out.'runtime-proof.json',json_encode($report,JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR));echo json_encode($report,JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR);exit;
}
if($mode==='workflow-proof'){
    $report=[];
    foreach(['4a1dd181','111444e0'] as $prefix){
        $i=StatementImport::where('id','like',$prefix.'%')->sole();$s=App\Models\BankStatement::where('statement_import_id',$i->id)->latest()->firstOrFail();
        $approvalIds=App\Models\StatementApproval::where('bank_statement_id',$s->id)->pluck('id')->push($s->id);
        $events=App\Models\AuditEvent::whereIn('entity_id',$approvalIds)->orderBy('sequence')->get();
        $report[]=['import'=>$prefix,'statement'=>$s->id,'status'=>$s->status,'period_start'=>$s->period_start,'period_end'=>$s->period_end,
            'submitted_at'=>$s->submitted_at?->toIso8601String(),'reviewed_at'=>$s->reviewed_at?->toIso8601String(),'approved_at'=>$s->approved_at?->toIso8601String(),
            'events'=>$events->map(fn($e)=>['id'=>$e->id,'action'=>$e->action,'actor_id'=>$e->actor_id,'occurred_at'=>$e->occurred_at?->toIso8601String(),'authenticated'=>app(App\Services\AuditTrailService::class)->authenticate($e->id)])];
    }
    file_put_contents($out.'workflow-proof.json',json_encode($report,JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR));echo json_encode($report,JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR);exit;
}
if($mode==='preservation'){
    $before=json_decode(file_get_contents($out.'before.json'),true);$cutoff=Carbon\CarbonImmutable::parse($before['at'])->utc()->format('Y-m-d H:i:s');$report=[];
    foreach(['reconciliation_cases','reconciliation_snapshots'] as $table){
        $column=$table==='reconciliation_cases'?'created_at':'approved_at';
        $old=DB::table($table)->where($column,'<',$cutoff)->orderBy('id')->get();
        $report[$table]=['baseline_count'=>$before['preservation'][$table]['count'],'old_count'=>$old->count(),'old_fingerprint_matches'=>hash('sha256',json_encode($old,JSON_THROW_ON_ERROR))===$before['preservation'][$table]['fingerprint'],
            'concurrent_new'=>DB::table($table)->where($column,'>=',$cutoff)->get(['id',$column])];
    }
    file_put_contents($out.'preservation.json',json_encode($report,JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR));echo json_encode($report,JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR);exit;
}
if($mode==='verify-sources'){
    $report=[];
    foreach(['48780d22','4a9bb439','4a1dd181','111444e0'] as $prefix){
        $i=StatementImport::where('id','like',$prefix.'%')->sole();app(App\Services\Intake\StatementIntake::class)->assertCleanEvidence($i);
        $path=app(App\Services\Intake\StatementIntake::class)->privatePath($i);
        $scan=App\Models\AuditEvent::where('entity_id',$i->id)->where('action','import.scanned')->latest('sequence')->firstOrFail();
        $s=App\Models\BankStatement::where('statement_import_id',$i->id)->latest()->first();
        $proof=$s?app(App\Services\Parsing\StatementEvidence::class)->check($s):null;
        $report[]=['import'=>$prefix,'original_hash_matches'=>hash_equals($i->checksum,hash_file('sha256',$path)),
            'scan_audit_authenticated'=>app(App\Services\AuditTrailService::class)->authenticate($scan->id),
            'statement'=>$s?['id'=>$s->id,'status'=>$s->status,'verified_evidence'=>true,'rows'=>count($proof['rows']),'validated'=>$proof['validation']['validated']]:null];
    }
    file_put_contents($out.'source-verification.json',json_encode($report,JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR));echo json_encode($report,JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR);exit;
}
if($mode==='reparse-danamon'){
    $i=StatementImport::where('id','like','4a9bb439%')->sole();
    $run=app(App\Services\Parsing\StatementParsing::class)->request(App\Models\User::findOrFail($i->actor_id),$i->id,
        ['request_key'=>(string)Ramsey\Uuid\Uuid::uuid5(Ramsey\Uuid\Uuid::NAMESPACE_URL,'faros:intake-worker-recurrence:'.$i->id)]);
    $report=['id'=>$run->id,'status'=>$run->status];file_put_contents($out.'danamon-request.json',json_encode($report,JSON_PRETTY_PRINT));echo json_encode($report);exit;
}
if($mode==='reparse-bca-dmy'){
    // User explicitly confirmed DD/MM/YYYY for BCA PMI suffix502525 in this conversation.
    $i=StatementImport::where('id','like','4a1dd181%')->sole();
    if($i->bank_account_id!==8||$i->company_id!==3||$i->environment!=='Production')throw new DomainException('BCA_SCOPE_CHANGED');
    $run=app(App\Services\Parsing\StatementParsing::class)->request(App\Models\User::findOrFail($i->actor_id),$i->id,
        ['request_key'=>(string)Ramsey\Uuid\Uuid::uuid5(Ramsey\Uuid\Uuid::NAMESPACE_URL,'faros:intake-worker-recurrence:bca-dmy:'.$i->id),'mapping'=>['mode'=>'auto','date_order'=>'dmy']]);
    $report=['id'=>$run->id,'status'=>$run->status,'date_order'=>'dmy','provenance'=>'User confirmed DD/MM/YYYY for BCA PMI suffix502525, 12 December2026'];
    file_put_contents($out.'bca-date-request.json',json_encode($report,JSON_PRETTY_PRINT));echo json_encode($report);exit;
}
if($mode==='reparse-bca-period'){
    // User confirmed DD/MM/YYYY and bank download period1–10 December2026 for BCA suffix252525.
    $i=StatementImport::where('id','like','111444e0%')->sole();
    if($i->bank_account_id!==7||$i->company_id!==3||$i->environment!=='Production')throw new DomainException('BCA_SCOPE_CHANGED');
    $run=app(App\Services\Parsing\StatementParsing::class)->request(App\Models\User::findOrFail($i->actor_id),$i->id,
        ['request_key'=>(string)Ramsey\Uuid\Uuid::uuid5(Ramsey\Uuid\Uuid::NAMESPACE_URL,'faros:intake-worker-recurrence:bca-period:'.$i->id),
            'mapping'=>['mode'=>'auto','date_order'=>'dmy','period'=>['start'=>'2026-12-01','end'=>'2026-12-10','confirmed'=>true]]]);
    $report=['id'=>$run->id,'status'=>$run->status,'date_order'=>'dmy','period'=>['start'=>'2026-12-01','end'=>'2026-12-10'],'provenance'=>'User chat confirmation for BCA PMI suffix252525, 12 December2026'];
    file_put_contents($out.'bca-period-request.json',json_encode($report,JSON_PRETTY_PRINT));echo json_encode($report);exit;
}
$targets=[];
if($mode==='probe-danamon'){
    $i=StatementImport::where('id','like','4a9bb439%')->sole();$path=app(App\Services\Intake\StatementIntake::class)->privatePath($i);
    try{
        $r=app(App\Services\Parsing\StatementParser::class)->parse($path,'csv',['mode'=>'auto','inventory_errors'=>true],fn()=>null);
        $a=App\Models\BankAccount::findOrFail($i->bank_account_id);$v=app(App\Services\Parsing\StatementValidation::class)->check($a,$r,$r['rows']);
        $matches=App\Models\BankAccount::where('company_id',$i->company_id)->where('environment',$i->environment)->where('is_active',true)->get()->filter(fn($bank)=>strtoupper($bank->account_number)===$r['metadata']['account'])->modelKeys();
        $report=['rows'=>count($r['rows']),'unparsed'=>count($r['unparsed']??[]),'validated'=>$v['validated'],'checks'=>$v['checks'],'error'=>null,
            'identity'=>['source_length'=>strlen($r['metadata']['account']??''),'registered_length'=>strlen($a->account_number),'matching_account_ids'=>$matches,'equal_ignoring_leading_zeros'=>ltrim($r['metadata']['account']??'','0')===ltrim(strtoupper($a->account_number),'0')]];
    }catch(DomainException $e){$report=['error'=>$e->getMessage()];}
    file_put_contents($out.'danamon-probe.json',json_encode($report,JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR));echo json_encode($report,JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR);exit;
}
if($mode==='details'){
    $reports=[];
    foreach(['48780d22','4a9bb439','4a1dd181'] as $prefix){
        $i=StatementImport::where('id','like',$prefix.'%')->sole();$path=app(App\Services\Intake\StatementIntake::class)->privatePath($i);$h=fopen($path,'rb');$rows=[];
        while(($cells=fgetcsv($h,null,',','"',''))!==false)$rows[]=$cells;
        fclose($h);$details=[];
        foreach(array_slice($rows,0,2) as $row){$d=[];foreach($row as $index=>$cell){
            $cell=(string)$cell;$masked=preg_replace('/\d/','#',$cell);
            $masked=preg_replace_callback('/[\p{L}]+/u',fn($m)=>in_array(strtolower($m[0]),['jan','feb','mar','apr','may','jun','jul','aug','sep','oct','nov','dec'],true)?$m[0]:'W',$masked);
            $d[]=['index'=>$index,'length'=>strlen($cell),'masked_shape'=>substr($masked,0,100),'keywords'=>array_values(array_unique(array_map('strtolower',preg_match_all('/\b(account|rekening|currency|date|description|saldo|balance|debit|credit|transaction|period|bank|mutasi|awal|akhir|ref|from|to|amount|posting|value|number)\b/i',$cell,$matches)?$matches[0]:[])))];
        }$details[]=$d;}
        $reports[]=['import'=>$prefix,'bank_code'=>App\Models\BankAccount::findOrFail($i->bank_account_id)->bank_code,'rows'=>count($rows),'first_records'=>$details,
            'date_vs_posting_equal'=>count($rows)>1?count(array_filter(array_slice($rows,1),fn($r)=>isset($r[7],$r[9])&&$r[7]===$r[9])):null];
    }
    file_put_contents($out.'details.json',json_encode($reports,JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR));echo json_encode($reports,JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR);exit;
}
if($mode==='formats'){
    $reports=[];
    foreach(['48780d22','4a9bb439','4a1dd181'] as $prefix){
        $i=StatementImport::where('id','like',$prefix.'%')->sole();$path=app(App\Services\Intake\StatementIntake::class)->privatePath($i);$report=['import'=>$prefix,'delimiters'=>[]];
        foreach(['comma'=>',','semicolon'=>';','tab'=>"\t"] as $label=>$separator){
            $h=fopen($path,'rb');$rows=[];
            for($n=0;$n<28&&($cells=fgetcsv($h,null,$separator,'"',''))!==false;$n++){
                $types=[];
                foreach($cells as $cell){
                    $cell=trim((string)$cell);$normal=strtolower(trim(preg_replace('/[^a-zA-Z ]/',' ',$cell)));
                    if(in_array($normal,['date','tanggal','tgl','tgl transaksi','posting date','transaction date','value date','description','narration','keterangan','deskripsi','uraian','reference','referensi','no ref','currency','crrency','ccy','mata uang','debit','debet','withdrawal','credit','kredit','deposit','balance','saldo','saldo akhir','amount','jumlah','mutasi','nominal','db cr','type','tipe','debit credit','d c','no','nomor','transaction id','tanggal valuta','booking date','transaction remarks'],true))$types[]='header:'.$normal;
                    elseif($cell==='')$types[]='empty';
                    elseif(preg_match('/^\d{4}-\d\d-\d\d/',$cell))$types[]='iso_date';
                    elseif(preg_match('/^\x27?(\d{1,2})[\/-](\d{1,2})[\/-](\d{2,4})(?:\s|$)/',$cell,$m))$types[]=((int)$m[1]>12?'dmy_proven':((int)$m[2]>12?'mdy_proven':'date_ambiguous'));
                    elseif(preg_match('/^[\d.,() \-+]+$/',$cell))$types[]='number';
                    elseif(in_array(strtoupper($cell),['DB','CR','D','C'],true))$types[]='direction:'.strtoupper($cell);
                    else $types[]='redacted_text';
                }
                $rows[]=['row'=>$n+1,'columns'=>count($cells),'types'=>$types];
            }fclose($h);$report['delimiters'][$label]=$rows;
        }$reports[]=$report;
    }
    file_put_contents($out.'formats.json',json_encode($reports,JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR));echo json_encode($reports,JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR);exit;
}
foreach (['48780d22','4a9bb439','4a1dd181','111444e0'] as $prefix) {
    $i=StatementImport::where('id','like',$prefix.'%')->sole();
    $statement=App\Models\BankStatement::where('statement_import_id',$i->id)->latest()->first();
    $targets[]=['id'=>$i->id,'company_id'=>$i->company_id,'account_id'=>$i->bank_account_id,'environment'=>$i->environment,'status'=>$i->status,'scan_status'=>$i->scan_status,'error_code'=>$i->error_code,'version'=>$i->version,
        'runs'=>StatementParseRun::where('statement_import_id',$i->id)->orderByDesc('created_at')->get(['id','status','error_code','created_at']),
        'failed_checks'=>$statement?array_keys(array_filter($statement->source_checks,fn($ok)=>$ok!==true)):[],
        'progress'=>app(App\Services\Parsing\ParsingProgress::class)->forRun(StatementParseRun::where('statement_import_id',$i->id)->latest()->first())];
}
$data=['at'=>now('Asia/Jakarta')->toIso8601String(),'worker'=>$runtime->worker(),
    'pulse'=>is_file($runtime->path().'.json')?json_decode(file_get_contents($runtime->path().'.json'),true):null,
    'scanner'=>app(App\Services\Intake\ScannerHealth::class)->check(),
    'jobs'=>DB::table('jobs')->selectRaw('queue,count(*) as count')->groupBy('queue')->get(),'targets'=>$targets,'preservation'=>[]];
foreach (['sap_data_sources','sap_snapshots','cash_workflows','cash_snapshots','reconciliation_cases','reconciliation_snapshots','bank_transactions'] as $table) {
    $rows=DB::table($table)->orderBy('id')->get();$data['preservation'][$table]=['count'=>$rows->count(),'fingerprint'=>hash('sha256',json_encode($rows,JSON_THROW_ON_ERROR))];
}
if(in_array($mode,['before','after'],true))file_put_contents($out.$mode.'.json',json_encode($data,JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR));
echo json_encode($data,JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR).PHP_EOL;
