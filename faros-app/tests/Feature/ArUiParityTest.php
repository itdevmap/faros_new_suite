<?php

namespace Tests\Feature;

use App\Models\{ArDocumentResult, ArExceptionTask, ReconciliationCase};
use App\Services\Reconciliation\{ArAnalysis,ArExceptions,ArWorkspace,InvoiceMatchingStatus};
use App\Services\GlobalSourceContext;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Str;
use Tests\Support\{ArFixture,ReconciliationFixture};
use Tests\TestCase;

class ArUiParityTest extends TestCase
{
    use DatabaseTransactions,ArFixture,ReconciliationFixture;

    protected function setUp(): void
    {
        parent::setUp();
        config(['v2.ar_workspace'=>true]);
        $this->financeFixture();
    }

    public function test_new_page_sizes_are_server_validated_and_configuration_admin_stays_forbidden(): void
    {
        $this->actingAs($this->maker)->getJson('/workspace/ar?mode=operational&per_page=7')->assertUnprocessable()->assertJsonValidationErrors('per_page');
        $this->actingAs($this->admin)->get('/workspace/ar?mode=operational')->assertForbidden();
    }

    public function test_search_form_returns_partial_invoice_customer_and_reference_matches(): void
    {
        $objects = $this->arObjects();
        $objects['Invoices'][0] += ['DocNum' => 26120014, 'CardName' => 'Sumber Makmur', 'NumAtCard' => 'PO-FAROS-7781'];
        $objects['Invoices'][] = array_replace($objects['Invoices'][0], [
            'DocEntry' => 11, 'DocNum' => 26119999, 'TransNum' => 11,
            'CardName' => 'Customer Lain', 'NumAtCard' => 'PO-FAROS-9999',
        ]);
        $snapshot = $this->snapshot($objects);
        $run = app(ArAnalysis::class)->request($this->maker, [
            'sap_snapshot_id' => $snapshot->id, 'cutoff' => '2026-11-02', 'currency' => 'IDR',
            'request_key' => (string) Str::uuid(),
        ], false);
        app(ArAnalysis::class)->execute($run->id);

        $this->actingAs($this->maker)->post('/context/source', ['source_choice' => 'sap:'.$this->source->id])->assertRedirect();
        $filters = [
            '_source_revision' => session(GlobalSourceContext::KEY.'.revision'),
            'return_tab' => 'Daftar Invoice', 'cutoff' => '2026-11-02', 'currency' => 'IDR',
            'date_from' => '2026-10-01', 'per_page' => 8,
        ];

        foreach (['26120014', '120014', 'sumb makm', 'faros-778', 'NO-MATCH'] as $query) {
            $response = $this->post(route('ar.search'), $filters + ['query' => $query])->assertRedirect();
            $url = $response->headers->get('Location');
            $this->assertStringNotContainsString(urlencode($query), $url);
            $this->assertStringContainsString('date_from=2026-10-01', $url);
            $page = $this->get($url)->assertOk()->assertSee('value="'.$query.'"', false);
            $rows = $page->viewData('rows');
            $this->assertSame(8, $rows->perPage());
            $this->assertSame($query === 'NO-MATCH' ? [] : ['10'], $rows->pluck('source_key')->all());
        }

        $response = $this->post(route('ar.search'), $filters + ['query' => ''])->assertRedirect();
        $this->assertStringNotContainsString('search=', $response->headers->get('Location'));
        $this->assertSame(2, $this->get($response->headers->get('Location'))->assertOk()->viewData('rows')->total());
    }

