<?php

namespace Tests\Feature;

use App\Models\ApDocumentResult;
use App\Models\ArDocumentResult;
use App\Services\Reconciliation\ApAnalysis;
use App\Services\Reconciliation\ApAutomation;
use App\Services\Reconciliation\ArAnalysis;
use App\Services\Reconciliation\ArAutomation;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\ApParityFixture;
use Tests\Support\ReconciliationFixture;
use Tests\TestCase;

class SharedAnalysisRecordsTest extends TestCase
{
    use ApParityFixture, DatabaseTransactions, ReconciliationFixture;

    public static function modules(): array
    {
        return [['ar'], ['ap']];
    }

    #[DataProvider('modules')]
    public function test_automatic_analysis_reuses_unchanged_publications_and_rebuilds_changed_ones(string $module): void
    {
        $this->financeFixture();
        config(['v2.'.$module.'_workspace' => true]);
        $ar = $module === 'ar';
        $objects = $ar ? $this->arObjects() : $this->apParityObjects();
        $first = $this->snapshot($objects);
        $engine = app($ar ? ArAnalysis::class : ApAnalysis::class);
        $automation = app($ar ? ArAutomation::class : ApAutomation::class);
        $run = $automation->ensure($this->maker, $first, '2026-11-02', 'IDR');
        $this->assertNotNull($run);
        $engine->execute($run->id);
        $this->assertSame('completed', $run->fresh()->status);
        $next = $this->snapshot($objects);
        $again = $automation->ensure($this->maker, $next, '2026-11-02', 'IDR');
        $this->assertSame($run->id, $again->id);
        $engine->verify($this->maker, $again);
        $objects[$ar ? 'Invoices' : 'PurchaseInvoices'][0]['DocNum'] = 999001;
        $changed = $this->snapshot($objects);
        $this->assertNotSame($run->id, $automation->ensure($this->maker, $changed, '2026-11-02', 'IDR')->id);
    }

    #[DataProvider('modules')]
    public function test_identical_results_share_facts_across_runs_and_snapshots(string $module): void
    {
        $this->financeFixture();
        $ar = $module === 'ar';
        $objects = $ar ? $this->arObjects() : $this->apParityObjects();
        $snapshot = $this->snapshot($objects);
        $engine = app($ar ? ArAnalysis::class : ApAnalysis::class);
        $class = $ar ? ArDocumentResult::class : ApDocumentResult::class;
        $runs = [];
        $physical = null;
        $identities = null;
        foreach ([0, 1] as $iteration) {
            if ($iteration) {
                $snapshot = $this->snapshot($objects);
            }
            $run = $engine->request($this->maker, ['sap_snapshot_id' => $snapshot->id, 'cutoff' => '2026-11-02',
                'currency' => 'IDR', 'request_key' => (string) Str::uuid()], false);
            $engine->execute($run->id);
            $run = $run->fresh();
            $engine->verify($this->maker, $run);
            $rows = $class::where($module.'_analysis_run_id', $run->id)->orderBy('id')->get();
            $this->assertNotEmpty($rows);
            $ids = $rows->pluck('id')->all();
            if ($iteration === 0) {
                $physical = DB::table($module.'_document_results')->where($module.'_analysis_run_id', $run->id)->count();
                $identities = $ids;
            } else {
                $this->assertSame($identities, $ids);
                $this->assertSame(0, DB::table($module.'_document_results')->where($module.'_analysis_run_id', $run->id)->count());
                foreach ($rows as $row) {
                    $this->assertSame($run->id, $row->{$module.'_analysis_run_id'});
                    $this->assertSame($runs[0]->id, $row->origin_run_id);
                    $this->assertSame($run->id, $row->fresh()->{$module.'_analysis_run_id'});
                    $engine->document($row);
                }
                $this->assertSame($physical, DB::table($module.'_current_documents')->where('sap_data_source_id', $this->source->id)->count());
            }
            $runs[] = $run;
        }
        $engine->integrity($runs[0], fresh: false);
        $this->assertSame($physical, DB::table($module.'_document_versions')->count());
    }
}
