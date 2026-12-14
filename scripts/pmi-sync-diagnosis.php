<?php
// Read-only metadata and response sizes; never output business payload or credentials.
require __DIR__.'/../faros-app/vendor/autoload.php';
$app = require __DIR__.'/../faros-app/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
if (!app()->environment('local')) throw new RuntimeException('Local diagnostic only');
$source = App\Models\SapDataSource::withoutGlobalScope('workspace_source')->findOrFail(3);
if ($source->company_id !== 3 || $source->company_db !== 'PMI' || $source->environment !== 'Production') throw new RuntimeException('Source mismatch');
$runs = App\Models\SapSyncRun::withoutGlobalScope('workspace_source')->where('sap_data_source_id', 3)->orderByDesc('created_at')->limit(10)->get();
$out = ['observed_at'=>now('Asia/Jakarta')->toIso8601String(), 'worker'=>app(App\Services\Sap\SapRuntime::class)->worker(), 'memory_limit'=>ini_get('memory_limit'), 'page_size'=>config('sap.page_size'), 'max_pages'=>config('sap.max_pages'), 'max_records'=>config('sap.max_records'), 'runs'=>$runs->map(fn($r)=>$r->only(['id','actor_id','source_version','status','error_code','fetched_count','completed_objects','period_start','period_end','object_types','started_at','completed_at']))->all()];
if (in_array('--reproduce', $argv, true)) {
    $sizes=[]; $count=0;
    Illuminate\Support\Facades\Http::globalResponseMiddleware(function($response) use (&$sizes) {
        $sizes[]=$response->getBody()->getSize();
        if(count($sizes)>10) array_shift($sizes);
        return $response;
    });
    try {
        app(App\Services\Sap\SapClient::class)->session($source, function($client) use($source,&$count) {
            foreach($client->pages($source,'Invoices','2025-01-01','2025-12-31',function($n) use(&$count){$count=$n;}) as $page) unset($page);
        });
        $result='completed';
    } catch (DomainException $e) {$result=$e->getMessage();}
    $out['reproduction']=['object'=>'Invoices','validated_records'=>$count,'last_response_sizes'=>$sizes,'result'=>$result,'memory_used'=>memory_get_usage(true),'peak_memory'=>memory_get_peak_usage(true)];
}
if (in_array('--probe', $argv, true)) {
    $out['probes'] = app(App\Services\Sap\SapClient::class)->session($source, function($client) use($source) {
        $sizes=[];
        foreach ([100, 20] as $pageSize) {
            config(['sap.page_size'=>$pageSize]);
            $response=$client->send($source,'GET','Invoices', ['$orderby'=>'DocEntry asc', '$filter'=>"DocDate ge '2025-01-01' and DocDate le '2025-12-31'"]);
            $bytes=$response->toPsrResponse()->getBody()->getSize();
            try { App\Support\DecimalJson::checkMemoryBudget($bytes); $budget='fits'; } catch (DomainException $e) {$budget=$e->getMessage();}
            $sizes[]=['object'=>'Invoices','requested_page_size'=>$pageSize,'response_bytes'=>$bytes,'memory_used'=>memory_get_usage(true),'memory_budget'=>$budget];
            unset($response);
        }
        return $sizes;
    });
}
echo json_encode($out, JSON_PRETTY_PRINT|JSON_UNESCAPED_SLASHES|JSON_THROW_ON_ERROR).PHP_EOL;
