<?php

namespace Tests\Feature;

use App\Models\ApAnalysisRun;
use App\Models\ApDocumentResult;
use App\Models\ArAnalysisRun;
use App\Models\ArDocumentResult;
use App\Services\Reconciliation\ApAnalysis;
use App\Services\Reconciliation\ArAnalysis;
use App\Services\Reconciliation\ApWorkspace;
use App\Services\Reconciliation\ArWorkspace;
use App\Services\Reconciliation\DocumentAnalysisPeriod;
use DOMDocument;
use DOMXPath;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\ApParityFixture;
use Tests\Support\ReconciliationFixture;
use Tests\TestCase;

class DocumentAnalysisPeriodTest extends TestCase
{
    use ApParityFixture, DatabaseTransactions, ReconciliationFixture;

    public static function modules(): array
    {
        return [['ar'], ['ap']];
    }

    #[DataProvider('modules')]
    public function test_document_link_key_is_cleared_when_switching_to_a_different_tab(string $module): void
    {
        $this->financeFixture();
        $isAr = $module === 'ar';
        $invoiceFamily = $isAr ? 'Invoices' : 'PurchaseInvoices';
        $paymentFamily = $isAr ? 'IncomingPayments' : 'VendorPayments';
        $paymentTab = $isAr ? 'Incoming Payments' : 'Outgoing Payments';
        $objects = $isAr ? $this->arObjects() : $this->apParityObjects();
        $snapshot = $this->snapshot($objects);
        $engine = app($isAr ? ArAnalysis::class : ApAnalysis::class);
        $run = $engine->request($this->maker, [
            'sap_snapshot_id' => $snapshot->id, 'cutoff' => '2026-11-02', 'currency' => 'IDR',
            'request_key' => (string) Str::uuid(),
        ], false);
        $engine->execute($run->id);

        $this->actingAs($this->maker)->post('/context/source', ['source_choice' => 'sap:'.$this->source->id])->assertRedirect();
        $context = ['module' => $module, 'snapshot_id' => $snapshot->id, 'cutoff' => $run->cutoff, 'tab' => 'Daftar Invoice'];
        $page = $this->get(route('workspace.show', $context + ['document_key' => $objects[$invoiceFamily][0]['DocEntry']]))
            ->assertOk()->assertViewHas('rows', fn ($rows) => $rows->total() === 1)
            ->assertViewHas('selectedData', fn ($doc) => $doc['family'] === $invoiceFamily);

        $html = new DOMDocument;
        $html->loadHTML($page->getContent(), LIBXML_NOERROR | LIBXML_NOWARNING);
        $links = new DOMXPath($html);
        $paymentUrl = $links->evaluate('string((//details[contains(concat(" ",normalize-space(@class)," ")," ar-journeys ")]//a[normalize-space(.)="'.$paymentTab.'"]/@href)[1])');
        $this->assertNotSame('', $paymentUrl);
        parse_str(parse_url($paymentUrl, PHP_URL_QUERY) ?? '', $query);
        $this->assertArrayNotHasKey('document_key', $query);
        $this->assertSame($snapshot->id, $query['snapshot_id']);
        $payments = $this->get($paymentUrl)->assertOk()->assertViewHas('tab', $paymentTab)
            ->assertViewHas('rows', fn ($rows) => $rows->total() > 0 && $rows->pluck('family')->unique()->values()->all() === [$paymentFamily]);
        $this->get(route('workspace.show', $context + [
            'document_key' => '999999999', 'selected' => $payments->viewData('selected')->id,
        ]))->assertOk()->assertViewHas('rows', fn ($rows) => $rows->total() === 0)
            ->assertViewHas('selectedData', fn ($doc) => $doc === null);
    }

