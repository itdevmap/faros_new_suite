<?php
// Read-only exact user-reported import; prints neither bank numbers nor transaction/customer narratives.
require __DIR__.'/../faros-app/vendor/autoload.php';
$app=require __DIR__.'/../faros-app/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
use App\Models\{StatementImport,StatementParseRun,BankStatement,AuditEvent,User};
use App\Services\{AccessControl,AuditTrailService};
use App\Services\Intake\{IntakeRuntime,StatementIntake};
use App\Services\Parsing\{StatementParsing,SourceExtractor};
$i=StatementImport::where('id','like','6f42fb5c%')->sole();
$actor=User::findOrFail($i->actor_id);
app(AccessControl::class)->authorize($actor,'bank.statement.view',$i->company_id);
$out=['at'=>gmdate('c'),'import'=>$i->only(['id','company_id','actor_id','bank_account_id','environment','format','scan_status','status','error_code','checksum']), 'presentation'=>app(IntakeRuntime::class)->presentation($i,true),'runs'=>StatementParseRun::where('statement_import_id',$i->id)->latest()->get()->map(fn($r)=>$r->only(['id','status','parser_version','mapping','error_code']))->toArray(),'statements'=>[]];
$a=app(StatementParsing::class)->ready($i);
$out['bank_code']=$a->bank_code;
$path=app(StatementIntake::class)->privatePath($i);
$out['original_checksum_valid']=hash_equals($i->checksum,hash_file('sha256',$path));
if(in_array('--dry-run',$argv,true)){
    $r=app(App\Services\Parsing\StatementParser::class)->parse($path,$i->format,['mode'=>'auto','date_order'=>'dmy','inventory_errors'=>true],static fn()=>null);
    $v=app(App\Services\Parsing\StatementValidation::class)->check($a,$r,$r['rows']);
    $out['dry_run']=['rows'=>count($r['rows']),'checks'=>$v['checks'],'validated'=>$v['validated'],'row_errors'=>array_values(array_filter(array_map(fn($row)=>['source_row'=>$row['source_row'],'errors'=>$row['errors']??[]],$r['rows']),fn($row)=>$row['errors']!==[]))];
    $goodRows=array_values(array_filter($r['rows'],fn($row)=>empty($row['errors'])));
    $lastRow=end($r['rows']);$debit=$credit=$balanceSum='0.0000';
    foreach($goodRows as $row){$debit=App\Support\Decimal::add($debit,$row['debit']);$credit=App\Support\Decimal::add($credit,$row['credit']);$balanceSum=App\Support\Decimal::add($balanceSum,$row['balance']);}
    if($lastRow && !empty($lastRow['errors']) && $lastRow['debit']!==null && $lastRow['credit']!==null && $lastRow['balance']!==null && $goodRows){
        $out['dry_run']['last_row_totals_compare']=['debit_sum_matches'=>App\Support\Decimal::cmp($lastRow['debit'],$debit)===0,'credit_sum_matches'=>App\Support\Decimal::cmp($lastRow['credit'],$credit)===0,'balance_equals_last_transaction'=>App\Support\Decimal::cmp($lastRow['balance'],end($goodRows)['balance'])===0,'balance_equals_column_sum'=>App\Support\Decimal::cmp($lastRow['balance'],$balanceSum)===0];
    }
}
foreach(BankStatement::where('statement_import_id',$i->id)->latest()->get() as $s){
    $r=StatementParseRun::findOrFail($s->statement_parse_run_id);
    $result=$r->result??[];
    $out['statements'][]=$s->only(['id','status','evidence_status','source_checks','version'])+['rows'=>count($s->normalized_rows??[]),'row_errors'=>array_values(array_filter(array_map(fn($row)=>['source_row'=>$row['source_row'],'errors'=>$row['errors']??[]],$s->normalized_rows??[]),fn($row)=>$row['errors']!==[])),'metadata_present'=>array_map(fn($v)=>$v!==null,array_intersect_key($result['metadata']??[],array_flip(['account','currency','period_start','period_end','opening','closing']))),'result_headers'=>$result['source_headers']??[]];
}
$entityIds=array_merge([$i->id],array_column($out['runs'],'id'),array_column($out['statements'],'id'));
$out['audit']=AuditEvent::whereIn('entity_id',$entityIds)->orderBy('occurred_at')->get()->map(fn($event)=>['action'=>$event->action,'authenticated'=>app(AuditTrailService::class)->authenticate($event->id)])->toArray();
$latestRun=StatementParseRun::where('statement_import_id',$i->id)->latest()->first();
if($latestRun?->status==='completed'){
    $out['inventory_counts']=app(App\Services\Parsing\RowInventory::class)->counts($latestRun->id);
}
if(in_array($i->format,['csv','xlsx'],true)){
    $last=StatementParseRun::where('statement_import_id',$i->id)->latest()->first();
    $source=app(SourceExtractor::class)->extract($path,$i->format,$last?->mapping??[],static fn()=>null);
    $out['source_structure']=[];
    foreach(array_slice($source['grid']??[],0,14) as $row){
        $cells=[];
        foreach($row['cells'] as $cell){
            preg_match_all('/rekening|saldo|periode|tanggal|mata uang|currency|account|period|balance|awal|akhir|debit|debet|kredit|credit|opening|closing|mutasi|transaksi|transaction|date|description|keterangan|branch|amount|nominal|no\.|number|panin|bank/i',(string)$cell,$labels);
            $cells[]=['known_words'=>array_values(array_unique(array_map('strtolower',$labels[0]))),'shape'=>mb_substr(preg_replace('/[\p{L}]/u','A',preg_replace('/\d/','9',(string)$cell)),0,65),'length'=>strlen((string)$cell)];
        }
        $out['source_structure'][]=['source_row'=>$row['source_row'],'cells'=>$cells];
    }
    $out['tail_structure']=[];
    foreach(array_slice($source['grid']??[],-3) as $row){
        $out['tail_structure'][]=['source_row'=>$row['source_row'],'cells'=>array_map(fn($cell)=>['is_total_label'=>preg_match('/^(?:total|grand total|jumlah total)\s*:?\s*$/iD',trim((string)$cell))===1,'empty'=>trim((string)$cell)==='','shape'=>mb_substr(preg_replace('/[\p{L}]/u','A',preg_replace('/\d/','9',(string)$cell)),0,45)],$row['cells'])];
    }
}
echo json_encode($out,JSON_PRETTY_PRINT|JSON_UNESCAPED_SLASHES).PHP_EOL;
