<?php
// Read-only, sanitized local evidence: never prints file contents, bank numbers or credentials.
require __DIR__.'/../faros-app/vendor/autoload.php';
$app = require __DIR__.'/../faros-app/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
use Illuminate\Support\Facades\DB;
use App\Models\StatementImport;
use App\Models\StatementParseRun;
use App\Models\BankStatement;
use App\Models\AuditEvent;
use App\Services\AuditTrailService;
use Illuminate\Support\Facades\Storage;
use App\Services\Intake\ScannerHealth;
use App\Services\Intake\IntakeRuntime;
$out = ['at'=>gmdate('c'), 'environment'=>$app->environment(), 'scanner'=>app(ScannerHealth::class)->check(), 'worker'=>app(IntakeRuntime::class)->worker(), 'scanner_binary'=>config('intake.scanner_binary'), 'scanner_database'=>config('intake.scanner_database'), 'documents'=>[], 'queue_counts'=>DB::table('jobs')->select('queue')->selectRaw('COUNT(*) AS count')->groupBy('queue')->get()->toArray()];
foreach (StatementImport::where(fn($q)=>$q->where('id','like','90a5e2a8%')->orWhere('id','like','fc2ce206%'))->get() as $i) {
    $data=$i->only(['id','actor_id','company_id','bank_account_id','environment','format','status','scan_status','checksum','version','error_code','scan_started_at','scan_finished_at']);
    $data['parser_runs']=StatementParseRun::where('statement_import_id',$i->id)->latest()->get()->map(fn($r)=>$r->only(['id','status','error_code','created_at','updated_at']))->toArray();
    $data['original_file_exists']=Storage::disk('statements')->exists($i->private_path);
    $data['original_checksum_valid']=$data['original_file_exists'] && hash_equals($i->checksum,hash_file('sha256',Storage::disk('statements')->path($i->private_path)));
    if(in_array('--source-profile',$argv,true) && $i->scan_status==='clean') {
        app(App\Services\Intake\StatementIntake::class)->assertCleanEvidence($i);
        $path=Storage::disk('statements')->path($i->private_path);
        $extracted=app(App\Services\Parsing\SourceExtractor::class)->extract($path,'csv',['delimiter'=>'comma'],static function(){});
        $text=$extracted['text'];
        foreach(explode("\n",$text) as $lineText) {
            if(preg_match('/^\s*(?:#\s*)?(?:Periode|Period Start|Period End|Periode Awal|Periode Akhir)\s*:/i',$lineText)) {
                preg_match_all('/\d{2}\/\d{2}\/\d{4}|\d{4}-\d{2}-\d{2}/',$lineText,$dateTokens);
                $data['source_profile']['explicit_period_dates'][]=$dateTokens[0];
            }
        }
        $labels=['account'=>'Account|No\.?\s*Rekening|Nomor Rekening','currency'=>'Currency|(?:Tipe |Kode )?Mata Uang','period'=>'Periode|Period Start|Period End|Periode Awal|Periode Akhir','opening'=>'Opening Balance|Saldo Awal','closing'=>'Closing Balance|Saldo Akhir'];
        foreach($labels as $key=>$pattern) {
            preg_match_all('/^\s*(?:#\s*)?(?:'.$pattern.')\s*([:,;=\\t])/mi',$text,$matches);
            $data['source_profile']['metadata_labels'][$key]=['count'=>count($matches[0]),'separators'=>array_values(array_unique($matches[1]))];
        }
        $columnsMethod=new ReflectionMethod(App\Services\Parsing\CsvAutoMapper::class,'columns');
        foreach([','=> 'comma',';'=>'semicolon',"\t"=>'tab'] as $separator=>$name) {
            $h=fopen($path,'rb');$header=null;$columns=null;$dates=[];$rows=0;
            try { for($line=1;($cells=fgetcsv($h,null,$separator,'"',''))!==false;$line++) {
                if($header===null) {try {$columns=$columnsMethod->invoke(app(App\Services\Parsing\CsvAutoMapper::class),array_map(fn($v)=>(string)$v,$cells));}catch(Throwable){$columns=null;}
                    if($columns) {$header=$line;} if($line>=100&&!$header)break;
                    if($name==='comma' && !$header && $line<10) {
                        $kinds=[];
                        foreach($cells as $cell) {
                            preg_match_all('/rekening|saldo|periode|tanggal|mata uang|currency|account|period|balance|awal|akhir|from|to|no\.?|number|cetak|statement|nama|name|bulan|tahun/i',(string)$cell,$tokens);
                            $kinds[]=['known_label_words'=>array_values(array_unique(array_map('strtolower',$tokens[0]))),'length'=>strlen((string)$cell),'has_colon'=>str_contains((string)$cell,':'),'digits'=>strlen(preg_replace('/\D/','',(string)$cell))];
                        }
                        $data['source_profile']['preamble_structure'][]=['line'=>$line,'cells'=>$kinds];
                    }
                } else {
                    $value=trim($cells[$columns['date']]??'');
                    if($value==='')continue;
                    $shape=match(true){preg_match('/^\d{2}\/\d{2}$/D',$value)===1=>'two_part_day_month',preg_match('/^\d{4}-\d{2}-\d{2}$/D',$value)===1=>'ISO_full_date',preg_match('/^\d{2}[\/-]\d{2}[\/-]\d{4}$/D',$value)===1=>'three_part_date',default=>'other'};
                    $dates[$shape]=($dates[$shape]??0)+1;$rows++;
                    if($shape==='other'&&$name==='comma') {
                        $safeDate=preg_replace('/[A-Za-z]/','A',preg_replace('/[0-9]/','9',$value));
                        $data['source_profile']['other_date_cell_shapes'][]=['line'=>$line,'shape'=>mb_substr($safeDate,0,32),'has_total_label'=>(bool)preg_match('/total|saldo|awal|akhir|mutasi|pend|balance|opening|closing/i',$value)];
                        if(!preg_match('/^\x27?\d{2}\/\d{2}\/\d{4}$/D',$value)) {
                            $data['source_profile']['context_row_shapes'][]=['line'=>$line,'cells'=>array_map(fn($v)=>['shape'=>mb_substr(preg_replace('/[A-Za-z]/','A',preg_replace('/[0-9]/','9',(string)$v)),0,50),'known_label'=>preg_match('/^(?:opening balance|closing balance|saldo awal|saldo akhir|credit|debit|mutasi kredit|mutasi debet)\b/i',trim((string)$v),$m)?strtolower($m[0]):null],$cells)];
                        }
                    }
                }
            }}finally{fclose($h);}
            if($header)$data['source_profile']['recognized_tables'][]=['delimiter'=>$name,'header_row'=>$header,'fields'=>array_keys($columns),'post_header_date_shapes'=>$dates,'nonempty_date_cells'=>$rows];
        }
    }
    $data['statements']=BankStatement::where('statement_import_id',$i->id)->get()->map(function($s){
        $d=$s->only(['id','status','environment','bank_account_id','evidence_status','period_start','period_end','source_checks','version']);
        $d['row_count']=count($s->normalized_rows??[]);
        return $d;
    })->toArray();
    $data['audit']=AuditEvent::whereIn('entity_id',array_merge([$i->id],array_column($data['parser_runs'],'id'),array_column($data['statements'],'id')))->orderBy('occurred_at')->get()->map(fn($e)=>['action'=>$e->action,'authenticated'=>app(AuditTrailService::class)->authenticate($e->id)])->toArray();
    $data['presentation']=app(IntakeRuntime::class)->presentation($i,true);
    $out['documents'][]=$data;
}
echo json_encode($out, JSON_PRETTY_PRINT|JSON_UNESCAPED_SLASHES).PHP_EOL;
