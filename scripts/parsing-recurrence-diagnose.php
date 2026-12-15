<?php
require __DIR__.'/../faros-app/vendor/autoload.php';
$app=require __DIR__.'/../faros-app/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
if(PHP_SAPI!=='cli'||!$app->environment('local'))exit(2);
$db=Illuminate\Support\Facades\DB::class;
$out=['at'=>gmdate('c'),'worker'=>app(App\Services\Intake\IntakeRuntime::class)->worker(),
 'imports'=>$db::table('statement_imports')->orderByDesc('created_at')->limit(15)->get(['id','company_id','bank_account_id','format','status','scan_status','error_code','created_at','scan_started_at','scan_finished_at']),
 'runs'=>$db::table('statement_parse_runs')->orderByDesc('created_at')->limit(20)->get(['id','statement_import_id','status','error_code','created_at','started_at','completed_at']),
 'jobs'=>$db::table('jobs')->orderBy('id')->get(['id','queue','attempts','reserved_at','available_at','created_at'])->map(fn($j)=>$j),
 'failed'=>$db::table('failed_jobs')->orderByDesc('id')->limit(8)->get(['id','queue','failed_at'])->all(),
 'migrations'=>$db::table('migrations')->count()];
$out['probes']=[];
foreach(App\Models\StatementImport::orderByDesc('created_at')->limit(4)->get() as $i){
 $a=App\Models\BankAccount::findOrFail($i->bank_account_id);
 $path=app(App\Services\Intake\StatementIntake::class)->privatePath($i);
 $src=app(App\Services\Parsing\SourceExtractor::class)->extract($path,$i->format,[],fn()=>null);
 $headers=[];$dates=[];
 foreach($src['grid'] as $row){
  $cells=$row['cells'];
  if(count(array_filter($cells,fn($v)=>preg_match('/^(date|tanggal|posting date|transaction date|saldo|balance|debit|credit|keterangan|description)$/i',trim($v))))>=2)$headers[]=$cells;
  foreach($cells as $v)if(preg_match('~^\d{1,2}[/.-]\d{1,2}[/.-]\d{2,4}(?:\s+\d{2}:\d{2}(?::\d{2})?)?$~D',trim($v)))$dates[]=trim($v);
 }
 $attempts=[];
 foreach(['auto','dmy','mdy'] as $order){try{
  $r=app(App\Services\Parsing\StatementParser::class)->parse($path,$i->format,['mode'=>'auto','date_order'=>$order,'inventory_errors'=>true],fn()=>null);
  $v=app(App\Services\Parsing\StatementValidation::class)->check($a,$r,$r['rows'],$i->checksum);
  $attempts[$order]=['rows'=>count($r['rows']),'checks'=>$v['checks']??$v];
 }catch(Throwable $e){$attempts[$order]=['error'=>preg_match('/^[A-Z0-9_]+$/D',$e->getMessage())?$e->getMessage():get_class($e),'location'=>basename($e->getFile()).':'.$e->getLine()];}}
 $shape=[];
 if($a->bank_code==='CIMB')foreach($src['grid'] as $row){$shape[]=['row'=>$row['source_row'],'cells'=>array_map(fn($v)=>preg_match('/^[\d.,+\-\/\s:()]+$/D',trim($v))?(preg_match('/^\d{10,}$/D',trim($v))?'[private]':$v):(preg_match('/^(?:Date|Time|Transaction Description|Exchange Rate|Transaction Amount|Balance|Account|Currency|Period|Opening|Closing|Beginning|Ending|Total|From|To|IDR|Saldo|Periode|Search Criteria|Search By|Transaction Date|Transaction Period|Statement Period|Start|End|Debit|Credit)/i',trim($v))?preg_replace('/\d{5,}/','[private]', $v):'[text]'),$row['cells'])];}
 $out['probes'][]=['id'=>$i->id,'bank'=>$a->bank_code,'grid_rows'=>count($src['grid']),'header_candidates'=>$headers,'date_samples'=>array_slice(array_values(array_unique($dates)),0,14),'rate_values'=>($a->bank_code==='CIMB'?array_map(fn($r)=>$r['cells'][3]??null,array_slice($src['grid'],6,2)):[]),'attempts'=>$attempts,'history_date'=>($a->bank_code==='CIMB'?preg_replace_callback('/[A-Za-z]+/',fn($m)=>preg_match('/^(Jan(?:uary)?|Feb(?:ruary)?|Mar(?:ch)?|Apr(?:il)?|May|Jun(?:e)?|Jul(?:y)?|Aug(?:ust)?|Sep(?:tember)?|Oct(?:ober)?|Nov(?:ember)?|Dec(?:ember)?|From|To)$/iD',$m[0])?$m[0]:'?', $src['grid'][4]['cells'][1]??''):null),'meta_labels'=>array_map(fn($r)=>$r['cells'][0]??'',array_slice($src['grid'],0,5)),'shape'=>$shape,'explicit_dates'=>preg_match_all('~\b(?:\d{2}/\d{2}/\d{4}|\d{4}[-/]\d{2}[-/]\d{2}|\d{1,2}\s+(?:January|February|March|April|May|June|July|August|September|October|November|December)\s+\d{4})\b~i',$src['text'],$dm)?array_values(array_unique($dm[0])):[]];
}
$dir=__DIR__.'/../docs/evidence/parsing-recurrence/2026-12-14';if(!is_dir($dir))mkdir($dir,0700,true);
file_put_contents($dir.'/diagnosis.json',json_encode($out,JSON_PRETTY_PRINT));
echo json_encode($out,JSON_PRETTY_PRINT);
