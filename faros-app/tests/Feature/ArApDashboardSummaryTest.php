<?php

namespace Tests\Feature;

use App\Services\Reconciliation\ApAnalysis;
use App\Services\Reconciliation\ArAnalysis;
use DOMDocument;
use DOMXPath;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\ApParityFixture;
use Tests\Support\ReconciliationFixture;
use Tests\TestCase;

class ArApDashboardSummaryTest extends TestCase
{
    use ApParityFixture, DatabaseTransactions, ReconciliationFixture;

    public static function workspaces(): array
    {
        return [
            'AR' => ['ar', ArAnalysis::class, 'Invoices', 'Piutang'],
            'AP' => ['ap', ApAnalysis::class, 'PurchaseInvoices', 'Utang'],
        ];
    }

    #[DataProvider('workspaces')]
    public function test_dashboard_shows_verified_sap_invoice_status_and_a_single_aging_summary(
        string $module, string $analysisClass, string $invoiceFamily, string $agingLabel,
    ): void {
        config([
            'v2.'.$module.'_workspace' => true,
            'v2.ar_automatic_approval' => false,
            'performance.prepared_workspaces' => false,
        ]);
        $this->financeFixture();
        $objects = $module === 'ar'
            ? $this->unresolvedAr($this->arObjects())
            : $this->apParityUnresolved($this->apParityObjects());
        $invoice = $objects[$invoiceFamily][0];
        $objects[$invoiceFamily] = [
            array_replace($invoice, ['DocumentStatus' => 'bost_Close']),
            array_replace($invoice, ['DocEntry' => 11, 'DocNum' => 1011, 'TransNum' => 11, 'DocumentStatus' => 'bost_Open']),
            array_replace($invoice, ['DocEntry' => 12, 'DocNum' => 1012, 'TransNum' => 12, 'DocumentStatus' => 'bost_Close', 'Cancelled' => 'tYES']),
        ];
        $snapshot = $this->snapshot($objects);
        $scope = ['cutoff' => '2026-11-02', 'currency' => 'IDR', 'balance_basis' => 'snapshot'];
        $analysis = app($analysisClass);
        $run = $analysis->request($this->maker, [
            'sap_snapshot_id' => $snapshot->id,
            'cutoff' => $scope['cutoff'],
            'currency' => $scope['currency'],
            'request_key' => (string) Str::uuid(),
        ], false);
        $analysis->execute($run->id);

        $this->actingAs($this->maker)->post('/context/source', ['source_choice' => 'sap:'.$this->source->id])->assertRedirect();
        $url = '/workspace/'.$module.'?'.http_build_query($scope);
        $tab = strtoupper($module);
        $dashboard = $this->get($url.'&tab=Dashboard+'.$tab)->assertOk()
            ->assertSee('Invoice Open (SAP)')
            ->assertSee('Invoice Closed (SAP)')
            ->assertDontSee('Unmatched / Selisih')
            ->assertDontSee('invoice aktif')
            ->assertDontSee('class="ar-card ar-portfolio-summary"', false);
        $summary = $dashboard->viewData('summary');
        $dashboard->assertDontSee('Filter Dokumen')->assertDontSee('Kandidat SAP')
            ->assertDontSee('Simpan Draft Review')->assertDontSee('Usulkan &amp; Review')
            ->assertDontSee('<th>Skor</th>', false)->assertDontSee('<th>Aksi</th>', false)
            ->assertSee('invoice-workspace-list')->assertSee('<th>Dokumen Terkait</th>', false)
            ->assertDontSee('Payment Terkait');
        $dom = new DOMDocument;
        $dom->loadHTML($dashboard->getContent(), LIBXML_NOERROR | LIBXML_NOWARNING);
        $xpath = new DOMXPath($dom);
        $this->assertSame($dashboard->viewData('rows')->count(), $xpath->query('//template[@data-invoice-content]')->length);
        foreach ($dashboard->viewData('rows') as $document) {
            $template = $xpath->query('//template[@data-invoice-content="'.$document->id.'"]')->item(0);
            $this->assertNotNull($template);
            $this->assertStringContainsString($dashboard->viewData('rowData')[$document->id]['doc_num'], $template->textContent);
            $this->assertSame(1, $xpath->query('//a[@data-invoice-open="'.$document->id.'"]/strong[@class="ar-document-number"]')->length);
        }
        $selectedId = $dashboard->viewData('rows')->first()->id;
        $detail = $this->get($url.'&tab=Dashboard+'.$tab.'&selected='.$selectedId)->assertOk()
            ->assertSee('data-invoice-auto-open', false)->assertSee('Detail Dokumen '.$tab)
            ->assertDontSee('Kandidat SAP')->assertDontSee('Workflow FAROS:')
            ->assertDontSee('id="ar-draft-review"', false);
        $this->assertSame($summary['open'], $detail->viewData('summary')['open']);
        if ($directory = getenv('FAROS_INVOICE_VISUAL_DIR')) {
            file_put_contents($directory.'/'.$module.'.html', $dashboard->getContent());
            file_put_contents($directory.'/'.$module.'-detail.html', $detail->getContent());
        }
        $this->assertSame(['OPEN' => 1, 'CLOSED' => 1, 'CANCELED' => 1, 'UNKNOWN' => 0], $summary['sap_status_counts']);
        $this->assertSame(2, $summary['active_documents']);
        $this->assertSame(1, substr_count($dashboard->getContent(), 'Rangkuman Aging '.$agingLabel));
        $this->assertStringNotContainsString('class="ar-aging-bar"', $dashboard->getContent());
        $this->assertMatchesRegularExpression('/<h2>Invoice Open \(SAP\)<\/h2><strong>1 invoice<\/strong>/', $dashboard->getContent());
        $this->assertMatchesRegularExpression('/<h2>Invoice Closed \(SAP\)<\/h2><strong>1 invoice<\/strong>/', $dashboard->getContent());
        $this->assertStringNotContainsString('<h2>Perlu Review</h2>', $dashboard->getContent());
        $dashboard->assertSee('<strong>Closed (Match belum bisa dibuktikan)</strong>', false)
            ->assertSee('<strong>Open</strong>', false)
            ->assertSee('Cancelled (1)')
            ->assertSee('1 / 2 invoice')
            ->assertSee('style="--ar-progress:50%"', false)
            ->assertSee('50,0 %')
            ->assertDontSee('data-progress-status="EXCLUDED"', false)
            ->assertDontSee('pembatalan dikecualikan');
        $counts = $summary['invoice_status_counts'];
        $this->assertSame($summary['documents'], array_sum($counts));
        $this->assertEqualsCanonicalizing(['', 'OPEN_WAITING', 'CLOSED_UNMATCHED', 'EXCLUDED'], $this->statusOptions($dashboard));
        foreach ($counts as $status => $count) {
            $marker = 'data-progress-status="'.$status.'"';
            if ($count > 0) {
                if ($status !== 'EXCLUDED') {
                    $dashboard->assertSee($marker, false);
                }
                $this->get($url.'&tab=Daftar+Invoice&matching_status='.$status)->assertOk()
                    ->assertViewHas('rows', fn ($rows) => $rows->total() === $count);
            } else {
                $dashboard->assertDontSee($marker, false);
            }
        }
        $this->assertStringContainsString('tab='.$tab.'%20Aging', $dashboard->getContent());
        $this->get($url.'&tab='.$tab.'+Aging')->assertOk()
            ->assertSee('class="ar-card ar-portfolio-summary"', false);
        $this->get($url.'&tab=Daftar+Invoice&sap_status=OPEN')->assertOk()
            ->assertViewHas('rows', fn ($rows) => $rows->total() === 1 && $rows->first()->sap_status === 'OPEN');
        $filtered = $this->get($url.'&tab=Daftar+Invoice&matching_status=OPEN_WAITING')->assertOk();
        $this->assertEqualsCanonicalizing(['', 'OPEN_WAITING', 'CLOSED_UNMATCHED', 'EXCLUDED'], $this->statusOptions($filtered));
        $openKey = $filtered->viewData('rows')->first()->source_key;
        $single = $this->get($url.'&tab=Daftar+Invoice&document_key='.urlencode($openKey))->assertOk();
        $this->assertSame(['', 'OPEN_WAITING'], $this->statusOptions($single));
        $empty = $this->get($url.'&tab=Daftar+Invoice&sap_status=UNKNOWN')->assertOk();
        $this->assertSame([''], $this->statusOptions($empty));
        $stale = $this->get($url.'&tab=Daftar+Invoice&sap_status=UNKNOWN&matching_status=OPEN_WAITING')->assertOk();
        $this->assertSame(['', 'OPEN_WAITING'], $this->statusOptions($stale));
        $stale->assertSee('Open (0)');
        $this->get($url.'&tab=Dashboard+'.$tab.'&sap_status=CANCELED')->assertOk()
            ->assertSee('0 / 0 invoice')
            ->assertSee('<strong>—</strong>', false)
            ->assertDontSee('data-progress-status=', false);
    }

