<?php

namespace Tests\Feature;

use App\Models\ApDocumentResult;
use App\Models\ArDocumentResult;
use App\Services\Reconciliation\ApAnalysis;
use App\Services\Reconciliation\ArAnalysis;
use App\Services\Reporting\DashboardDisplayVersion;
use App\Support\DashboardPage;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\Client\Factory;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\ApParityFixture;
use Tests\Support\ReconciliationFixture;
use Tests\TestCase;

class DashboardSharedResultsVersionTest extends TestCase
{
    use ApParityFixture, DatabaseTransactions, ReconciliationFixture;

    public static function modules(): array
    {
        return [['ar'], ['ap']];
    }

    #[DataProvider('modules')]
    public function test_dashboard_versions_include_shared_results_without_physical_index_hints(string $module): void
    {
        $this->financeFixture();
        $objects = $module === 'ar' ? $this->arObjects() : $this->apParityObjects();
        $engine = app($module === 'ar' ? ArAnalysis::class : ApAnalysis::class);
        $model = $module === 'ar' ? ArDocumentResult::class : ApDocumentResult::class;
        $previous = [];
        foreach ([0, 1] as $iteration) {
            $snapshot = $this->snapshot($objects);
            $run = $engine->request($this->maker, ['sap_snapshot_id' => $snapshot->id, 'cutoff' => '2026-11-02',
                'currency' => 'IDR', 'request_key' => (string) Str::uuid()], false);
            $engine->execute($run->id);
            $engine->verify($this->maker, $run->fresh());
            $this->assertGreaterThan(0, $model::where($module.'_analysis_run_id', $run->id)->count());
            if ($iteration) {
                $this->assertSame(0, DB::table($module.'_document_results')->where($module.'_analysis_run_id', $run->id)->count());
            }
            $queries = [];
            DB::listen(function ($query) use (&$queries) {
                $queries[] = $query->sql;
            });
            $input = ['company_ids' => [$this->company->id], 'source_id' => $this->source->id,
                'environment' => 'Testing', 'cutoff' => '2026-11-02', 'currency' => 'IDR'];
            foreach (['financial', 'portfolio', 'bank_consolidation'] as $kind) {
                $version = app(DashboardDisplayVersion::class)->read($kind, $input);
                $this->assertSame($version, app(DashboardDisplayVersion::class)->read($kind, $input));
                if ($iteration) {
                    $this->assertNotSame($previous[$kind], $version);
                }
                $previous[$kind] = $version;
            }
            $this->assertTrue(collect($queries)->contains(fn ($sql) => str_contains($sql, $module.'_logical_document_results')));
            $this->assertFalse(collect($queries)->contains(fn ($sql) => str_contains($sql, 'force index ('.$module.'_doc_identity)')));
        }
        $this->give($this->maker, 'finance_accounting_manager');
        config(['v2.dashboard_async_display' => true, 'v2.financial_dashboard_async_display' => true, 'queue.default' => 'database']);
        Http::swap(new Factory);
        Http::preventStrayRequests();
        $this->actingAs($this->maker)->post('/context/source', ['source_choice' => 'sap:'.$this->source->id])->assertRedirect();
        $page = $this->get('/dashboard?'.http_build_query(['mode' => 'operational', 'source_id' => $this->source->id,
            'cutoff' => '2026-11-02', 'period_start' => '2026-11-01']))
            ->assertOk()->assertViewIs(DashboardPage::VIEW)->assertSee('Dashboard Keuangan')->assertDontSee('SQLSTATE');
        Http::assertNothingSent();
        if ($directory = getenv('FAROS_DASHBOARD_FIX_HTML_DIR')) {
            file_put_contents($directory.'/'.$module.'-dashboard.html', $page->getContent());
        }
    }
}
