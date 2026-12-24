<?php
/** Local read-only managed queue benchmark. No finance command or SAP call. */
require __DIR__.'/../faros-app/vendor/autoload.php';
$app=require __DIR__.'/../faros-app/bootstrap/app.php';$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
if(PHP_SAPI!=='cli'||!app()->environment('local')||config('database.connections.mysql.host')!=='127.0.0.1'||(string)config('database.connections.mysql.port')!=='3307'||config('database.connections.mysql.database')!=='faros_phase01_local')exit(2);
Illuminate\Support\Facades\Http::preventStrayRequests();
$actor=App\Models\User::findOrFail(4);$ids=app(App\Services\AccessControl::class)->companyIds($actor,'working_capital.view');
$a=App\Models\BankAccount::whereIn('company_id',$ids)->where('environment','Production')->where('currency_code','IDR')->where('is_active',true)->orderBy('id')->firstOrFail();
$r=Illuminate\Http\Request::create('/capital/installments','GET',['bank_account_id'=>$a->id,'environment'=>'Production','page'=>1]);
$r->attributes->set('faros.context',['mode'=>'operational','company_id'=>null,'source_id'=>null,'environment'=>'Production','revision'=>'CLI-READ-NO-COMMAND']);$r->attributes->set('faros.scope_financial',true);$app->instance('request',$r);$r->setUserResolver(fn()=>$actor);
$stamp=function(){$out=[];foreach(['cash_workflows','cash_snapshots','bank_transactions','reconciliation_cases','approved_statement_snapshots'] as $table){$h=hash_init('sha256');$count=0;foreach(Illuminate\Support\Facades\DB::table($table)->orderBy('id')->cursor() as $row){hash_update($h,json_encode((array)$row,JSON_THROW_ON_ERROR));$count++;}$out[$table]=['count'=>$count,'sha256'=>hash_final($h)];}return $out;};
$before=$stamp();$start=microtime(true);$response=app(App\Http\Controllers\LoanScheduleController::class)->index($r);$initialSeconds=microtime(true)-$start;$first=$response->getData(true);$deadline=microtime(true)+90;
while($response->status()===202&&microtime(true)<$deadline){usleep(500000);$response=app(App\Http\Controllers\LoanScheduleController::class)->index($r);}
$result=$response->getData(true);$ready=$response->status()===200&&isset($result['items']);$total=microtime(true)-$start;$warm=[];
if($ready)foreach(range(1,3) as $i){$t=microtime(true);app(App\Http\Controllers\LoanScheduleController::class)->index($r);$warm[]=microtime(true)-$t;}
$report=['at'=>gmdate('c'),'provenance'=>'Authorized local Production-scope read-only CLI, actual managed display queue. No plan, schedule, approval or SAP command.','initial_status'=>$first['status']??'READY','initial_seconds'=>$initialSeconds,'ready'=>$ready,'total_seconds'=>$total,'warm_seconds'=>$warm,'register_items'=>$ready?count($result['items']):null,'finance_preserved'=>$before===$stamp(),'counts'=>array_map(fn($x)=>$x['count'],$before),'peak_bytes'=>memory_get_peak_usage(true)];
file_put_contents(__DIR__.'/../docs/evidence/weekly-installment-master/2026-12-17/runtime.json',json_encode($report,JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR));echo json_encode($report,JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR);exit($ready&&$report['finance_preserved']?0:2);
