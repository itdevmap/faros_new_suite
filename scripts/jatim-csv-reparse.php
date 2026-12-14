<?php
// Exact user-confirmed Jatim source; use existing permission, signed mapping, idempotency and queue guards.
require __DIR__.'/../faros-app/vendor/autoload.php';
$app=require __DIR__.'/../faros-app/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
$i=App\Models\StatementImport::findOrFail('6f42fb5c-9ca0-4925-b5da-8f17fdfd2f96');
$actor=App\Models\User::findOrFail($i->actor_id);
app(App\Services\AccessControl::class)->authorize($actor,'bank.statement.upload',$i->company_id);
$a=app(App\Services\Parsing\StatementParsing::class)->ready($i);
if(!$app->environment('local')||$i->company_id!==1||$i->environment!=='Production'||$i->bank_account_id!==5||$a->bank_code!=='JATIM'||$i->format!=='csv'){throw new RuntimeException('JATIM_REPARSE_SCOPE_REFUSED');}
$r=app(App\Services\Parsing\StatementParsing::class)->request($actor,$i->id,['request_key'=>(string)Ramsey\Uuid\Uuid::uuid5(Ramsey\Uuid\Uuid::NAMESPACE_URL,'faros:jatim-csv-repair:20261211:'.$i->id),'mapping'=>['mode'=>'auto','date_order'=>'dmy']]);
echo json_encode(['import_id'=>$i->id,'run_id'=>$r->id,'status'=>$r->status,'mapping'=>['mode'=>'auto','date_order'=>'dmy']],JSON_PRETTY_PRINT).PHP_EOL;
