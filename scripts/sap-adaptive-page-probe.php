<?php
// Synthetic transport-only proof of the actual decoder guard under constrained memory.
require __DIR__.'/../faros-app/vendor/autoload.php';
$app=require __DIR__.'/../faros-app/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
if(!app()->environment('testing'))exit(2);
App\Services\TestDatabaseGuard::assertSafe(app()->environment(),config('database.connections.'.config('database.default')),$app->configurationIsCached());
config(['sap.page_size'=>100,'sap.max_pages'=>10,'sap.max_records'=>1000,'sap.production_enabled'=>true,
    'sap.endpoints'=>['erp.example.invalid:50000'=>['192.0.2.10']]]);
$source=new App\Models\SapDataSource(['company_id'=>321,'environment'=>'Production','company_db'=>'SYNTHETIC',
    'base_url'=>'https://erp.example.invalid:50000/b1s/v2','credentials'=>['verify_tls'=>true]]);
$sizes=[];$progress=[];$count=0;$exact=true;
Illuminate\Support\Facades\Http::fake(function($request)use(&$sizes){
    $size=(int)substr($request->header('Prefer')[0],strlen('odata.maxpagesize='));$sizes[]=$size;
    parse_str(parse_url($request->url(),PHP_URL_QUERY),$query);$offset=(int)($query['$skip']??0);
    $rows=[];
    for($i=$offset+1;$i<=min(105,$offset+$size);$i++)$rows[]=['DocEntry'=>$i,'DocDate'=>'2025-01-01','DocTotal'=>'EXACT_DECIMAL_LEXEME','Text'=>str_repeat('synthetic ',2100)];
    $data=['value'=>$rows];if($offset+count($rows)<105)$data['@odata.nextLink']='Invoices?$skip='.($offset+count($rows));
    return Illuminate\Support\Facades\Http::response(str_replace('"EXACT_DECIMAL_LEXEME"','9999999999999999.1234',json_encode($data,JSON_THROW_ON_ERROR)));
});
foreach(app(App\Services\Sap\SapClient::class)->pages($source,'Invoices','2025-01-01','2025-12-31',function($n)use(&$progress){$progress[]=$n;})as$page){
    foreach($page as$row){$count++;$exact=$exact&&$row['DocEntry']===$count&&$row['DocTotal']==='9999999999999999.1234';}
    unset($page,$row);
}
echo json_encode(['rows'=>$count,'requested_sizes'=>$sizes,'progress'=>$progress,'exact_values'=>$exact,'peak_bytes'=>memory_get_peak_usage(true)],JSON_THROW_ON_ERROR);
