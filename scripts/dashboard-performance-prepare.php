<?php
require __DIR__.'/../faros-app/vendor/autoload.php';$app=require __DIR__.'/../faros-app/bootstrap/app.php';$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
if(PHP_SAPI!=='cli'||!app()->environment('local')||config('database.connections.mysql.database')!=='faros_phase01_local')exit(2);
Illuminate\Support\Facades\Http::preventStrayRequests();$kind=$argv[1]??'portfolio';$actor=App\Models\User::findOrFail(4);$input=['company_ids'=>[1],'source_id'=>2,'environment'=>'Production','currency'=>'IDR','cutoff'=>'2026-12-12'];
if($kind==='financial'){$input=app(App\Services\Reporting\ManagementReports::class)->parameters($actor,$input+['period_start'=>'2026-12-01','sla_hours'=>48]);$input['source_id']=2;}
$t=microtime(true);try{$value=app(App\Services\Reporting\DashboardDisplayProjection::class)->read($kind,$actor,$input,true);$out=['kind'=>$kind,'seconds'=>microtime(true)-$t,'status'=>$value['status'],'prepared_at'=>$value['prepared_at'],'data_hash'=>hash('sha256',json_encode($value['data'],JSON_THROW_ON_ERROR))];}
catch(Throwable $e){$out=['failed'=>true,'class'=>get_class($e),'reason'=>$e instanceof DomainException?$e->getMessage():null,'file'=>basename($e->getFile()),'line'=>$e->getLine()];}
Illuminate\Support\Facades\Http::assertNothingSent();file_put_contents(__DIR__.'/../docs/evidence/dashboard-performance/2026-12-13/prepare-'.$kind.'.json',json_encode($out,JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR));echo json_encode($out).PHP_EOL;if(isset($out['failed']))exit(1);
