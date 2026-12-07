<?php
// Exact authorized Testing document, guarded local namespace, no parsing/re-upload/approval.
if(PHP_SAPI!=='cli'){exit(1);}
putenv('APP_ENV=local');$_ENV['APP_ENV']=$_SERVER['APP_ENV']='local';
$root=dirname(__DIR__).'/faros-app';require $root.'/vendor/autoload.php';$app=require $root.'/bootstrap/app.php';$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
$c=config('database.connections.mysql');
if(app()->environment()!=='local'||($c['host']??'')!=='127.0.0.1'||(int)($c['port']??0)!==3307||($c['database']??'')!=='faros_phase01_local'||($c['username']??'')!=='faros_p01_local'||$app->configurationIsCached()||!empty($c['url'])){exit(1);}
try{
    $i=App\Models\StatementImport::where('id','like','1cf8ae3b%')->where('format','csv')->where('environment','Testing')->sole();
    $run=App\Models\StatementParseRun::where('statement_import_id',$i->id)->where('status','completed')->latest()->firstOrFail();
    $s=App\Models\BankStatement::where('statement_parse_run_id',$run->id)->firstOrFail();
    $actor=App\Models\User::findOrFail($run->actor_id);
    app(App\Services\AccessControl::class)->authorize($actor,'bank.statement.upload',$i->company_id);
    $before=app(App\Services\Parsing\ParsingProgress::class)->forRun($run);
    if($before['parsing_percent']!==100||$before['validation_percent']!==100){throw new DomainException('Not fully evidenced');}
    $snapshots=App\Models\ApprovedStatementSnapshot::where('bank_statement_id',$s->id)->count();
    if($s->status!=='draft'&&$s->status!=='submitted'){throw new DomainException('Not eligible catchup state');}
    app(App\Services\Parsing\StatementAutoSubmit::class)->attempt($run->id);
    $after=app(App\Services\Parsing\ParsingProgress::class)->forRun($run->fresh());
    echo json_encode(['import_prefix'=>substr($i->id,0,8),'progress'=>$after,'checksum_unchanged'=>$i->checksum===$run->source_checksum,
        'submitted_events'=>App\Models\StatementApproval::where('bank_statement_id',$s->id)->where('action','submitted')->count(),
        'approved_snapshots_before'=>$snapshots,'approved_snapshots_after'=>App\Models\ApprovedStatementSnapshot::where('bank_statement_id',$s->id)->count(),
        'audit_valid'=>app(App\Services\AuditTrailService::class)->verify()],JSON_PRETTY_PRINT)."\n";
    if(($after['statement_status']??null)!=='submitted'){exit(1);}
}catch(Throwable $e){fwrite(STDERR,'Automatic submit refused: '.get_class($e).'. Details withheld.'."\n");exit(1);}
