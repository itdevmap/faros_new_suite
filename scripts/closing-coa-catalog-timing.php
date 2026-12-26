<?php
require __DIR__.'/../faros-app/vendor/autoload.php';
$app=require __DIR__.'/../faros-app/bootstrap/app.php';$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
if(PHP_SAPI!=='cli'||!$app->environment('local')||count($argv)!==3||!preg_match('/^[a-z0-9-]+$/D',$argv[2]))exit(2);
$actor=App\Models\User::findOrFail($argv[1]);
Illuminate\Support\Facades\Http::preventStrayRequests();
$path=__DIR__.'/../docs/evidence/closing/2026-12-24/coa-catalog-01/'.$argv[2].'.json';if(is_file($path))exit(3);
$result=[];
foreach(App\Models\Company::where('is_active',true)->orderBy('company_code')->get() as $c){
 $scope=['ids'=>[$c->id],'environment'=>'Production','source_id'=>null];
 $input=['tab'=>'coa-trend','start_month'=>'2026-11','end_month'=>'2026-11','start'=>'2026-11-01','end'=>'2026-11-30','currency'=>'IDR','coa'=>[],'trend_mode'=>'sbu','company_ids'=>[$c->id],'interval'=>'monthly'];
 $d=microtime(true);$display=app(App\Services\Closing\ClosingDisplay::class)->read($actor,$input,$scope);$ds=round(microtime(true)-$d,3);
 $t=microtime(true);$v=app(App\Services\Closing\ClosingCoaCatalog::class)->read($actor,$input,$scope);
 $result[]=['company'=>$c->company_code,'seconds'=>round(microtime(true)-$t,3),'display_seconds'=>$ds,'display_status'=>$display['status'],'accounts'=>count($v['catalog']),'masters'=>$v['masters'],'issues'=>$v['issues'],'requested_account'=>array_values(array_filter($v['catalog'],fn($a)=>$a['code']==='2.1.2.11'))];
}
file_put_contents($path,json_encode($result,JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR));echo json_encode($result,JSON_THROW_ON_ERROR);
