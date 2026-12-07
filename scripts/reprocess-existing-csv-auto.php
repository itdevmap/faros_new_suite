<?php
// User-authorized exact local Testing upload only. No credential output, SAP, approval or original edits.
if(PHP_SAPI!=='cli'){exit(1);}
putenv('APP_ENV=local');$_ENV['APP_ENV']=$_SERVER['APP_ENV']='local';
$root=dirname(__DIR__).'/faros-app';require $root.'/vendor/autoload.php';$app=require $root.'/bootstrap/app.php';$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
$c=config('database.connections.mysql');
if(app()->environment()!=='local'||($c['host']??'')!=='127.0.0.1'||(int)($c['port']??0)!==3307||($c['database']??'')!=='faros_phase01_local'||($c['username']??'')!=='faros_p01_local'||$app->configurationIsCached()||!empty($c['url'])){exit(1);}
try{
    $i=App\Models\StatementImport::where('id','like','1cf8ae3b%')->where('format','csv')->where('environment','Testing')->sole();
    $service=app(App\Services\Parsing\StatementParsing::class);$service->ready($i);
    $actor=App\Models\User::findOrFail($i->actor_id);
    app(App\Services\AccessControl::class)->authorize($actor,'bank.statement.upload',$i->company_id);
    if(in_array('--status',$argv,true)){
        $run=App\Models\StatementParseRun::where('statement_import_id',$i->id)->where('parser_version','like','faros-csv-auto-v2%')->latest()->firstOrFail();
        $s=App\Models\BankStatement::where('statement_parse_run_id',$run->id)->first();
        $proof=$s?app(App\Services\Parsing\StatementEvidence::class)->check($s):null;
        echo json_encode(['import_prefix'=>substr($i->id,0,8),'scan'=>$i->scan_status,'parser_status'=>$run->status,'error_code'=>$run->error_code,'rows'=>$proof?count($proof['rows']):null,'statement_status'=>$s?->status,'validation'=>$proof['validation']['checks']??null,'checksum_unchanged'=>$i->checksum===$run->source_checksum,'audit_valid'=>app(App\Services\AuditTrailService::class)->verify()],JSON_PRETTY_PRINT)."\n";
    }else{
        $prior=App\Models\BankStatement::where('statement_import_id',$i->id)->where('status','!=','superseded')->get();
        foreach($prior as$s){
            $priorRun=App\Models\StatementParseRun::findOrFail($s->statement_parse_run_id);
            if(!in_array('--retry-incomplete',$argv,true)||$s->status!=='draft'||$s->evidence_status!=='incomplete'||$s->maker_id!==$actor->id||!str_starts_with($priorRun->parser_version,'faros-csv-auto-v2')){throw new DomainException('Existing statement: review before reprocessing');}
        }
        $key=(string)Ramsey\Uuid\Uuid::uuid5(Ramsey\Uuid\Uuid::NAMESPACE_URL,'faros:csv-auto-v2.1:'.$i->id);
        $run=$service->request($actor,$i->id,['request_key'=>$key,'mapping'=>['mode'=>'auto']]);
        echo json_encode(['status'=>$run->status,'parser_version'=>$run->parser_version,'original_preserved'=>true])."\n";
    }
}catch(Throwable $e){fwrite(STDERR,'CSV retry refused: '.get_class($e).'. Details withheld; check authorized UI safely.'."\n");exit(1);}
