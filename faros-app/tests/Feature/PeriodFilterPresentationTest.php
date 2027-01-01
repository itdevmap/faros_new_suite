<?php

namespace Tests\Feature;

use App\Http\WorkspacePeriod;
use Dom\HTMLDocument;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\Client\Factory;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\Http;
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

    public function test_findings_and_matching_render_the_same_global_picker(): void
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
        $from = $document->querySelector('header [data-bank-findings-period] [name="from"]');
        $until = $document->querySelector('header [data-bank-findings-period] [name="to"]');
        $this->assertSame('2026-11-01', $from->getAttribute('value'));
        $this->assertSame('2026-11-03', $until->getAttribute('value'));
        $this->assertSame('post', $document->querySelector('header [data-bank-findings-period] form')->getAttribute('method'));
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
        $this->assertSame('workspace.show', $header->querySelector('header [name="return_route"]')->getAttribute('value'));
        if ($directory = getenv('FAROS_PERIOD_UI_VISUAL_DIR')) {
            file_put_contents($directory.'/findings.html', $response->getContent());
            file_put_contents($directory.'/matching.html', $matching->getContent());
        }
    }

    public function test_global_header_period_survives_navigation_and_limits_the_document_list(): void
    {
        $this->financeFixture();
        Http::swap(new Factory);
        Http::preventStrayRequests();
        $this->actingAs($this->maker)->post('/context/source', ['source_choice' => 'sap:'.$this->source->id])->assertRedirect();

        $this->post(route('context.period'), ['return_route' => 'dashboard', 'action' => 'apply', 'period_mode' => 'range',
            'from' => '2026-11-01', 'to' => '2026-11-02'])->assertStatus(303)->assertRedirect(route('dashboard'))
            ->assertSessionHas(WorkspacePeriod::GLOBAL_SESSION_KEY.'.from', '2026-11-01');
        $this->get('/dashboard')->assertOk()->assertViewHas('dashboardPage', fn ($page) => $page['input']['period_start'] === '2026-11-01'
            && $page['input']['cutoff'] === '2026-11-02');
        $documents = ['module' => 'statements', 'tab' => 'Riwayat'];
        $this->get(route('workspace.show', $documents))->assertOk()
            ->assertViewHas('imports', fn ($imports) => $imports->getCollection()->contains('id', $this->statement->statement_import_id));
        foreach (['Matching', 'Bank-to-GL'] as $tab) {
            $this->get(route('workspace.show', ['module' => 'bank', 'tab' => $tab, 'account_id' => $this->account->id]))
                ->assertOk()->assertViewHas('start', '2026-11-01')->assertViewHas('cutoff', '2026-11-02');
        }

        $this->post(route('context.period'), $documents + ['return_route' => 'workspace.show', 'action' => 'apply', 'period_mode' => 'month',
            'month' => '2026-10'])->assertStatus(303);
        $this->get(route('workspace.show', $documents))->assertOk()
            ->assertViewHas('imports', fn ($imports) => $imports->isEmpty());
        $this->get(route('workspace.show', $documents + ['import_id' => $this->statement->statement_import_id]))->assertOk()
            ->assertViewHas('selectedImport', fn ($import) => $import->id === $this->statement->statement_import_id);
        $this->get('/dashboard')->assertOk()->assertViewHas('dashboardPage', fn ($page) => $page['input']['cutoff'] === '2026-10-31');

        $this->post(route('context.period'), ['return_route' => 'dashboard', 'action' => 'release'])
            ->assertStatus(303)->assertSessionMissing(WorkspacePeriod::GLOBAL_SESSION_KEY);
        Http::assertNothingSent();
    }
}
