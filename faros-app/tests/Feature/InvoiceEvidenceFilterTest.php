<?php

namespace Tests\Feature;

use App\Services\Reconciliation\ApAnalysis;
use App\Services\Reconciliation\ApWorkspace;
use App\Services\Reconciliation\ArAnalysis;
use App\Services\Reconciliation\ArWorkspace;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\ApParityFixture;
use Tests\Support\ReconciliationFixture;
use Tests\TestCase;

class InvoiceEvidenceFilterTest extends TestCase
{
    use ApParityFixture, DatabaseTransactions, ReconciliationFixture;

    public static function modules(): array
    {
        return [
            'AR' => ['ar', 'Incoming Payment (IP)', 'Matching Workspace'],
            'AP' => ['ap', 'Outgoing Payment (OP)', 'Matching Workspace'],
        ];
    }

    #[DataProvider('modules')]
    public function test_invoice_filters_follow_linked_sap_documents_and_distinguish_dp_funding(string $module, string $paymentLabel, string $tab): void
    {
        config(['v2.ar_workspace' => true, 'v2.ap_workspace' => true]);
        $this->financeFixture();
        $objects = $this->creditAr($this->arObjects());
        foreach ([11, 12, 13] as $id) {
            $invoice = $objects['Invoices'][0];
            $invoice['DocEntry'] = $invoice['TransNum'] = $id;
            $objects['Invoices'][] = $invoice;
            $journal = $objects['JournalEntries'][3];
            $journal['JdtNum'] = $journal['Original'] = $id;
            $objects['JournalEntries'][] = $journal;
        }
        $objects['Invoices'][1]['DownPaymentsToDraw'] = [['DocEntry' => 40, 'GrossAmountToDraw' => '50000']];
        $objects['CreditNotes'][0]['DocumentLines'][0]['BaseEntry'] = 12;
        $funding = $objects['IncomingPayments'][0];
        $funding['DocEntry'] = 21;
        $funding['PaymentInvoices'][0]['DocEntry'] = 40;
        $funding['PaymentInvoices'][0]['InvoiceType'] = 'it_DownPayment';
        $objects['IncomingPayments'][] = $funding;
        $ar = $module === 'ar';
        $snapshot = $this->snapshot($ar ? $objects : $this->mirrorAp($objects));
        $analysis = app($ar ? ArAnalysis::class : ApAnalysis::class);
        $workspace = app($ar ? ArWorkspace::class : ApWorkspace::class);
        $filters = ['source_id' => $this->source->id, 'snapshot_id' => $snapshot->id, 'cutoff' => '2026-11-02', 'currency' => 'IDR', 'balance_basis' => 'snapshot'];
        $run = $analysis->request($this->maker, $filters + ['sap_snapshot_id' => $snapshot->id, 'request_key' => (string) Str::uuid()], false);
        $analysis->execute($run->id);

        $this->assertSame(4, $workspace->data($this->maker, $filters, $tab)['rows']->total());
        foreach (['down_payment' => '11', 'credit' => '12', 'payment' => '10'] as $type => $expected) {
            $data = $workspace->data($this->maker, $filters + ['evidence_type' => $type], $tab);
            $this->assertSame([$expected], $data['rows']->pluck('source_key')->all());
            $this->assertSame(1, $data['summary']['documents']);
        }

        $url = '/workspace/'.$module.'?'.http_build_query($filters + ['tab' => $tab, 'evidence_type' => 'credit']);
        $this->actingAs($this->maker)->get($url)->assertOk()
            ->assertSee('Jenis dokumen SAP')->assertSee($paymentLabel)
            ->assertSee('BU '.$this->company->company_code)
            ->assertSee('BU / Perusahaan')
            ->assertSee('name="snapshot_id" value="'.$snapshot->id.'"', false)
            ->assertSee('value="credit" selected', false);

        $search = $this->post('/documents/'.$module.'/search', $filters + ['return_tab' => $tab, 'evidence_type' => 'credit', 'query' => 'TEST']);
        $search->assertRedirect();
        parse_str(parse_url($search->headers->get('Location'), PHP_URL_QUERY), $query);
        $this->assertSame('credit', $query['evidence_type']);
        $this->assertSame($snapshot->id, $query['snapshot_id']);
    }
}