    #[DataProvider('workspaces')]
    public function test_related_documents_include_native_references_even_without_payment_applications(
        string $module, string $analysisClass, string $invoiceFamily, string $agingLabel,
    ): void {
        $payment = $module === 'ar' ? 'IncomingPayments' : 'VendorPayments';
        $advance = $module === 'ar' ? 'DownPayments' : 'PurchaseDownPayments';
        $credit = $module === 'ar' ? 'CreditNotes' : 'PurchaseCreditNotes';
        $links = [
            ['family' => $payment, 'source_key' => '20', 'doc_num' => '1200'],
            ['family' => $advance, 'source_key' => '30', 'doc_num' => '1300'],
            ['family' => $credit, 'source_key' => '40', 'doc_num' => null, 'target_available' => false],
            ['family' => 'JournalEntries', 'source_key' => '50', 'doc_num' => '50'],
            ['family' => 'JournalEntries', 'source_key' => '50', 'doc_num' => '50'],
            ['family' => 'InternalReconciliations', 'source_key' => '60', 'doc_num' => '60'],
        ];
        $p = ['family' => $invoiceFamily, 'source_links' => $links, 'applications' => []];
        $row = (object) ['id' => (string) Str::uuid()];
        $link = fn ($query) => '/workspace/'.$module.'?'.http_build_query($query);
        $render = fn ($document) => view('workspace.pages.invoice-related-documents', ['p' => $document, 'module' => $module, 'row' => $row, 'link' => $link])->render();
        $html = $render($p);
        foreach ([$payment, $advance, $credit, 'JournalEntries', 'InternalReconciliations'] as $family) {
            $this->assertStringContainsString('data-related-family="'.$family.'"', $html);
        }
        $this->assertStringContainsString('JE (1)', $html);
        $this->assertStringContainsString('detail belum tersedia', $html);
        $this->assertStringContainsString('data-invoice-open="'.$row->id.'"', $html);
        $p['applications'] = [['kind' => 'payment', 'source_key' => '20'], ['kind' => 'down_payment', 'source_key' => '30']];
        $this->assertSame($html, $render($p));
        $this->assertStringNotContainsString('data-related-family=', $render(['family' => $invoiceFamily, 'applications' => []]));
        $journalOnly = $render(['family' => $invoiceFamily, 'source_links' => [$links[3]], 'applications' => []]);
        $this->assertStringContainsString('JE (1)', $journalOnly);
        $this->assertStringNotContainsString('Belum ada relasi', $journalOnly);
    }

    private function statusOptions(TestResponse $response): array
    {
        $doc = new DOMDocument;
        $doc->loadHTML($response->getContent(), LIBXML_NOERROR | LIBXML_NOWARNING);
        $options = (new DOMXPath($doc))->query('//nav[@aria-label="Filter status invoice"]/a');

        return array_map(function ($option) {
            parse_str(parse_url($option->getAttribute('href'), PHP_URL_QUERY) ?? '', $query);

            return $query['matching_status'] ?? '';
        }, iterator_to_array($options));
    }
}
