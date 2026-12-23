<?php

namespace Tests\Feature;

use DOMDocument;
use DOMXPath;
use Illuminate\Http\Request;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class InvoiceOverviewNavigationTest extends TestCase
{
    public static function pages(): array
    {
        $pages = [];
        foreach (['ar' => 'Incoming Payments', 'ap' => 'Outgoing Payments'] as $module => $paymentTab) {
            $name = strtoupper($module);
            foreach (['Dashboard '.$name => 'Invoice Open (SAP)', $paymentTab => 'Dialokasikan penuh',
                'Outstanding '.$name => 'Invoice dalam cakupan', $name.' Aging' => 'Belum jatuh tempo'] as $tab => $title) {
                $pages[$module.' '.$tab] = [$module, $tab, $title];
            }
        }

        return $pages;
    }

    #[DataProvider('pages')]
    public function test_six_cards_follow_the_active_document_type(string $module, string $tab, string $title): void
    {
        $data = $this->data($module, $tab);
        $html = view('workspace.pages.invoice-workspace-kpis', $data)->render();
        $xpath = $this->xpath($html);
        $this->assertSame(6, $xpath->query('//article[contains(@class,"ar-kpi ")]')->length);
        $this->assertSame(1, $xpath->query('//details[@data-invoice-overview and @open]/summary')->length);
        $this->assertStringContainsString($title, $html);
        $this->assertStringContainsString('Ringkasan '.strtoupper($module), $html);
        if ($data['isPaymentTab']) {
            $this->assertStringNotContainsString('Invoice Open (SAP)', $html);
            $this->assertStringContainsString('5 pembayaran', $html);
            $this->assertStringContainsString('1 dibatalkan', $html);
            $this->assertStringContainsString('Rp 150.00', $html);
        }
        if ($directory = getenv('FAROS_OVERVIEW_VISUAL_DIR')) {
            $css = '';
            foreach (['faros', 'control-v3', 'operations-v3', 'ar-workspace', 'workspace-spacing'] as $sheet) {
                $css .= file_get_contents(public_path('css/'.$sheet.'.css'));
            }
            $status = view('workspace.pages.invoice-workspace-status', $data)->render();
            $fixture = '<!doctype html><html lang="id"><meta charset="utf-8"><title>FAROS Synthetic Overview QA</title><style>'.$css
                .'body{margin:0}.v3-main{padding:12px}.ar-overview{margin-bottom:12px}</style>'
                .'<div id="premium-shell"><div class="v3-workspace"><main class="v3-main"><div class="ar-v2-workspace ar-panel-layout">'
                .'<section class="ar-overview">'.$html.'</section><section class="ar-card ar-invoice-list"><h2>Dokumen sintetis</h2>'.$status
                .'<p>Isi tabel tetap tersedia saat ringkasan ditutup.</p></section></div></main></div></div></html>';
            file_put_contents($directory.'/'.$module.'-'.str_replace(' ', '-', strtolower($tab)).'.html', $fixture);
        }
    }

    #[DataProvider('modules')]
    public function test_reset_keeps_the_source_and_period_and_removes_table_filters(string $module): void
    {
        $tab = 'Dashboard '.strtoupper($module);
        $data = $this->data($module, $tab);
        $filters = $data['f'] + ['search' => 'private-token', 'matching_status' => 'MATCHED',
            'balance_finding' => 'PAID', 'payment_state' => 'APPLIED', 'document_key' => '42',
            'selected' => 'selected-id', 'page' => 7, 'card_hash' => str_repeat('a', 64), 'amount_min' => '100'];
        $this->app->instance('request', Request::create('/workspace/'.$module, 'GET', $filters));
        $html = view('workspace.pages.invoice-workspace-status', array_replace($data, ['f' => $filters]))->render();
        $xpath = $this->xpath($html);
        $reset = $xpath->query('//div[@class="ar-category-toolbar"]/a[@data-invoice-filter-reset]');
        $this->assertSame(1, $reset->length);
        $url = $reset->item(0)->getAttribute('href');
        parse_str(parse_url($url, PHP_URL_QUERY), $query);
        $this->assertSame('/workspace/'.$module, parse_url($url, PHP_URL_PATH));
        foreach (['source_id', 'company_id', 'snapshot_id', 'analysis_from', 'analysis_to', 'balance_basis', 'environment', 'per_page'] as $field) {
            $this->assertSame((string) $filters[$field], $query[$field]);
        }
        $this->assertSame($tab, $query['tab']);
        $this->assertSame($data['cutoff'], $query['cutoff']);
        $this->assertSame('IDR', $query['currency']);
        foreach (['search', 'matching_status', 'balance_finding', 'payment_state', 'document_key', 'selected', 'page', 'card_hash', 'amount_min'] as $field) {
            $this->assertArrayNotHasKey($field, $query);
        }
    }

    public static function modules(): array
    {
        return [['ar'], ['ap']];
    }

    #[DataProvider('modules')]
    public function test_payment_cards_report_unavailable_when_there_is_no_publication(string $module): void
    {
        $data = $this->data($module, $module === 'ar' ? 'Incoming Payments' : 'Outgoing Payments');
        $data['runs'] = [];
        $data['kpiUnapplied'] = null;
        $html = view('workspace.pages.invoice-workspace-kpis', $data)->render();
        $this->assertSame(6, $this->xpath($html)->query('//article//strong[text()="Belum tersedia"]')->length);
    }

    #[DataProvider('modules')]
    public function test_aging_cards_do_not_present_a_cross_source_or_missing_publication_total(string $module): void
    {
        $data = $this->data($module, strtoupper($module).' Aging');
        foreach ([[], [true]] as $runs) {
            $data['runs'] = $runs;
            $data['portfolioStats']['as_of'] = $runs ? ['2026-12-17', '2026-12-18'] : [];
            $html = view('workspace.pages.invoice-workspace-kpis', $data)->render();
            $this->assertSame('Belum tersedia', $this->xpath($html)->query('//article[3]//strong')->item(0)->textContent);
            $this->assertSame('Belum tersedia', $this->xpath($html)->query('//article[4]//strong')->item(0)->textContent);
        }
    }

    private function xpath(string $html): DOMXPath
    {
        $document = new DOMDocument;
        $document->loadHTML($html, LIBXML_NOERROR | LIBXML_NOWARNING);

        return new DOMXPath($document);
    }

    private function data(string $module, string $tab): array
    {
        return [
            'module' => $module, 'tab' => $tab, 'runs' => [true],
            'isPaymentTab' => in_array($tab, ['Incoming Payments', 'Outgoing Payments'], true),
            'currentBasis' => true, 'portfolioStats' => ['as_of' => ['2026-12-18']],
            'money' => fn ($value) => $value === null ? 'Belum tersedia' : 'Rp '.$value,
            'kpiUnapplied' => '150.00', 'cutoff' => '2026-12-18', 'currency' => 'IDR',
            'summary' => ['payments' => 5, 'unapplied' => '150.00', 'unknown_payments' => 1,
                'payment_counts' => ['EXCLUDED' => 1],
                'payment_categories' => ['APPLIED' => 1, 'PARTIALLY_APPLIED' => 1, 'UNAPPLIED' => 1, 'PENDING_VERIFICATION' => 1],
                'aging' => ['not_due' => '100.00'], 'aging_counts' => ['not_due' => 2],
                'known_due_soon' => '50.00', 'due_soon_count' => 1, 'unknown_open' => 1, 'invoice_balance_counts' => []],
            'defaultCards' => [
                ['Outstanding', 'Rp 150.00', 'coins', 'amber', null], ['Unallocated', 'Rp 150.00', 'coins', 'green', null],
                ['Overdue', 'Rp 50.00', 'clock', 'amber', null], ['Auto Matched', 'Rp 200.00', 'check', 'green', null],
                ['Invoice Open (SAP)', '3 invoice', 'statement', 'green', null], ['Invoice Closed (SAP)', '2 invoice', 'check', 'green', null],
            ],
            'f' => ['source_id' => 12, 'company_id' => 2, 'snapshot_id' => '00000000-0000-4000-8000-000000000012',
                'analysis_from' => '2026-12-01', 'analysis_to' => '2026-12-18', 'balance_basis' => 'snapshot', 'environment' => 'Testing', 'per_page' => 25],
            'statusFilterCounts' => ['MATCHED' => 2, 'WAITING_SOURCE' => 3],
            'filterLabels' => ['MATCHED' => 'Matched', 'WAITING_SOURCE' => 'Menunggu Data SAP'],
            'closedStatus' => 'CLOSED_UNMATCHED',
            'link' => fn ($extra) => request()->fullUrlWithQuery($extra),
        ];
    }
}
