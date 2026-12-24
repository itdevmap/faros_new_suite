<?php
// Metadata only. No credentials, partner names, journal descriptions or SAP HTTP.
require __DIR__.'/../faros-app/vendor/autoload.php';
$app = require __DIR__.'/../faros-app/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
if (PHP_SAPI !== 'cli' || ! app()->environment('local')) { exit(2); }
Illuminate\Support\Facades\Http::preventStrayRequests();
Illuminate\Support\Facades\DB::statement('SET TRANSACTION READ ONLY');
$out = Illuminate\Support\Facades\DB::transaction(function () {
    $out = ['at' => gmdate('c'), 'migrations' => Illuminate\Support\Facades\DB::table('migrations')->count(), 'sources' => []];
    foreach (App\Models\SapDataSource::where('is_active', true)->get() as $source) {
        $s = App\Models\SapSnapshot::where('sap_data_source_id', $source->id)->orderByDesc('period_end')->orderByDesc('captured_at')->first();
        $item = ['id' => $source->id, 'company_id' => $source->company_id, 'environment' => $source->environment, 'version' => $source->version, 'snapshot' => $s?->only(['id', 'period_start', 'period_end', 'captured_at', 'coverage'])];
        if ($s) {
            $coa = App\Models\SapSnapshotRow::where('sap_snapshot_id', $s->id)->where('object_type', 'ChartOfAccounts')->first()?->payload;
            $je = App\Models\SapSnapshotRow::where('sap_snapshot_id', $s->id)->where('object_type', 'JournalEntries')->first()?->payload;
            $item['coa_fields'] = array_keys($coa ?? []);
            $item['coa_classification_sample'] = array_intersect_key($coa ?? [], array_flip(['AccountType', 'GroupMask', 'ActiveAccount', 'AcctCurrency', 'Currency', 'CashAccount', 'CashFlowRelevant']));
            $item['journal_fields'] = array_keys($je ?? []);
            $item['journal_line_fields'] = array_keys($je['JournalEntryLines'][0] ?? []);
            $item['objects'] = App\Models\SapSnapshotRow::where('sap_snapshot_id', $s->id)->selectRaw('object_type, COUNT(*) AS records')->groupBy('object_type')->get()->toArray();
            $item['classification_inventory'] = [];
            foreach(App\Models\SapSnapshotRow::where('sap_snapshot_id',$s->id)->where('object_type','ChartOfAccounts')->lazyById(50) as $row){
                $p=$row->payload;
                foreach(['U_AA_CF_OPERASIONAL','U_AA_CF_INVESTASI','U_AA_CF_PENDANAAN','U_AA_LB_PROFIT','U_AA_LB_COST','U_AA_GROUP_CF','AccountType','CashFlowRelevant'] as $field){
                    $value=$p[$field]??null;$label=is_scalar($value)?(string)$value:'(null)';
                    $item['classification_inventory'][$field][$label]=($item['classification_inventory'][$field][$label]??0)+1;
                }
            }
        }
        $metadata = app(App\Services\Sap\SapMetadata::class)->current($source);
        $item['metadata_verified'] = $metadata !== null;
        $item['coa_metadata_fields'] = array_keys($metadata?->definitions['ChartOfAccounts']['properties'] ?? []);
        $out['sources'][] = $item;
    }
    return $out;
});
$dir = __DIR__.'/../docs/evidence/closing/2026-12-17';
file_put_contents($dir.'/source-inspection.json', json_encode($out, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));
echo json_encode(array_map(fn($s)=>['source_id'=>$s['id'],'classification_inventory'=>$s['classification_inventory']??[]],$out['sources']), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
