<?php
require __DIR__.'/../faros-app/vendor/autoload.php';$app=require __DIR__.'/../faros-app/bootstrap/app.php';$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
if(PHP_SAPI!=='cli'||!$app->environment('local')||count($argv)!==2)exit(2);
Illuminate\Support\Facades\Http::preventStrayRequests();
$actor=App\Models\User::findOrFail($argv[1]);$dir=__DIR__.'/../docs/evidence/closing/2026-12-23/trend-fast-01';$file=$dir.'/actual-parity.json';if(is_file($file))exit(3);
$tasks=json_decode(file_get_contents($dir.'/after-code.json'),true)['tasks'];$results=[];
foreach($tasks as $t){
 $scope=$t['scope'];$input=$t['input'];app(App\Services\Closing\ClosingAccess::class)->authorize($actor,'coa-trend',$scope['ids']);
 $at=microtime(true);$data=app(App\Services\Closing\ClosingSource::class)->load($scope,$input['start'],$input['end'],$input['currency'],'coa-trend');$sourceSeconds=microtime(true)-$at;
 if($data['issues'])throw new DomainException('ACTUAL_SOURCE_INCOMPLETE');
 $keys=[];foreach($data['members'] as $m)foreach($m['accounts'] as $a)$keys[$a['key']]=true;$input['coa']=array_keys($keys);
 $at=microtime(true);$fast=app(App\Services\Closing\ClosingReport::class)->build($data,$input);$fastSeconds=microtime(true)-$at;
 // Canonical journal-line reader with the existing exact historical prefix.
 $reader=Mockery::mock(App\Services\Closing\ClosingTrendSeries::class);$reader->shouldReceive('lines')->andReturn(null);app()->instance(App\Services\Closing\ClosingTrendSeries::class,$reader);
 $at=microtime(true);$raw=app(App\Services\Closing\ClosingReport::class)->build($data,$input);$rawSeconds=microtime(true)-$at;app()->forgetInstance(App\Services\Closing\ClosingTrendSeries::class);
 $samples=[];foreach($fast['series'] as $key=>$series){$nonzero=false;foreach($series as $months)foreach($months as $amount)if($amount!==null&&App\Services\Closing\ClosingDecimal::cmp($amount,'0')!==0)$nonzero=true;if($nonzero)$samples[$key]=['account'=>$fast['catalog'][$key],'series'=>$series,'matrix'=>array_map(fn($row)=>$row[$key]??null,$fast['matrix'])];if(count($samples)===2)break;}
 $results[]=['company'=>$t['company'],'scope'=>$scope,'input'=>array_replace($input,['coa'=>array_keys($samples)]),'source_auth_seconds'=>round($sourceSeconds,3),'monthly_series_seconds'=>round($fastSeconds,3),'raw_journal_series_seconds'=>round($rawSeconds,3),'all_catalog_series_matrix_equal'=>$fast===$raw,'accounts'=>count($keys),'samples'=>$samples];
 file_put_contents($file,json_encode(['at'=>gmdate('c'),'results'=>$results,'basis'=>'Actual retained SAP publications; canonical-line parity, not independent SAP financial report matching','sap_http_requests'=>0],JSON_PRETTY_PRINT|JSON_UNESCAPED_SLASHES));
 echo json_encode(array_diff_key(end($results),array_flip(['samples','input','scope']))).PHP_EOL;if($fast!==$raw)exit(1);
}
