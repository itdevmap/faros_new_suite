<?php

namespace Tests\Feature;

use App\Services\Reconciliation\{ApAnalysis,ApWorkspace};
use App\Models\{ApDocumentResult, ApExceptionTask, ReconciliationCase};
use App\Services\GlobalSourceContext;
use App\Services\Reconciliation\{ApExceptions, ClosedInvoiceStatus, InvoiceMatchingStatus};
use App\Support\DocumentRunDisplay;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Str;
use Tests\Support\{ApParityFixture,ReconciliationFixture};
use Tests\TestCase;

class ApUiParityTest extends TestCase
{
    use DatabaseTransactions,ApParityFixture,ReconciliationFixture;

    protected function setUp(): void
    {
        parent::setUp();
        config(['v2.ap_workspace'=>true]);
        $this->financeFixture();
    }

    public function test_new_page_sizes_are_server_validated_and_configuration_admin_stays_forbidden(): void
    {
        $this->actingAs($this->maker)->getJson('/workspace/ap?mode=operational&per_page=7')->assertUnprocessable()->assertJsonValidationErrors('per_page');
        $this->actingAs($this->admin)->get('/workspace/ap?mode=operational')->assertForbidden();
    }

    public function test_dashboard_pagination_does_not_change_source_totals_or_other_journey_page_size(): void
    {
        $objects=$this->apParityUnresolved($this->apParityObjects());
        $base=$objects['PurchaseInvoices'][0];
        $objects['PurchaseInvoices']=[];
        for($i=0;$i<12;$i++){
            $invoice=$base;$invoice['DocEntry']=100+$i;$invoice['DocNum']=1000+$i;$invoice['TransNum']=10000+$i;
            $objects['PurchaseInvoices'][]=$invoice;
        }
        $snapshot=$this->snapshot($objects);
        $run=app(ApAnalysis::class)->request($this->maker,['sap_snapshot_id'=>$snapshot->id,'cutoff'=>'2026-11-02','currency'=>'IDR','request_key'=>(string)Str::uuid()],false);
        app(ApAnalysis::class)->execute($run->id);
        $input=['source_id'=>$this->source->id,'cutoff'=>'2026-11-02','currency'=>'IDR'];
        $service=app(ApWorkspace::class);
        $dashboard=$service->data($this->maker,$input,'Dashboard AP');
        $list=$service->data($this->maker,$input,'Daftar Invoice');
        $ten=$service->data($this->maker,$input+['per_page'=>10],'Dashboard AP');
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

    public function test_closed_invoice_gap_is_a_distinct_filter_and_investigation_category(): void
    {
        config(['performance.prepared_workspaces' => false]);
        $objects = $this->apParityUnresolved($this->apParityObjects());
        $objects['PurchaseInvoices'][0] = array_replace($objects['PurchaseInvoices'][0], [
            'DocNum' => 620101, 'PaidToDate' => '200000',
        ]);
        $objects['PurchaseInvoices'][] = array_replace($objects['PurchaseInvoices'][0], [
            'DocEntry' => 11, 'DocNum' => 620102, 'TransNum' => 11,
            'DocumentStatus' => 'bost_Open', 'PaidToDate' => '0',
        ]);
        $objects['PurchaseInvoices'][] = array_replace($objects['PurchaseInvoices'][0], [
            'DocEntry' => 12, 'DocNum' => 620103, 'TransNum' => 12, 'Cancelled' => 'tYES',
        ]);
        $snapshot = $this->snapshot($objects);
        $engine = app(ApAnalysis::class);
        $run = $engine->request($this->maker, [
            'sap_snapshot_id' => $snapshot->id, 'cutoff' => '2026-11-02', 'currency' => 'IDR',
            'request_key' => (string) Str::uuid(),
        ], false);
        $engine->execute($run->id);
        $docs = ApDocumentResult::where('ap_analysis_run_id', $run->id)->where('family', 'PurchaseInvoices')->get()->keyBy('source_key');
        $this->actingAs($this->maker)->post('/context/source', ['source_choice' => 'sap:'.$this->source->id])->assertRedirect();
        $scope = ['tab' => 'Daftar Invoice', 'cutoff' => $run->cutoff];
        $url = '/workspace/ap?'.http_build_query($scope + ['matching_status' => ClosedInvoiceStatus::KEY]);
        $page = $this->get($url.'&selected='.$docs['11']->id)->assertOk()
            ->assertSee(ClosedInvoiceStatus::LABEL.' (1)')
            ->assertSee('data-ap-closed-unmatched-row', false)
            ->assertSee('data-ap-closed-unmatched-detail', false)
            ->assertSee('Sisa alokasi yang perlu dibuktikan')
            ->assertSee('Sudah terbayar')
            ->assertSee('data-progress-status="CLOSED_UNMATCHED"', false);
        $this->assertSame(['10'], $page->viewData('rows')->pluck('source_key')->all());
        $this->assertSame($docs['10']->id, $page->viewData('selected')->id);
        $this->assertSame('WAITING_SOURCE', $page->viewData('selectedData')['matching_status']);
        $this->assertSame('0.0000', $page->viewData('selectedData')['portfolio']['open']);
        $this->assertSame(3, array_sum($page->viewData('summary')['invoice_status_counts']));
        $this->assertSame(1, $page->viewData('summary')['invoice_status_counts'][InvoiceMatchingStatus::OPEN_WAITING]);

        $waiting = $this->get('/workspace/ap?'.http_build_query($scope + [
            'matching_status' => InvoiceMatchingStatus::OPEN_WAITING, 'selected' => $docs['10']->id,
        ]))->assertOk()->assertSee('Open (1)')->assertSee('Belum ada pembayaran')
            ->assertDontSee('Pelunasan tercatat di SAP')->assertDontSee('data-ap-closed-unmatched-row', false);
        $this->assertSame(['11'], $waiting->viewData('rows')->pluck('source_key')->all());
        $this->assertSame($docs['11']->id, $waiting->viewData('selected')->id);

        $categoryUrl = '/workspace/ap?'.http_build_query($scope);
        $paid = $this->get($categoryUrl.'&balance_finding=PAID')->assertOk()->assertSee('Sudah terbayar (1)');
        $this->assertSame(['10'], $paid->viewData('rows')->pluck('source_key')->all());
        $remaining = $this->get($categoryUrl.'&balance_finding=REMAINING')->assertOk()->assertSee('Belum ada pembayaran (1)');
        $this->assertSame(['11'], $remaining->viewData('rows')->pluck('source_key')->all());
        $this->getJson($categoryUrl.'&balance_finding=UNKNOWN')->assertUnprocessable()->assertJsonValidationErrors('balance_finding');
        $search = $this->post(route('ap.search'), [
            '_source_revision' => session(GlobalSourceContext::KEY.'.revision'),
            'return_tab' => 'Daftar Invoice', 'cutoff' => $run->cutoff,
            'balance_finding' => 'PAID', 'query' => '620102',
        ])->assertRedirect();
        $this->assertStringContainsString('balance_finding=PAID', $search->headers->get('Location'));
        $this->assertSame(0, $this->get($search->headers->get('Location'))->assertOk()->viewData('rows')->total());

        $payments = $this->get('/workspace/ap?'.http_build_query(['tab' => 'Outgoing Payments', 'cutoff' => $run->cutoff]))
            ->assertOk()->assertDontSee('data-ap-closed-unmatched-filter', false)->assertDontSee('Kategori pembayaran invoice');
        $this->assertSame(['VendorPayments'], $payments->viewData('rows')->pluck('family')->unique()->values()->all());
        $this->assertSame(0, ApExceptionTask::where('company_id', $this->company->id)->count());
        $form = ['_source_revision' => session(GlobalSourceContext::KEY.'.revision'), 'category' => ClosedInvoiceStatus::KEY];
        $first = $this->from($url)->post(route('ap.exceptions.open'), $form + ['document_id' => $docs['10']->id])
            ->assertRedirect()->assertSessionHas('status');
        $this->from($url)->post(route('ap.exceptions.open'), $form + ['document_id' => $docs['10']->id])
            ->assertRedirect($first->headers->get('Location'));
        $task = ApExceptionTask::where('company_id', $this->company->id)->sole();
        $this->assertSame('100000.0000', $task->payload['source_at_open']['allocation_gap']);
        app(ApExceptions::class)->verify($task);
        $this->get($first->headers->get('Location'))->assertOk()->assertSee(ClosedInvoiceStatus::LABEL);
        foreach (['11', '12'] as $id) {
            $this->from($url)->post(route('ap.exceptions.open'), $form + ['document_id' => $docs[$id]->id])
                ->assertRedirect($url)->assertSessionHas('control_error');
        }
        $this->assertSame(1, ApExceptionTask::where('company_id', $this->company->id)->count());
        $this->assertSame(0, ReconciliationCase::where('company_id', $this->company->id)->count());
    }

    public function test_supplier_search_can_select_a_partner_beyond_the_previous_option_limit(): void
    {
        $objects = $this->apParityUnresolved($this->apParityObjects());
        $base = $objects['PurchaseInvoices'][0];
        $objects['PurchaseInvoices'] = [];
        for ($i = 1; $i <= 102; $i++) {
            $objects['PurchaseInvoices'][] = array_replace($base, [
                'DocEntry' => 100 + $i, 'DocNum' => 1000 + $i, 'TransNum' => 10000 + $i,
                'CardCode' => 'VENDOR_'.$i, 'CardName' => 'Supplier Uji '.$i,
            ]);
        }
        $snapshot = $this->snapshot($objects);
        $analysis = app(ApAnalysis::class);
        $run = $analysis->request($this->maker, [
            'sap_snapshot_id' => $snapshot->id, 'cutoff' => '2026-11-02', 'currency' => 'IDR', 'request_key' => (string) Str::uuid(),
        ], false);
        $analysis->execute($run->id);
        $scope = ['source_id' => $this->source->id, 'cutoff' => $run->cutoff, 'currency' => 'IDR', 'tab' => 'Daftar Invoice'];
        $this->actingAs($this->maker);
        $page = $this->get('/workspace/ap?'.http_build_query($scope));
        $page->assertOk()->assertDontSee('data-ar-partner-filter', false)
            ->assertViewHas('supplierOptions', fn ($options) => count($options) === 102);
        $preparedRun = new DocumentRunDisplay($run->only(['id']), []);
        $this->assertSame($page->viewData('supplierOptions'), app(\App\Http\WorkspacePartnerOptions::class)->complete(
            $this->maker, 'ap', array_slice($page->viewData('supplierOptions'), 0, 100), [$preparedRun],
        ));

        $hash = hash_hmac('sha256', $this->source->id.':VENDOR_102', config('intake.account_hash_key'));
        $this->get('/workspace/ap?'.http_build_query($scope + ['card_hash' => $hash]))->assertOk()
            ->assertSee('name="card_hash" value="'.$hash.'"', false)
            ->assertViewHas('rows', fn ($rows) => $rows->total() === 1 && $rows->first()->source_key === '202');

        $search = $this->post(route('ap.search'), $scope + [
            'return_tab' => 'Daftar Invoice', 'card_hash' => $hash, 'query' => 'pplier uj',
        ])->assertRedirect();
        $this->get($search->headers->get('Location'))->assertOk()
            ->assertViewHas('searchQuery', 'pplier uj')
            ->assertViewHas('rows', fn ($rows) => $rows->total() === 1 && $rows->first()->source_key === '202');
    }
}