    public function test_snapshot_archive_hides_publications_without_removing_reconciliation_evidence(): void
    {
        $this->financeFixture();
        $old = $this->snapshot($this->arObjects());
        $run = app(ArAnalysis::class)->request($this->maker, [
            'sap_snapshot_id' => $old->id, 'cutoff' => '2026-11-02', 'currency' => 'IDR',
            'request_key' => (string) Str::uuid(),
        ], false);
        $artisan = app(\Illuminate\Contracts\Console\Kernel::class);
        $this->assertSame(0, $artisan->call('faros:sap:archive-snapshots', ['partition' => 'Testing']));
        $batch = json_decode($artisan->output(), true, flags: JSON_THROW_ON_ERROR)['batch'];
        $this->assertNull(\App\Models\SapSnapshot::find($old->id));
        $this->assertDatabaseHas('ar_analysis_runs', ['id' => $run->id, 'sap_snapshot_id' => $old->id]);
        $this->assertTrue(\App\Models\SapSyncRun::withExists([
            'snapshot as has_snapshot' => fn ($query) => $query->withoutGlobalScope(\App\Models\SapSnapshot::ACTIVE_PUBLICATION),
        ])->findOrFail($old->sap_sync_run_id)->has_snapshot);

        $new = $this->snapshot($this->arObjects());
        $this->assertNotNull(\App\Models\SapSnapshot::find($new->id));
        $this->assertSame(0, $artisan->call('faros:sap:archive-snapshots', ['partition' => 'Testing', '--restore-batch' => $batch]));
        $this->assertNotNull(\App\Models\SapSnapshot::find($old->id));
    }

    #[DataProvider('modules')]
    public function test_version_failure_opens_period_picker_and_explicit_retry_loads_verified_results(string $module): void
    {
        $this->financeFixture();
        $isAr = $module === 'ar';
        $engine = app($isAr ? ArAnalysis::class : ApAnalysis::class);
        $snapshot = $this->snapshot($isAr ? $this->arObjects() : $this->apParityObjects());
        $input = ['sap_snapshot_id' => $snapshot->id, 'cutoff' => '2026-11-02', 'currency' => 'IDR'];
        $range = ['analysis_from' => '2026-10-31', 'analysis_to' => '2026-11-02'];
        $versionCode = strtoupper($module).'_ANALYSIS_CODE_CHANGED';

        $oldFull = $engine->request($this->maker, $input + ['request_key' => (string) Str::uuid()], false);
        $engine->failed($oldFull->id, $versionCode);
        $oldFull->update(['input_hash' => str_repeat('b', 64)]);
        $failed = $engine->request($this->maker, $input + $range + ['request_key' => (string) Str::uuid()], false);
        $engine->failed($failed->id, $versionCode);

        config(['performance.prepared_workspaces' => false]);
        Queue::fake();
        $this->actingAs($this->maker)->post('/context/source', ['source_choice' => 'sap:'.$this->source->id])->assertRedirect();
        $context = ['module' => $module, 'snapshot_id' => $snapshot->id, 'cutoff' => $input['cutoff']];
        $this->get(route('workspace.show', $context))
            ->assertOk()->assertSee('data-document-analysis-start', false)
            ->assertViewHas('f', fn ($filters) => $filters['date_from'] === '2026-11-01' && $filters['date_to'] === '2026-11-30')
            ->assertDontSee($versionCode)->assertSee('data-workspace-period', false)->assertDontSee('ar-period-panel', false);
        $url = route('workspace.show', $context + $range + ['tab' => 'Matching Workspace']);
        $this->get($url)->assertOk()->assertSee('Versi analisis atau sumber telah berubah.')
            ->assertDontSee($versionCode)->assertSee('data-document-analysis-start', false)
            ->assertSee('value="2026-10-31"', false);
        Queue::assertNothingPushed();

        $requestKey = (string) Str::uuid();
        $retry = $this->post(route($module.'.analysis'), $input + $range + [
            '_source_revision' => session(\App\Services\GlobalSourceContext::KEY.'.revision'), 'request_key' => $requestKey,
        ])->assertRedirect()->assertSessionHas('status');
        $run = $failed->newQuery()->where('request_key', hash('sha256', $requestKey))->sole();
        $this->assertNotSame($failed->id, $run->id);
        $engine->execute($run->id);
        $this->assertSame($range, $engine->verify($this->maker, $run->fresh())['analysis_period']);
        $this->get($retry->headers->get('Location'))->assertOk()
            ->assertSee('class="ar-document-number"', false)->assertDontSee('Versi analisis atau sumber telah berubah.');

        $currentFull = $engine->request($this->maker, $input + ['request_key' => (string) Str::uuid()], false);
        $engine->execute($currentFull->id);
        $obsoleteQueued = $engine->request($this->maker, $input + ['request_key' => (string) Str::uuid()], false);
        $obsoleteQueued->update(['input_hash' => str_repeat('c', 64)]);
        $data = app($isAr ? ArWorkspace::class : ApWorkspace::class)->data($this->maker, [
            'source_id' => $this->source->id, 'snapshot_id' => $snapshot->id, 'cutoff' => $input['cutoff'],
        ], 'Dashboard '.strtoupper($module));
        $this->assertSame([$currentFull->id], array_column($data['runs'], 'id'));
        $this->assertSame([], $data['processing']);
        $this->assertFalse($data['analysisNeedsPeriod']);
    }

