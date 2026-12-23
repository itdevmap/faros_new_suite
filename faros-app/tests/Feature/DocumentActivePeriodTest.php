<?php

namespace Tests\Feature;

use App\Http\WorkspacePeriod;
use App\Jobs\AnalyzePayables;
use App\Jobs\AnalyzeReceivables;
use App\Jobs\WarmDocumentWorkspace;
use App\Models\ApAnalysisRun;
use App\Models\ArAnalysisRun;
use App\Services\GlobalSourceContext;
use App\Services\Reconciliation\ApAnalysis;
use App\Services\Reconciliation\ArAnalysis;
use App\Services\Reconciliation\DocumentAnalysisResults;
use Dom\HTMLDocument;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\ApParityFixture;
use Tests\Support\ReconciliationFixture;
use Tests\TestCase;

class DocumentActivePeriodTest extends TestCase
{
    use ApParityFixture, DatabaseTransactions, ReconciliationFixture;

    public static function modules(): array
    {
        return [['ar'], ['ap']];
    }

    private function preparePeriod(string $module): array
    {
        config(['v2.ar_workspace' => true, 'v2.ap_workspace' => true, 'performance.prepared_workspaces' => false]);
        $this->financeFixture();
        $this->sap = $this->snapshot($module === 'ar' ? $this->arObjects() : $this->apParityObjects());
        $this->actingAs($this->maker)->post('/context/source', ['source_choice' => 'sap:'.$this->source->id])->assertRedirect();
        Queue::fake();

        return ['module' => $module, 'tab' => 'Daftar Invoice', 'source_id' => $this->source->id,
            'snapshot_id' => $this->sap->id, 'cutoff' => '2026-11-02', 'currency' => 'IDR'];
    }

    #[DataProvider('modules')]
    public function test_first_visit_uses_the_header_month_and_keeps_analysis_manual(string $module): void
    {
        $context = $this->preparePeriod($module);
        $response = $this->get(route('workspace.show', $context))->assertOk()
            ->assertViewHas('f', fn ($f) => $f['date_from'] === '2026-11-01' && $f['date_to'] === '2026-11-30')
            ->assertSee('Periode November 2026')->assertSee('data-document-analysis-start', false)
            ->assertDontSee('Pilih tanggal melalui Periode di header')
            ->assertSessionHas(WorkspacePeriod::DOCUMENT_SESSION_KEY.'.mode', 'month');
        $html = HTMLDocument::createFromString($response->getContent(), LIBXML_NOERROR, 'UTF-8');
        $form = $html->querySelector('[data-document-analysis-start]');
        $this->assertSame('2026-11-01', $form->querySelector('[name=analysis_from]')->getAttribute('value'));
        $this->assertSame('2026-11-02', $form->querySelector('[name=analysis_to]')->getAttribute('value'));
        $model = $module === 'ar' ? ArAnalysisRun::class : ApAnalysisRun::class;
        $this->assertSame(0, $model::where('sap_snapshot_id', $this->sap->id)->count());
        Queue::assertNotPushed(AnalyzeReceivables::class);
        Queue::assertNotPushed(AnalyzePayables::class);
        $other = $module === 'ar' ? 'ap' : 'ar';
        $this->get(route('workspace.show', ['module' => $other]))->assertOk()
            ->assertViewHas('f', fn ($f) => $f['date_from'] === '2026-11-01' && $f['date_to'] === '2026-11-30');
        if ($directory = getenv('FAROS_ACTIVE_PERIOD_VISUAL_DIR')) {
            file_put_contents($directory.'/'.$module.'-initial.html', $response->getContent());
        }
    }

    #[DataProvider('modules')]
    public function test_get_date_selection_survives_leaving_and_switching_modules(string $module): void
    {
        $context = $this->preparePeriod($module);
        $range = ['date_from' => '2026-10-31', 'date_to' => '2026-11-01'];
        $this->get(route('workspace.show', $context + $range))->assertOk()
            ->assertSessionHas(WorkspacePeriod::DOCUMENT_SESSION_KEY.'.from', $range['date_from'])
            ->assertSessionHas(WorkspacePeriod::DOCUMENT_SESSION_KEY.'.to', $range['date_to']);
        $this->get(route('workspace.show', ['module' => $module === 'ar' ? 'ap' : 'ar']))->assertOk()
            ->assertViewHas('f', fn ($f) => $f['date_from'] === $range['date_from'] && $f['date_to'] === $range['date_to']);
        $this->get(route('workspace.show', $context))->assertOk()
            ->assertViewHas('f', fn ($f) => $f['date_from'] === $range['date_from'] && $f['date_to'] === $range['date_to']);
        Queue::assertNotPushed(AnalyzeReceivables::class);
        Queue::assertNotPushed(AnalyzePayables::class);
    }

