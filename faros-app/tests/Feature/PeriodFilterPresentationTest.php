<?php

namespace Tests\Feature;

use Dom\HTMLDocument;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Blade;
use Tests\Support\ReconciliationFixture;
use Tests\TestCase;

class PeriodFilterPresentationTest extends TestCase
{
    use DatabaseTransactions, ReconciliationFixture;

    public function test_shared_fields_preserve_the_header_period_contract(): void
    {
        $html = Blade::render('<form method="post"><x-ui.period-fields mode="range" from="2026-11-01" until="2026-11-03" month="2026-11" max="2026-12-22" /></form>');
        $document = HTMLDocument::createFromString($html, LIBXML_NOERROR, 'UTF-8');
        $this->assertSame('range', $document->querySelector('[name="period_mode"]:checked')->getAttribute('value'));
        $this->assertSame('2026-11', $document->querySelector('[name="month"]')->getAttribute('value'));
        $this->assertSame('2026-11-01', $document->querySelector('[name="from"]')->getAttribute('value'));
        $this->assertSame('2026-11-03', $document->querySelector('[name="to"]')->getAttribute('value'));
        $this->assertSame('2026-12-22', $document->querySelector('[name="to"]')->getAttribute('max'));
        $this->assertStringContainsString('Bulanan', $html);
        $this->assertStringContainsString('Rentang tanggal', $html);
    }

    public function test_findings_and_matching_render_the_shared_template_with_original_date_fields(): void
    {
        config(['v2.command_center' => true, 'v2.matching' => true, 'v2.matching_workbench' => true, 'v2.automatic_matching' => false]);
        $this->financeFixture();
        $this->sap = $this->snapshot($this->objects, '2026-10-20', '2026-11-03');
        $this->actingAs($this->maker)->post('/context/source', ['source_choice' => 'sap:'.$this->source->id])->assertRedirect();
        $query = ['module' => 'bank', 'account_id' => $this->account->id, 'environment' => 'Testing',
            'period_start' => '2026-11-01', 'period_end' => '2026-11-03'];
        $response = $this->get(route('workspace.show', $query + ['tab' => 'Selisih & Issue', 'invoice_module' => 'ap']))->assertOk();
        $document = HTMLDocument::createFromString($response->getContent(), LIBXML_NOERROR, 'UTF-8');
        $this->assertCount(1, $document->querySelectorAll('template[data-date-filter-template]'));
        $this->assertCount(1, $document->querySelectorAll('header [data-bank-findings-period]'));
        $this->assertCount(0, $document->querySelectorAll('.bank-document-filters input[type="date"]'));
        $from = $document->querySelector('header [data-bank-findings-period] [name="period_start"]');
        $until = $document->querySelector('header [data-bank-findings-period] [name="period_end"]');
        $this->assertSame('2026-11-01', $from->getAttribute('value'));
        $this->assertSame('2026-11-03', $until->getAttribute('value'));
        $this->assertTrue($from->hasAttribute('required'));
        $this->assertTrue($until->hasAttribute('required'));
        $this->assertSame('get', $document->querySelector('header [data-bank-findings-period] form')->getAttribute('method'));
        $this->assertSame((string) $this->account->id, $document->querySelector('header [data-bank-findings-period] [name="account_id"]')->getAttribute('value'));
        $this->assertSame('ap', $document->querySelector('header [data-bank-findings-period] [name="invoice_module"]')->getAttribute('value'));
        $this->assertSame('2026-11-01', $document->querySelector('.bank-document-filters [type="hidden"][name="period_start"]')->getAttribute('value'));
        $this->assertSame('2026-11-03', $document->querySelector('.bank-document-filters [type="hidden"][name="period_end"]')->getAttribute('value'));
        $this->assertSame('get', $document->querySelector('.bank-document-filters')->getAttribute('method'));
        $this->assertNotNull($document->querySelector('.bank-document-filters [name="document_period"]'));
        $matching = $this->get(route('workspace.show', $query + ['tab' => 'Matching', 'snapshot_id' => $this->sap->id]))->assertOk();
        $header = HTMLDocument::createFromString($matching->getContent(), LIBXML_NOERROR, 'UTF-8');
        $this->assertCount(1, $header->querySelectorAll('header [data-workspace-period]'));
        $this->assertNotNull($header->querySelector('header [data-workspace-period] [data-period-modes]'));
        $this->assertNotNull($header->querySelector('header [name="pinned"]'));
        if ($directory = getenv('FAROS_PERIOD_UI_VISUAL_DIR')) {
            file_put_contents($directory.'/findings.html', $response->getContent());
            file_put_contents($directory.'/matching.html', $matching->getContent());
        }
    }
}