    #[DataProvider('modules')]
    public function test_covered_dates_reuse_results_on_range_form_header_and_post(string $module): void
    {
        $this->financeFixture();
        $isAr = $module === 'ar';
        $engine = app($isAr ? ArAnalysis::class : ApAnalysis::class);
        $model = $isAr ? ArAnalysisRun::class : ApAnalysisRun::class;
        $snapshot = $this->snapshot($isAr ? $this->arObjects() : $this->apParityObjects());
        $input = ['sap_snapshot_id' => $snapshot->id, 'cutoff' => '2026-11-02', 'currency' => 'IDR'];
        $broad = ['analysis_from' => '2026-10-31', 'analysis_to' => '2026-11-01'];
        $run = $engine->request($this->maker, $input + $broad + ['request_key' => (string) Str::uuid()], false);
        $engine->execute($run->id);

        config(['performance.prepared_workspaces' => false]);
        Queue::fake();
        $this->actingAs($this->maker)->post('/context/source', ['source_choice' => 'sap:'.$this->source->id])->assertRedirect();
        $context = ['module' => $module, 'tab' => 'Matching Workspace', 'snapshot_id' => $snapshot->id, 'cutoff' => $input['cutoff']];
        $narrow = ['analysis_from' => '2026-10-31', 'analysis_to' => '2026-10-31'];
        $this->get(route('workspace.show', $context + $narrow))
            ->assertOk()->assertSee('class="ar-document-number"', false)
            ->assertSee('data-workspace-period', false)->assertDontSee('data-document-analysis-start', false);
        $empty = ['analysis_from' => '2026-11-01', 'analysis_to' => '2026-11-01'];
        $this->get(route('workspace.show', $context + $empty))
            ->assertOk()->assertDontSee('class="ar-document-number"', false)
            ->assertDontSee('data-document-analysis-start', false);

        foreach (['2026-11-02', '2026-10-31', '2026-11-01'] as $index => $end) {
            $period = $this->post(route('context.period'), $context + [
                'action' => 'apply', 'period_mode' => 'range', 'from' => '2026-10-31', 'to' => $end, 'pinned' => '1',
            ])->assertRedirect();
            $page = $this->get($period->headers->get('Location'))->assertOk();
            if ($index === 0) {
                $page->assertSee('data-document-analysis-start', false);
            } else {
                $page->assertSee('class="ar-document-number"', false)->assertDontSee('data-document-analysis-start', false);
            }
        }
        $this->get(route('workspace.show', $context + ['date_from' => '2026-11-01', 'date_to' => '2026-11-01']))
            ->assertOk()->assertDontSee('class="ar-document-number"', false)->assertDontSee('data-document-analysis-start', false);

        $url = route($module.'.analysis');
        $input['_source_revision'] = session(\App\Services\GlobalSourceContext::KEY.'.revision');
        foreach ([$broad, $narrow] as $period) {
            $response = $this->post($url, $input + $period + ['request_key' => (string) Str::uuid()])
                ->assertRedirect()->assertSessionHas('status', 'Hasil analisis '.strtoupper($module).' yang tersedia dipakai untuk rentang pilihan.');
            $this->get($response->headers->get('Location'))->assertOk()->assertSee('class="ar-document-number"', false);
        }
        $this->assertSame(1, $model::where('sap_snapshot_id', $snapshot->id)->count());
        Queue::assertNothingPushed();

        $throughCutoff = $engine->request($this->maker, $input + [
            'analysis_from' => '2026-10-31', 'analysis_to' => '2026-11-02', 'request_key' => (string) Str::uuid(),
        ], false);
        $engine->execute($throughCutoff->id);
        $this->get(route('workspace.show', $context + ['date_from' => '2026-10-31', 'date_to' => '2026-11-03']))
            ->assertOk()->assertSee('class="ar-document-number"', false)->assertDontSee('data-document-analysis-start', false);

        $full = $engine->request($this->maker, $input + ['request_key' => (string) Str::uuid()], false);
        $engine->execute($full->id);
        $this->get(route('workspace.show', $context + ['analysis_from' => '2026-11-02', 'analysis_to' => '2026-11-02']))
            ->assertOk()->assertDontSee('class="ar-document-number"', false)->assertDontSee('data-document-analysis-start', false);
        $this->get(route('workspace.show', $context + ['analysis_from' => '2026-10-31', 'analysis_to' => '2026-11-02']))
            ->assertOk()->assertSee('class="ar-document-number"', false)->assertDontSee('data-document-analysis-start', false);
        $this->assertSame(3, $model::where('sap_snapshot_id', $snapshot->id)->count());
        Queue::assertNothingPushed();
    }