    #[DataProvider('modules')]
    public function test_manual_analysis_does_not_replace_selected_month_with_available_cutoff(string $module): void
    {
        $context = $this->preparePeriod($module);
        $this->get(route('workspace.show', $context))->assertOk();
        $response = $this->post(route($module.'.analysis'), [
            'sap_snapshot_id' => $this->sap->id, 'cutoff' => '2026-11-02', 'currency' => 'IDR',
            'analysis_from' => '2026-11-01', 'analysis_to' => '2026-11-02', 'request_key' => (string) Str::uuid(),
            '_source_revision' => session(GlobalSourceContext::KEY.'.revision'),
        ])->assertRedirect()
            ->assertSessionHas(WorkspacePeriod::DOCUMENT_SESSION_KEY.'.mode', 'month')
            ->assertSessionHas(WorkspacePeriod::DOCUMENT_SESSION_KEY.'.to', '2026-11-30');
        parse_str(parse_url($response->headers->get('Location'), PHP_URL_QUERY), $query);
        $this->assertSame('2026-11-01', $query['date_from']);
        $this->assertSame('2026-11-30', $query['date_to']);
        $this->assertSame('2026-11-02', $query['analysis_to']);
        $this->get($response->headers->get('Location'))->assertOk()->assertSee('Periode November 2026');
        Queue::assertPushed($module === 'ar' ? AnalyzeReceivables::class : AnalyzePayables::class, 1);
    }

    #[DataProvider('modules')]
    public function test_completed_period_is_used_on_first_visit_without_another_analysis(string $module): void
    {
        $context = $this->preparePeriod($module);
        $engine = app($module === 'ar' ? ArAnalysis::class : ApAnalysis::class);
        $run = $engine->request($this->maker, ['sap_snapshot_id' => $this->sap->id, 'cutoff' => '2026-11-02',
            'currency' => 'IDR', 'analysis_from' => '2026-11-01', 'analysis_to' => '2026-11-02',
            'request_key' => (string) Str::uuid()], false);
        $engine->execute($run->id);
        $this->get(route('workspace.show', $context))->assertOk()
            ->assertViewHas('runs', fn ($runs) => array_column($runs, 'id') === [$run->id])
            ->assertDontSee('data-document-analysis-start', false)->assertSee('Periode November 2026');
        Queue::assertNotPushed(AnalyzeReceivables::class);
        Queue::assertNotPushed(AnalyzePayables::class);
    }

    public function test_view_dates_take_precedence_over_a_broader_analysis_reference(): void
    {
        $period = app(DocumentAnalysisResults::class)->viewPeriod([
            'analysis_from' => '2026-10-01', 'analysis_to' => '2026-12-18',
            'date_from' => '2026-12-01', 'date_to' => '2026-12-31',
        ], '2026-12-18');
        $this->assertSame('2026-12-01', $period->from);
        $this->assertSame('2026-12-18', $period->to);
    }

    #[DataProvider('modules')]
    public function test_header_month_remains_active_with_a_broader_analysis_reference(string $module): void
    {
        $context = $this->preparePeriod($module);
        $this->post(route('context.period'), $context + [
            'action' => 'apply', 'period_mode' => 'month', 'month' => '2026-11',
        ])->assertRedirect()->assertSessionHas(WorkspacePeriod::DOCUMENT_SESSION_KEY.'.mode', 'month');
        $response = $this->get(route('workspace.show', $context + [
            'date_from' => '2026-11-01', 'date_to' => '2026-11-30',
            'analysis_from' => '2026-10-31', 'analysis_to' => '2026-11-02',
        ]))->assertOk()->assertSee('Periode November 2026')
            ->assertSessionHas(WorkspacePeriod::DOCUMENT_SESSION_KEY.'.mode', 'month');
        $html = HTMLDocument::createFromString($response->getContent(), LIBXML_NOERROR, 'UTF-8');
        $this->assertSame('2026-11-01', $html->querySelector('[data-document-analysis-start] [name=analysis_from]')->getAttribute('value'));
        $this->get(route('workspace.show', ['module' => $module === 'ar' ? 'ap' : 'ar']))
            ->assertOk()->assertViewHas('f', fn ($filters) => $filters['date_from'] === '2026-11-01' && $filters['date_to'] === '2026-11-30');
        Queue::assertNotPushed(AnalyzeReceivables::class);
        Queue::assertNotPushed(AnalyzePayables::class);
    }

    #[DataProvider('modules')]
    public function test_prepared_view_receives_the_selected_period_before_cache_preparation(string $module): void
    {
        $context = $this->preparePeriod($module);
        config(['performance.prepared_workspaces' => true, 'queue.default' => 'database']);
        $this->get(route('workspace.show', $context))->assertOk()->assertSee('Periode November 2026');
        Queue::assertPushed(WarmDocumentWorkspace::class, function ($job) use ($module) {
            [$filters] = unserialize(Crypt::decryptString($job->encryptedInput), ['allowed_classes' => false]);

            return $job->module === $module && $filters['date_from'] === '2026-11-01' && $filters['date_to'] === '2026-11-30';
        });
        Queue::assertNotPushed(AnalyzeReceivables::class);
        Queue::assertNotPushed(AnalyzePayables::class);
    }
}
