<?php
// Exact user-confirmed export period; default read-only, --request uses existing permission/audit/queue API.
require __DIR__.'/../faros-app/vendor/autoload.php';
$app=require __DIR__.'/../faros-app/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
$i=App\Models\StatementImport::findOrFail('90a5e2a8-edb3-4c44-a464-62ba166653bf');
$actor=App\Models\User::findOrFail($i->actor_id);
app(App\Services\AccessControl::class)->authorize($actor,'bank.statement.upload',$i->company_id);
$account=app(App\Services\Parsing\StatementParsing::class)->ready($i);
if (!$app->environment('local') || $i->company_id!==1 || $i->environment!=='Production' || $i->bank_account_id!==4 || $account->bank_code!=='BCA' || $i->format!=='csv') {
    throw new RuntimeException('CSV_PERIOD_SCOPE_REFUSED');
}
// User separately confirmed DD/MM/YYYY and exact download selection 1–10 December2026.
$mapping=['mode'=>'auto','date_order'=>'dmy','period'=>['start'=>'2026-12-01','end'=>'2026-12-10','confirmed'=>true]];
$out=['import_id'=>$i->id,'mapping'=>$mapping,'mode'=>'read-only'];
if (in_array('--verify',$argv,true)) {
    $run=App\Models\StatementParseRun::where('statement_import_id',$i->id)->latest()->firstOrFail();
    $statement=App\Models\BankStatement::where('statement_parse_run_id',$run->id)->sole();
    $proof=app(App\Services\Parsing\StatementEvidence::class)->check($statement);
    $out+=['run_id'=>$run->id,'run_status'=>$run->status,'statement_status'=>$statement->status,'period_provenance'=>$proof['result']['period_confirmation']??null,'checks'=>$proof['validation']['checks'],'validated'=>$proof['validation']['validated'],'approved_at'=>$statement->approved_at];
    $out['mode']='verified-persisted-evidence';
} elseif (in_array('--request',$argv,true)) {
    $run=app(App\Services\Parsing\StatementParsing::class)->request($actor,$i->id,['request_key'=>(string)Ramsey\Uuid\Uuid::uuid5(Ramsey\Uuid\Uuid::NAMESPACE_URL,'faros:csv-period-confirmation:20261212:'.$i->id),'mapping'=>$mapping]);
    $out+=['run_id'=>$run->id,'run_status'=>$run->status]; $out['mode']='authorized-request';
} else {
    $r=app(App\Services\Parsing\StatementParser::class)->parse(app(App\Services\Intake\StatementIntake::class)->privatePath($i),'csv',['mode'=>'auto','date_order'=>'dmy','inventory_errors'=>true],static fn()=>null);
    if ($r['metadata']['period_start']!==null || $r['metadata']['period_end']!==null) { throw new RuntimeException('SOURCE_PERIOD_ALREADY_EXISTS'); }
    $r['metadata']['period_start']=$mapping['period']['start']; $r['metadata']['period_end']=$mapping['period']['end'];
    $v=app(App\Services\Parsing\StatementValidation::class)->check($account,$r,$r['rows']);
    $out+=['row_count'=>count($r['rows']),'checks'=>$v['checks'],'validated'=>$v['validated']];
}
echo json_encode($out,JSON_PRETTY_PRINT).PHP_EOL;
