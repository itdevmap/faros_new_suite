<?php
require __DIR__.'/../faros-app/vendor/autoload.php';
$app=require __DIR__.'/../faros-app/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
if (!$app->environment('local') || config('database.connections.mysql.database')!=='faros_phase01_local') throw new RuntimeException('LOCAL_SCOPE_REQUIRED');
Illuminate\Support\Facades\Http::preventStrayRequests();
$out=['worker'=>app(App\Services\Intake\IntakeRuntime::class)->worker(),'imports'=>[]];
foreach(['9c073e8d','48780d22','4a9bb439'] as $prefix){
 $i=App\Models\StatementImport::where('id','like',$prefix.'%')->sole();
 $a=App\Models\BankAccount::findOrFail($i->bank_account_id);
 $runs=App\Models\StatementParseRun::where('statement_import_id',$i->id)->latest()->get();
 $s=App\Models\BankStatement::where('statement_import_id',$i->id)->latest()->first();
 $row=['id'=>$i->id,'bank'=>$a->bank_code,'account_id'=>$a->id,'company_id'=>$i->company_id,'environment'=>$i->environment,'scan'=>$i->scan_status,'format'=>$i->format,'runs'=>$runs->map(fn($r)=>['id'=>$r->id,'status'=>$r->status,'error'=>$r->error_code,'date_order'=>$r->mapping['date_order']??'auto','mode'=>$r->mapping['mode']??null])->all(),'statement_status'=>$s?->status];
 if($s){$ev=app(App\Services\Parsing\StatementEvidence::class)->check($s);$row['checks']=$ev['validation']['checks'];}
 $path=Illuminate\Support\Facades\Storage::disk('statements')->path($i->private_path);
 if(is_file($path)&&$i->scan_status==='clean'){
  $row['checksum_matches']=hash_file('sha256',$path)===$i->checksum;
  $bytes=file_get_contents($path);$row['bytes']=['bom'=>bin2hex(substr($bytes,0,4)),'nul'=>substr_count($bytes,"\0"),'cr'=>substr_count($bytes,"\r"),'lf'=>substr_count($bytes,"\n")];
  if($i->format==='csv'){
   foreach(['comma','semicolon','tab'] as $delimiter){$g=app(App\Services\Parsing\SourceExtractor::class)->extract($path,'csv',['delimiter'=>$delimiter],static fn()=>null)['grid'];$row['delimiter_shapes'][$delimiter]=array_map(fn($r)=>count($r['cells']),array_slice($g,0,3));
    $row['safe_headers'][$delimiter]=array_values(array_filter($g[0]['cells']??[],fn($v)=>preg_match('/^[A-Za-z _().\/-]{2,45}$/D',trim($v))));}
  }
  $grid=app(App\Services\Parsing\SourceExtractor::class)->extract($path,$i->format,[],static fn()=>null)['grid'];
  $row['row_count']=count($grid);
  if($i->format==='csv'&&count($grid)===1){$row['cell_shapes']=array_map(fn($v)=>['length'=>strlen($v),'numeric'=>is_numeric($v),'date'=>preg_match('/^\d{1,4}[\/-]\d{1,2}[\/-]\d{1,4}$/D',trim($v))===1,'embedded_newline'=>str_contains($v,"\n"),'equals'=>str_contains($v,'=')],$grid[0]['cells']);}
  if($i->format==='xls'){try{$res=app(App\Services\Parsing\StatementParser::class)->parse($path,'xls',['mode'=>'auto','date_order'=>'dmy','inventory_errors'=>true],static fn()=>null);$row['dmy_dry_run']=['rows'=>count($res['rows']),'period'=>[$res['metadata']['period_start'],$res['metadata']['period_end']],'checks'=>app(App\Services\Parsing\StatementValidation::class)->check($a,$res,$res['rows'])['checks']];}catch(DomainException $e){$row['dmy_error']=$e->getMessage();}}
  if($s){$src=$ev['result']['metadata']['account']??'';$reg=$a->account_number;$row['identity_comparison']=['source_length'=>strlen($src),'registered_length'=>strlen($reg),'exact'=>$src===$reg,'numeric_both'=>ctype_digit($src)&&ctype_digit($reg),'leading_zero_equivalent'=>ltrim($src,'0')===ltrim($reg,'0')];}
  if($i->format==='xls'){$row['date_tokens']=[];foreach($grid as $r){foreach($r['cells'] as $cell){if(preg_match_all('/\b\d{1,2}\/\d{1,2}\/\d{4}\b/',$cell,$m))$row['date_tokens']=array_merge($row['date_tokens'],$m[0]);}}$row['date_tokens']=array_values(array_unique($row['date_tokens']));}
  if($s){$row['source_account_last_six']=substr($ev['result']['metadata']['account']??'',-6);$row['registered_account_last_six']=$a->last_six;}
  $row['header_candidates']=[];
  foreach(array_slice($grid,0,100) as $r){$labels=array_values(array_filter($r['cells'],fn($v)=>preg_match('/^(?:date|tanggal|keterangan|description|debit|credit|debet|kredit|saldo|balance|amount|nominal|transaction date|posting date|value date|transaction description|withdrawal|deposit|running balance|currency|reference|ref no|no\.?|uraian|tgl transaksi|tgl|tanggal transaksi)$/iD',trim($v))));if(count($labels)>=2)$row['header_candidates'][]=['row'=>$r['source_row'],'labels'=>$labels];}
 }
 $out['imports'][]=$row;
}
$dir=__DIR__.'/../docs/evidence/statement-parse-recurrence/2026-12-12';if(!is_dir($dir))mkdir($dir,0700,true);
file_put_contents($dir.'/diagnosis.json',json_encode($out,JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR));
echo json_encode($out,JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR);
