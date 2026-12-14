<?php
require __DIR__.'/../faros-app/vendor/autoload.php';$app=require __DIR__.'/../faros-app/bootstrap/app.php';$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
if(PHP_SAPI!=='cli'||!$app->environment('local')||config('database.connections.mysql.database')!=='faros_phase01_local')exit(2);
$module=$argv[1]??'ar';$sourceId=(int)($argv[2]??2);if(!in_array($module,['ar','ap'],true)||!in_array($sourceId,[2,3],true))exit(3);
Illuminate\Support\Facades\Http::preventStrayRequests();$writes=[];Illuminate\Support\Facades\DB::listen(function($q)use(&$writes){if(preg_match('/^\s*(insert|update|delete|replace|alter|drop|create)\b/i',$q->sql,$m))$writes[]=$m[1];});
$source=App\Models\SapDataSource::findOrFail($sourceId);$actor=App\Models\User::findOrFail(4);app(App\Services\AccessControl::class)->authorize($actor,$module.'.view',$source->company_id);
$snap=App\Models\SapSnapshot::where('sap_data_source_id',$sourceId)->orderByDesc('period_end')->orderByDesc('captured_at')->firstOrFail();$start=microtime(true);
$e=app(App\Services\Reconciliation\SnapshotEvidence::class)->readDocuments($snap->id,$module,$snap->period_end);$read=microtime(true)-$start;
$engine=app($module==='ar'?App\Services\Reconciliation\ArAnalysis::class:App\Services\Reconciliation\ApAnalysis::class);$data=$engine->calculate($e,$snap->period_end,'IDR');
$out=['module'=>$module,'source_id'=>$sourceId,'snapshot_id'=>$snap->id,'cutoff'=>$snap->period_end,'source_version'=>$source->version,'normal_projection_budget'=>config('sap.snapshot_financial_max_bytes',16*1024*1024),'projection_bytes'=>array_map(fn($rows)=>strlen(json_encode($rows,JSON_THROW_ON_ERROR)),$e['objects']),'authenticated_read_seconds'=>round($read,3),'calculation_seconds'=>round(microtime(true)-$start-$read,3),'peak_memory'=>memory_get_peak_usage(true),'summary'=>$data['summary'],'rows'=>[]];
foreach($data['documents'] as $p){
 $r=&$out['rows'][$p['family']];$r['count']=($r['count']??0)+1;
 foreach(['matching_status','sap_status'] as $field)$r[$field][$p[$field]]=($r[$field][$p[$field]]??0)+1;
 foreach($p['reasons'] as $reason)$r['reasons'][$reason]=($r['reasons'][$reason]??0)+1;
 foreach(['document_total','open_amount','due_date'] as $field)if($p[$field]===null)$r['null'][$field]=($r['null'][$field]??0)+1;
 if(isset($p['source_header']))foreach(['total','due_date'] as $field)if($p['source_header'][$field]===null)$r['source_header_null'][$field]=($r['source_header_null'][$field]??0)+1;
 if(isset($p['portfolio'])){
  $v=$p['portfolio'];$r['portfolio_states'][$v['state']]=($r['portfolio_states'][$v['state']]??0)+1;
  if($v['state']!=='CANCELED'&&$v['open']!==null){$r['known_native_open']=App\Support\Decimal::add($r['known_native_open']??'0',$v['open']);$r['known_native_overdue']=App\Support\Decimal::add($r['known_native_overdue']??'0',$v['overdue']);}
  foreach($v['reasons'] as $reason)$r['portfolio_reasons'][$reason]=($r['portfolio_reasons'][$reason]??0)+1;
  if($v['open']===null){$raw=collect($e['objects'][$p['family']])->first(fn($i)=>(string)$i['DocEntry']===$p['source_key']);$r['unknown_native'][]=['source_key'=>$p['source_key'],'reasons'=>$v['reasons'],'header'=>$p['source_header'],'DocTotal'=>$raw['DocTotal']??null,'PaidToDate'=>$raw['PaidToDate']??null,'DownPaymentAmount'=>$raw['DownPaymentAmount']??null];}
 }
 unset($r);
}
Illuminate\Support\Facades\Http::assertNothingSent();$out['writes']=$writes;
$file=__DIR__.'/../docs/evidence/ar-ap-reading/2026-12-13/retained-'.$module.'-'.$sourceId.'.json';file_put_contents($file,json_encode($out,JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR));
echo json_encode(['module'=>$module,'source_id'=>$sourceId,'seconds'=>round(microtime(true)-$start,3),'control_problems'=>$out['summary']['control_problems'],'rows'=>$out['rows']]).PHP_EOL;
