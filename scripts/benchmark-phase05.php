<?php
// Synthetic extraction/validation only. No database insert or external service call.
putenv('APP_ENV=testing');$_ENV['APP_ENV']=$_SERVER['APP_ENV']='testing';
$root=dirname(__DIR__).'/faros-app';require $root.'/vendor/autoload.php';$app=require $root.'/bootstrap/app.php';$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
$results=[];
foreach([1000,10000] as $count){
    $path=tempnam(sys_get_temp_dir(),'faros-benchmark-');$closing=1000000+$count;$text="#FAROS SYNTHETIC STATEMENT - TEST ONLY\n#Account: QA00001234\n#Currency: IDR\n#Period Start: 2026-11-01\n#Period End: 2026-11-01\n#Opening Balance: 1000000\n#Closing Balance: {$closing}\nDate,Reference,Description,Debit,Credit,Balance\n";
    for($i=1;$i<=$count;$i++)$text.='2026-11-01,REF'.$i.',SYNTHETIC,0,1,'.(1000000+$i)."\n";
    file_put_contents($path,$text);$account=(new App\Models\BankAccount)->forceFill(['id'=>999001,'company_id'=>999001,'environment'=>'Testing','account_number'=>'QA00001234','currency_code'=>'IDR']);$start=hrtime(true);
    try{$r=app(App\Services\Parsing\StatementParser::class)->parse($path,'csv',[],fn()=>null);$v=app(App\Services\Parsing\StatementValidation::class)->check($account,$r,$r['rows']);$results[]=['rows'=>$count,'actual_rows'=>count($r['rows']),'validated'=>$v['validated'],'elapsed_ms'=>round((hrtime(true)-$start)/1000000,2),'peak_memory_bytes'=>memory_get_peak_usage(true)];if(!$v['validated']||count($r['rows'])!==$count)exit(1);}finally{unlink($path);}
}
echo json_encode(['scope'=>'Synthetic CSV extraction and exact-decimal validation; not database approval/concurrent load or100k support','results'=>$results],JSON_PRETTY_PRINT)."\n";
