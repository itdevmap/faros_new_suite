<?php

namespace Tests\Feature;

use App\Services\Reconciliation\ApAnalysis;
use App\Services\Reconciliation\ArAnalysis;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Str;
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
        $this->get($url.'&tab=Dashboard+'.$tab.'&sap_status=CANCELED')->assertOk()
            ->assertSee('0 / 0 invoice')
            ->assertSee('<strong>—</strong>', false)
            ->assertDontSee('data-progress-status=', false);
    }
}