    public function test_closed_invoice_with_incomplete_matching_has_a_filter_and_unique_exception(): void
    {
        config(['performance.prepared_workspaces' => false, 'v2.ar_automatic_approval' => false]);
        $objects = $this->unresolvedAr($this->arObjects());
        $objects['Invoices'][0] = array_replace($objects['Invoices'][0], ['DocNum' => 620001, 'PaidToDate' => '200000']);
        $objects['Invoices'][] = array_replace($objects['Invoices'][0], [
            'DocEntry' => 11, 'DocNum' => 620002, 'TransNum' => 11,
            'DocumentStatus' => 'bost_Open', 'PaidToDate' => '50000',
        ]);
        $objects['Invoices'][] = array_replace($objects['Invoices'][0], [
            'DocEntry' => 12, 'DocNum' => 620003, 'TransNum' => 12, 'Cancelled' => 'tYES',
        ]);
        $snapshot = $this->snapshot($objects);
        $engine = app(ArAnalysis::class);
        $input = ['sap_snapshot_id' => $snapshot->id, 'cutoff' => '2026-11-02', 'currency' => 'IDR'];
        $run = $engine->request($this->maker, $input + ['request_key' => (string) Str::uuid()], false);
        $engine->execute($run->id);
        $docs = ArDocumentResult::where('ar_analysis_run_id', $run->id)->where('family', 'Invoices')->get()->keyBy('source_key');
        $this->actingAs($this->maker)->post('/context/source', ['source_choice' => 'sap:'.$this->source->id])->assertRedirect();
        $url = '/workspace/ar?'.http_build_query([
            'tab' => 'Daftar Invoice', 'matching_status' => ArExceptions::CLOSED_UNMATCHED, 'cutoff' => '2026-11-02',
        ]);
        $page = $this->get($url.'&selected='.$docs['11']->id)->assertOk()
            ->assertSee(ArExceptions::CLOSED_UNMATCHED_LABEL.' (1)')
            ->assertSee('data-ar-closed-unmatched-row', false)->assertSee('data-ar-closed-unmatched-detail', false)
            ->assertSee('Sisa alokasi yang perlu dibuktikan')
            ->assertSee('Sudah terbayar')
            ->assertSee('value="'.ArExceptions::CLOSED_UNMATCHED.'" selected', false);
        $this->assertSame($docs['10']->id, $page->viewData('selected')->id);
        $this->assertSame('WAITING_SOURCE', $page->viewData('selectedData')['matching_status']);
        $this->assertSame(['10'], $page->viewData('rows')->pluck('source_key')->all());
        $this->assertSame('0.0000', $page->viewData('selectedData')['portfolio']['open']);
        $waitingUrl = str_replace(ArExceptions::CLOSED_UNMATCHED, InvoiceMatchingStatus::OPEN_WAITING, $url);
        $waiting = $this->get($waitingUrl.'&selected='.$docs['10']->id)->assertOk()
            ->assertSee('Open (1)')
            ->assertSee('Sudah terbayar sebagian · Ada sisa')
            ->assertSee(ArExceptions::CLOSED_UNMATCHED_LABEL.' (1)')
            ->assertDontSee('data-ar-closed-unmatched-row', false)
            ->assertDontSee('data-ar-closed-unmatched-detail', false);
        $this->assertSame(['11'], $waiting->viewData('rows')->pluck('source_key')->all());
        $this->assertSame($docs['11']->id, $waiting->viewData('selected')->id);
        $this->assertSame(0, ArExceptionTask::where('company_id', $this->company->id)->count());

        $categoryUrl = '/workspace/ar?tab=Daftar+Invoice&cutoff=2026-11-02';
        $paid = $this->get($categoryUrl.'&balance_finding=PAID&selected='.$docs['11']->id)->assertOk()
            ->assertSee('Kategori pembayaran invoice')->assertSee('Sudah terbayar (1)')
            ->assertSee('Sudah terbayar sebagian (1)')
            ->assertSee('Belum ada pembayaran (0)');
        $this->assertSame(['10'], $paid->viewData('rows')->pluck('source_key')->all());
        $this->assertSame($docs['10']->id, $paid->viewData('selected')->id);
        $partial = $this->get($categoryUrl.'&balance_finding=PARTIAL')->assertOk();
        $this->assertSame(['11'], $partial->viewData('rows')->pluck('source_key')->all());
        $historical = $this->get($categoryUrl.'&balance_basis=cutoff&balance_finding=PAID')->assertOk();
        $this->assertSame(0, $historical->viewData('rows')->total());

        $form = ['_source_revision' => session(GlobalSourceContext::KEY.'.revision'), 'category' => ArExceptions::CLOSED_UNMATCHED];
        $first = $this->from($url)->post(route('ar.exceptions.open'), $form + ['document_id' => $docs['10']->id])
            ->assertRedirect()->assertSessionHas('status');
        $this->from($url)->post(route('ar.exceptions.open'), $form + ['document_id' => $docs['10']->id])
            ->assertRedirect($first->headers->get('Location'));
        $task = ArExceptionTask::where('company_id', $this->company->id)->sole();
        $this->assertSame('100000.0000', $task->payload['source_at_open']['allocation_gap']);
        app(ArExceptions::class)->verify($task);
        $this->get($first->headers->get('Location'))->assertOk()->assertSee(ArExceptions::CLOSED_UNMATCHED_LABEL);
        foreach (['11', '12'] as $id) {
            $this->from($url)->post(route('ar.exceptions.open'), $form + ['document_id' => $docs[$id]->id])
                ->assertRedirect($url)->assertSessionHas('control_error');
        }
        $this->assertSame(1, ArExceptionTask::where('company_id', $this->company->id)->count());
        $this->assertSame(0, ReconciliationCase::where('company_id', $this->company->id)->count());

        $manualJournal = array_key_last($objects['JournalEntries']);
        $objects['JournalEntries'][$manualJournal]['JournalEntryLines'][0]['Credit'] = '100000';
        $objects['JournalEntries'][$manualJournal]['JournalEntryLines'][1]['Debit'] = '100000';
        $objects['InternalReconciliations'] = [$this->arIr(1, '100000', '30', 50, 50, 0)];
        $completed = $this->snapshot($objects);
        $newRun = $engine->request($this->maker, ['sap_snapshot_id' => $completed->id, 'request_key' => (string) Str::uuid()] + $input, false);
        $engine->execute($newRun->id);
        $newResult = ArDocumentResult::where('ar_analysis_run_id', $newRun->id)->where('family', 'Invoices')
            ->where('source_key', '10')->sole();
        $this->assertSame('MATCHED', $newResult->matching_status);
        $newPage = $this->get($url.'&snapshot_id='.$completed->id)->assertOk();
        $this->assertSame(0, $newPage->viewData('rows')->total());
        $matchedUrl = str_replace(ArExceptions::CLOSED_UNMATCHED, InvoiceMatchingStatus::CLOSED_MATCHED, $url);
        $matched = $this->get($matchedUrl.'&snapshot_id='.$completed->id)->assertOk()
            ->assertSee('Closed (Matched) (1)');
        $this->assertSame(['10'], $matched->viewData('rows')->pluck('source_key')->all());
        $historicalPaid = $this->get($categoryUrl.'&snapshot_id='.$completed->id.'&balance_basis=cutoff&balance_finding=PAID')->assertOk();
        $this->assertSame(['10'], $historicalPaid->viewData('rows')->pluck('source_key')->all());
    }

