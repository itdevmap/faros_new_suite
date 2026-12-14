<?php
require __DIR__.'/../faros-app/vendor/autoload.php';$app=require __DIR__.'/../faros-app/bootstrap/app.php';$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
if(PHP_SAPI!=='cli'||!$app->environment('local')||config('database.connections.mysql.database')!=='faros_phase01_local')exit(2);
$module=$argv[1]??'ar';$sourceId=(int)($argv[2]??2);if(!in_array($module,['ar','ap'],true)||!in_array($sourceId,[2,3],true))exit(3);
Illuminate\Support\Facades\Http::preventStrayRequests();$source=App\Models\SapDataSource::findOrFail($sourceId);$actor=App\Models\User::findOrFail(4);app(App\Services\AccessControl::class)->authorize($actor,$module.'.view',$source->company_id);
$snap=App\Models\SapSnapshot::where('sap_data_source_id',$sourceId)->orderByDesc('period_end')->orderByDesc('captured_at')->firstOrFail();
$out=['source_id'=>$sourceId,'module'=>$module,'snapshot_id'=>$snap->id,'raw_object_sizes'=>Illuminate\Support\Facades\DB::table('sap_snapshot_rows')->where('sap_snapshot_id',$snap->id)->selectRaw('object_type, COUNT(*) AS rows_count, SUM(OCTET_LENGTH(payload)) AS encrypted_bytes')->groupBy('object_type')->get()->all()];
// Diagnostic CLI probe only: measure retained projection against its normal16MiB guard.
config(['sap.snapshot_financial_max_bytes'=>64*1024*1024]);$start=microtime(true);
$e=app(App\Services\Reconciliation\SnapshotEvidence::class)->readDocuments($snap->id,$module,$snap->period_end);
$out['authenticated_read_seconds']=round(microtime(true)-$start,3);$out['projection_bytes']=array_map(fn($rows)=>strlen(json_encode($rows,JSON_THROW_ON_ERROR)),$e['objects']);
$analysis=app($module==='ar'?App\Services\Reconciliation\ArAnalysis::class:App\Services\Reconciliation\ApAnalysis::class);$family=$module==='ar'?'Invoices':'PurchaseInvoices';$payments=$module==='ar'?'IncomingPayments':'VendorPayments';$facts=app(App\Services\Reconciliation\DocumentSourceFacts::class);
$summarize=function(array $data):array{$out=['summary'=>$data['summary']];foreach($data['documents'] as $row){$r=&$out['rows'][$row['family']];$r['status'][$row['matching_status']]=($r['status'][$row['matching_status']]??0)+1;foreach($row['reasons'] as $reason)$r['reasons'][$reason]=($r['reasons'][$reason]??0)+1;foreach(['document_total','open_amount','due_date'] as $field)if($row[$field]===null)$r['null'][$field]=($r['null'][$field]??0)+1;unset($r);}return $out;};
$out['original']=$summarize($analysis->calculate($e,$snap->period_end,'IDR'));
foreach([$family,$payments] as $type)$e['objects'][$type]=array_values(array_filter($e['objects'][$type],fn($d)=>!$facts->excluded($d)));
$out['active_only']=$summarize($analysis->calculate($e,$snap->period_end,'IDR'));
$out['peak_memory']=memory_get_peak_usage(true);Illuminate\Support\Facades\Http::assertNothingSent();
$path=__DIR__.'/../docs/evidence/ar-ap-reading/2026-12-13/probe-'.$module.'-'.$sourceId.'.json';file_put_contents($path,json_encode($out,JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR));echo json_encode(['module'=>$module,'source_id'=>$sourceId,'seconds'=>round(microtime(true)-$start,3),'peak_memory'=>$out['peak_memory'],'original'=>$out['original'],'active_only'=>$out['active_only']]).PHP_EOL;
