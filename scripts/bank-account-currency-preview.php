<?php
// Authenticated retained-evidence preview, no jobs/configuration/financial writes.
require __DIR__.'/../faros-app/vendor/autoload.php';
$app=require __DIR__.'/../faros-app/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
if(PHP_SAPI!=='cli'||!$app->environment('local')||config('database.connections.mysql.host')!=='127.0.0.1'||(int)config('database.connections.mysql.port')!==3307||config('database.connections.mysql.database')!=='faros_phase01_local')exit(2);
Illuminate\Support\Facades\Http::preventStrayRequests();
Illuminate\Support\Facades\DB::statement('SET SESSION TRANSACTION READ ONLY');
$actor=App\Models\User::findOrFail(4);
$source=App\Models\SapDataSource::findOrFail(4);
if($source->company_id!==4||$source->environment!=='Production'||App\Models\Company::findOrFail(4)->company_code!=='MAP')exit(3);
$out=Illuminate\Support\Facades\DB::transaction(function()use($actor){
    $out=['at_wib'=>now('Asia/Jakarta')->toIso8601String(),'engine'=>App\Services\Reconciliation\SmartBankMatching::ENGINE,'source_id'=>4,'company_id'=>4,'environment'=>'Production','read_only'=>true,'configured_local_currency'=>config('sap.local_currencies.4'),'accounts'=>[]];
    foreach(App\Models\BankAccount::where('company_id',4)->where('sap_data_source_id',4)->where('environment','Production')->where('is_active',true)->orderBy('id')->get() as $a){
        app(App\Services\AccessControl::class)->authorize($actor,'bank.match.view',4);
        $s=App\Models\ApprovedStatementSnapshot::where('bank_account_id',$a->id)->orderByDesc('period_end')->firstOrFail();
        $snapshot=App\Models\SapSnapshot::where('company_id',4)->where('sap_data_source_id',4)->where('environment','Production')->where('period_start','<=',$s->period_start)->where('period_end','>=',$s->period_end)->orderByDesc('captured_at')->firstOrFail();
        $e=app(App\Services\Reconciliation\SnapshotEvidence::class)->readBank($snapshot->id,$a->id,$s->period_end);
        $lines=app(App\Services\Reconciliation\BankReconciliation::class)->lines($e,$a,$s->period_end);
        $graph=app(App\Services\Reconciliation\BankCandidateGraph::class)->index($e,$a,$s->period_end);
        $documents=app(App\Services\Reconciliation\BankAllocationDocuments::class)->index($e,$a,$lines,$s->period_end);
        $tx=App\Models\BankTransaction::where('bank_account_id',$a->id)->whereBetween('transaction_date',[$s->period_start,$s->period_end])->get();
        $banks=app(App\Services\Reconciliation\BankReconciliation::class)->bankBatch($tx,$s->period_end);
        $workbench=app(App\Services\Reconciliation\BankMatchingWorkbench::class)->data($actor,$a,$snapshot->id,$s->period_end,new Illuminate\Pagination\LengthAwarePaginator($tx,$tx->count(),50),null);
        $out['accounts'][]=['account_id'=>$a->id,'bank'=>$a->bank_code,'tail'=>$a->last_six,'registered_currency'=>$a->currency_code,'statement_currency'=>$s->currency_code,'snapshot_id'=>$snapshot->id,'cutoff'=>$s->period_end,'source_authenticated'=>true,'verified_bank_rows'=>count($banks),'gl_lines'=>count($lines),'gl_amount_basis'=>array_count_values(array_column($lines,'amount_basis')),'graph_candidates'=>count($graph),'verified_relationships'=>count(array_filter($graph,fn($r)=>$r['relationship_proven'])),'document_rows'=>count($documents),'labels'=>array_count_values(array_column($workbench['labels'],'label')),'latest'=>$workbench['latest']?->only(['id','status','error_code','processed','total'])];
        unset($e,$lines,$graph,$documents,$banks,$workbench,$tx);
    }
    return $out;
});
Illuminate\Support\Facades\Http::assertNothingSent();$out['sap_http']=0;
$dir=__DIR__.'/../docs/evidence/bank-account-currency/2026-12-15';
file_put_contents($dir.'/preview-'.gmdate('His').'.json',json_encode($out,JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR));
echo json_encode($out,JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR).PHP_EOL;