    #[DataProvider('modules')]
    public function test_only_explicit_covered_period_starts_a_matching_run(string $module): void
    {
        $this->financeFixture();
        $isAr = $module === 'ar';
        $objects = $isAr ? $this->arObjects() : $this->apParityObjects();
        $snapshot = $this->snapshot($objects);
        $model = $isAr ? ArAnalysisRun::class : ApAnalysisRun::class;
        $job = $isAr ? \App\Jobs\AnalyzeReceivables::class : \App\Jobs\AnalyzePayables::class;
        Queue::fake();
        config(['performance.prepared_workspaces' => false]);
        $this->actingAs($this->maker)->post('/context/source', ['source_choice' => 'sap:'.$this->source->id])->assertRedirect();
        $url = route('workspace.show', ['module' => $module, 'tab' => 'Matching Workspace', 'snapshot_id' => $snapshot->id]);
        $this->get($url)->assertOk()->assertSee('data-workspace-period', false)->assertSee('data-document-analysis-start', false);
        Queue::assertNothingPushed();

        $endpoint = route($module.'.analysis');
        $input = [
            'sap_snapshot_id' => $snapshot->id, 'cutoff' => '2026-11-02', 'currency' => 'IDR',
            '_source_revision' => session(\App\Services\GlobalSourceContext::KEY.'.revision'), 'request_key' => (string) Str::uuid(),
        ];
        $this->postJson($endpoint, $input)->assertUnprocessable()->assertJsonValidationErrors(['analysis_from', 'analysis_to']);
        $this->postJson($endpoint, $input + ['analysis_from' => '2026-11-02', 'analysis_to' => '2026-11-01'])
            ->assertUnprocessable()->assertJsonValidationErrors('analysis_to');
        $this->from($url)->post($endpoint, $input + ['analysis_from' => '2026-10-30', 'analysis_to' => '2026-11-01'])
            ->assertRedirect($url)->assertSessionHas('control_error');
        Queue::assertNothingPushed();

        $range = ['analysis_from' => '2026-10-31', 'analysis_to' => '2026-11-01'];
        $response = $this->post($endpoint, $input + $range)->assertRedirect()->assertSessionHas('status');
        $this->assertStringContainsString('analysis_from=2026-10-31', $response->headers->get('Location'));
        $this->assertStringContainsString('analysis_to=2026-11-01', $response->headers->get('Location'));
        $run = $model::where('sap_snapshot_id', $snapshot->id)->where('request_key', hash('sha256', $input['request_key']))->sole();
        $this->assertSame($range, $run->payload['analysis_period']);
        $this->post($endpoint, array_replace($input + $range, ['request_key' => (string) Str::uuid()]))->assertRedirect();
        $this->from($url)->post($endpoint, array_replace($input + $range, ['analysis_to' => '2026-11-02']))
            ->assertRedirect($url)->assertSessionHas('control_error');
        Queue::assertPushed($job, 1);
    }