    public function test_dashboard_pagination_does_not_change_source_totals_or_other_journey_page_size(): void
    {
        $objects=$this->unresolvedAr($this->arObjects());
        $base=$objects['Invoices'][0];
        $objects['Invoices']=[];
        for($i=0;$i<12;$i++){
            $invoice=$base;$invoice['DocEntry']=100+$i;$invoice['DocNum']=1000+$i;$invoice['TransNum']=10000+$i;
            $objects['Invoices'][]=$invoice;
        }
        $snapshot=$this->snapshot($objects);
        $run=app(ArAnalysis::class)->request($this->maker,['sap_snapshot_id'=>$snapshot->id,'cutoff'=>'2026-11-02','currency'=>'IDR','request_key'=>(string)Str::uuid()],false);
        app(ArAnalysis::class)->execute($run->id);
        $input=['source_id'=>$this->source->id,'cutoff'=>'2026-11-02','currency'=>'IDR'];
        $service=app(ArWorkspace::class);
        $dashboard=$service->data($this->maker,$input,'Dashboard AR');
        $list=$service->data($this->maker,$input,'Daftar Invoice');
        $ten=$service->data($this->maker,$input+['per_page'=>10],'Dashboard AR');
        $this->assertCount(8,$dashboard['rows']);
        $this->assertCount(12,$list['rows']);
        $this->assertSame(15,$list['rows']->perPage());
        $this->assertCount(10,$ten['rows']);
        $this->assertSame(12,$dashboard['rows']->total());
        $this->assertSame($dashboard['summary'],$list['summary']);
        $this->assertSame($dashboard['summary'],$ten['summary']);
        $this->assertNull($dashboard['summary']['open']);
        $this->assertSame(12,$dashboard['summary']['unknown_open']);
    }
}