    #[DataProvider('modules')]
    public function test_scope_limits_invoices_and_preserves_cross_period_payment_capacity(string $module): void
    {
        $this->financeFixture();
        $isAr = $module === 'ar';
        $family = $isAr ? 'Invoices' : 'PurchaseInvoices';
        $paymentFamily = $isAr ? 'IncomingPayments' : 'VendorPayments';
        $engine = app($isAr ? ArAnalysis::class : ApAnalysis::class);
        $workspace = app($isAr ? ArWorkspace::class : ApWorkspace::class);
        $model = $isAr ? ArAnalysisRun::class : ApAnalysisRun::class;
        $resultModel = $isAr ? ArDocumentResult::class : ApDocumentResult::class;
        $objects = $isAr ? $this->arObjects() : $this->apParityObjects();

        $objects[$family][0]['DocTotal'] = $objects[$family][0]['PaidToDate'] = '100000';
        $objects[$family][] = array_replace($objects[$family][0], [
            'DocEntry' => 11, 'TransNum' => 11, 'DocNum' => 911, 'DocDate' => '2026-11-01',
        ]);
        foreach ($objects['JournalEntries'][3]['JournalEntryLines'] as &$line) {
            $line['Debit'] = $line['Debit'] === '200000' ? '100000' : $line['Debit'];
            $line['Credit'] = $line['Credit'] === '200000' ? '100000' : $line['Credit'];
        }
        unset($line);
        $objects['JournalEntries'][] = array_replace($objects['JournalEntries'][3], [
            'JdtNum' => 11, 'Original' => 11, 'ReferenceDate' => '2026-11-01',
        ]);
        $payment = &$objects[$paymentFamily][0];
        $payment['PaymentAccounts'] = [];
        $payment['DocDate'] = '2026-11-02';
        $payment['PaymentInvoices'][0]['SumApplied'] = '100000';
        $payment['PaymentInvoices'][0]['LinkDate'] = null;
        $payment['PaymentInvoices'][] = array_replace($payment['PaymentInvoices'][0], ['DocEntry' => 11, 'LineNum' => 1]);
        unset($payment);
        $objects['JournalEntries'][1]['ReferenceDate'] = '2026-11-02';
        $objects['JournalEntries'][1]['UseAutoStorno'] = 'tNO';
        $objects['JournalEntries'][1]['StornoDate'] = null;

        $snapshot = $this->snapshot($objects);
        $input = ['sap_snapshot_id' => $snapshot->id, 'cutoff' => '2026-11-02', 'currency' => 'IDR'];
        $scope = ['analysis_from' => '2026-11-01', 'analysis_to' => '2026-11-01'];
        $full = $engine->request($this->maker, $input + ['request_key' => (string) Str::uuid()], false);
        $engine->execute($full->id);
        $filtered = $engine->request($this->maker, $input + $scope + ['request_key' => (string) Str::uuid()], false);
        $engine->execute($filtered->id);

        $this->assertNotSame($full->input_hash, $filtered->input_hash);
        $this->assertSame($scope, $engine->verify($this->maker, $filtered->fresh())['analysis_period']);
        $this->assertSame($full->id, DocumentAnalysisPeriod::fullRuns($model::query(), $module)->whereIn('id', [$full->id, $filtered->id])->sole()->id);
        $fullRows = $resultModel::where($module.'_analysis_run_id', $full->id)->get()->keyBy('source_key');
        $rows = $resultModel::where($module.'_analysis_run_id', $filtered->id)->get()->keyBy('source_key');
        $this->assertCount(2, $rows);
        $this->assertSame('MATCHED', $rows['11']->matching_status);
        $this->assertSame($engine->document($fullRows['11']), $engine->document($rows['11']));
        $this->assertSame($engine->document($fullRows['20']), $engine->document($rows['20']));
        $this->assertSame('0.0000', $rows['20']->unapplied_amount);
        $this->assertSame('200000.0000', $rows['20']->applied_amount);
        $this->assertSame($paymentFamily, $rows['20']->family);

        $filters = ['source_id' => $this->source->id, 'snapshot_id' => $snapshot->id, 'cutoff' => '2026-11-02', 'currency' => 'IDR'];
        $active = $workspace->data($this->maker, $filters + $scope, 'Matching Workspace');
        $this->assertSame(['11'], $active['rows']->pluck('source_key')->all());
        $this->assertSame($filtered->id, $active['runs'][0]->id);
        $general = $workspace->data($this->maker, $filters, 'Daftar Invoice');
        $this->assertSame($full->id, $general['runs'][0]->id);
        $this->assertSame(2, $general['rows']->total());

        $first = $engine->request($this->maker, $input + [
            'analysis_from' => '2026-10-31', 'analysis_to' => '2026-11-01', 'request_key' => (string) Str::uuid(),
        ], false);
        $engine->execute($first->id);
        $second = $engine->request($this->maker, $input + [
            'analysis_from' => '2026-11-01', 'analysis_to' => '2026-11-02', 'request_key' => (string) Str::uuid(),
        ], false);
        $engine->execute($second->id);

        $union = ['analysis_from' => '2026-10-31', 'analysis_to' => '2026-11-02'];
        $combined = $workspace->data($this->maker, $filters + $union, 'Matching Workspace');
        $this->assertSame([$second->id, $first->id], array_column($combined['runs'], 'id'));
        $this->assertTrue($combined['summary']['coverage_complete']);
        $this->assertSame(1, $combined['verifiedSourceCount']);
        $this->assertSame(2, $combined['summary']['documents']);
        $this->assertSame(1, $combined['summary']['payments']);
        $this->assertSame([$second->id, $first->id], $combined['rows']->pluck($module.'_analysis_run_id')->all());
        $this->assertSame('200000.0000', $combined['summary']['automatic_amount']);

        config(['performance.prepared_workspaces' => false]);
        Queue::fake();
        $this->actingAs($this->maker)->post('/context/source', ['source_choice' => 'sap:'.$this->source->id])->assertRedirect();
        $this->get(route('workspace.show', ['module' => $module, 'tab' => 'Matching Workspace'] + $filters + $union))
            ->assertOk()->assertSee('2 hasil analisis dipakai')->assertSee('aria-label="Ringkasan '.strtoupper($module).' dan aging"', false)
            ->assertDontSee('<details class="ar-overview', false)->assertDontSee('data-document-analysis-start', false)
            ->assertSessionHas('faros.document_period.from', '2026-10-31');
        $other = $isAr ? 'ap' : 'ar';
        $this->get(route('workspace.show', ['module' => $other]))->assertOk()
            ->assertSee('Periode 31 Okt', false)->assertSessionHas('faros.document_period.to', '2026-11-02');
        $this->get(route('workspace.show', ['module' => $module, 'tab' => 'Matching Workspace'] + $filters))
            ->assertOk()->assertSee('2 hasil analisis dipakai')->assertDontSee('data-document-analysis-start', false);
        $this->post(route($module.'.analysis'), $input + $union + [
            '_source_revision' => session(\App\Services\GlobalSourceContext::KEY.'.revision'),
            'request_key' => (string) Str::uuid(),
        ])->assertRedirect()->assertSessionHas('status', 'Hasil analisis '.strtoupper($module).' yang tersedia dipakai untuk rentang pilihan.');
        $this->assertSame(4, $model::where('sap_snapshot_id', $snapshot->id)->count());
        Queue::assertNothingPushed();

        config(['v2.dashboard_async_display' => false]);
        $portfolio = app(\App\Services\Reconciliation\DashboardDocumentPortfolio::class)->read($this->maker, [
            'company_ids' => [$this->company->id], 'source_id' => $this->source->id,
            'environment' => 'Testing', 'currency' => 'IDR', 'cutoff' => '2026-11-02',
        ]);
        $this->assertSame(2, $portfolio[$module]['documents']);
    }
}
