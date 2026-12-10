<?php

namespace Tests\Feature;

use App\Models\CashWorkflow;
use App\Services\Reconciliation\{ArAnalysis, ApAnalysis};
use App\Services\WorkingCapital\WeeklyInvoiceCatalog;
use Carbon\CarbonImmutable as C;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Tests\Support\{ReconciliationFixture, ArFixture, ApFixture};
use Tests\TestCase;

class WeeklyInvoiceSearchTest extends TestCase
{
    use DatabaseTransactions, ReconciliationFixture, ArFixture, ApFixture;

    protected function setUp(): void
    {
        parent::setUp();
        app(\Illuminate\Testing\ParallelTesting::class)->resolveTokenUsing(fn () => 'wc-search-'.getmypid());
        C::setTestNow('2026-11-08 12:00:00 Asia/Jakarta');
        $this->financeFixture();
        $this->objects = $this->arObjects();
        $objects = $this->apObjects();
        foreach (['Invoices' => 'AR', 'PurchaseInvoices' => 'AP'] as $family => $kind) {
            $original = $objects[$family][0];
            $objects[$family] = [];
            for ($i = 1; $i <= 36; $i++) {
                $doc = $original;
                $doc['DocEntry'] += $i - 1;
                $doc['DocNum'] = 'QA-'.$kind.'-'.(100000 + $i);
                $doc['CardName'] = $kind === 'AR' ? 'PT Méranti Timur QA' : 'Vendor Anggrek Utara QA';
                $doc['NumAtCard'] = 'REF-DELTA-'.$i;
                $doc['DocumentStatus'] = 'bost_Open';
                $doc['PaidToDate'] = '0';
                unset($doc['UpdateDate']);
                $objects[$family][] = $doc;
            }
            $canceled = $objects[$family][0];
            $canceled['DocEntry'] += 1000;
            $canceled['DocNum'] = 'CANCELED-ONLY';
            $canceled['Cancelled'] = 'tYES';
            $objects[$family][] = $canceled;
        }
        $this->sap = $this->snapshot($objects);
        foreach ([ArAnalysis::class, ApAnalysis::class] as $class) {
            $engine = app($class);
            $run = $engine->request($this->maker, ['sap_snapshot_id' => $this->sap->id, 'cutoff' => $this->sap->period_end, 'currency' => 'IDR', 'request_key' => (string) Str::uuid()], false);
            $engine->execute($run->id);
        }
        Http::swap(new \Illuminate\Http\Client\Factory);
        Http::preventStrayRequests();
    }

    protected function tearDown(): void
    {
        C::setTestNow();
        parent::tearDown();
    }

    private function search(string $module, array $filters = []): array
    {
        return app(WeeklyInvoiceCatalog::class)->page($this->maker, $this->account, $module, $filters);
    }

    public function test_partial_partner_number_code_and_reference_match_across_all_pages(): void
    {
        foreach (['ar' => 'érAn', 'ap' => 'gGrEk'] as $module => $term) {
            $all = $this->search($module, ['search' => $term]);
            $this->assertSame(36, $all['rows']->total());
            $this->assertCount(15, $all['items']);
            $second = $this->search($module, ['search' => $term, 'invoice_page' => 2]);
            $this->assertCount(15, $second['items']);
            $this->assertEmpty(array_intersect(array_column($all['items'], 'id'), array_column($second['items'], 'id')));
            $numbers = $this->search($module, ['search' => '-10003']);
            $this->assertSame(7, $numbers['rows']->total());
            $this->assertSame(36, $this->search($module, ['search' => $module === 'ar' ? 'CUSTOM' : 'VEND'])['rows']->total());
            $this->assertSame(1, $this->search($module, ['search' => 'DELTA-36'])['rows']->total());
        }
        Http::assertNothingSent();
    }

    public function test_empty_zero_and_literal_special_characters_are_not_wildcards(): void
    {
        foreach (['', '  ', '0', '  méRANTI  '] as $term) {
            $this->assertSame(36, $this->search('ar', ['search' => $term])['rows']->total());
        }
        foreach (['does-not-exist', '%', "' OR 1=1 --", 'CANCELED-ONLY', 'QA-AP-'] as $term) {
            $this->assertSame(0, $this->search('ar', ['search' => $term])['rows']->total());
        }
        $this->assertSame(0, $this->search('ap', ['search' => 'QA-AR-'])['rows']->total());
        Http::assertNothingSent();
    }

    public function test_partial_search_still_respects_outstanding_due_and_matching_filters(): void
    {
        $this->assertSame(36, $this->search('ap', ['search' => 'nggr', 'open_status' => 'full'])['rows']->total());
        foreach ([['due_from' => '2026-11-02'], ['due_to' => '2026-10-30'], ['open_status' => 'partial']] as $filter) {
            $this->assertSame(0, $this->search('ap', $filter + ['search' => 'nggr'])['rows']->total());
        }
        // Native SAP open balance and FAROS relationship matching remain separate statuses.
        $matched = $this->search('ap', ['search' => 'nggr', 'match_status' => 'MATCHED']);
        $this->assertSame(1, $matched['rows']->total());
        $this->assertSame('MATCHED', $matched['items'][0]['matching_status']);
        Http::assertNothingSent();
    }

    public function test_partial_search_authenticates_payload_and_cannot_accept_tampered_name(): void
    {
        // Results are immutable in MySQL. Simulate corrupted retrieved ciphertext/payload
        // in memory without disabling the database immutability trigger.
        $engine = app(ArAnalysis::class);
        $reader = \Mockery::mock(ArAnalysis::class)->makePartial();
        $reader->shouldReceive('document')->andReturnUsing(function ($row) use ($engine) {
            $payload = $row->payload;
            $payload['card_name'] = 'UNAUTHENTICATED-NAME';
            $row->payload = $payload;
            return $engine->document($row);
        });
        app()->instance(ArAnalysis::class, $reader);
        $this->expectException(\DomainException::class);
        $this->search('ar', ['search' => 'UNAUTHENTICATED']);
    }

    public function test_search_query_requires_company_permission(): void
    {
        $outsider = $this->actor('accounting_staff');
        $this->expectException(\Illuminate\Auth\Access\AuthorizationException::class);
        app(WeeklyInvoiceCatalog::class)->page($outsider, $this->account, 'ar', ['search' => 'éran']);
    }

    public function test_partial_search_does_not_fall_back_across_environment_or_currency(): void
    {
        foreach (['environment' => 'Production', 'currency_code' => 'USD'] as $field => $value) {
            $account = clone $this->account;
            $account->id += 10000;
            $account->$field = $value;
            try {
                app(WeeklyInvoiceCatalog::class)->page($this->maker, $account, 'ar', ['search' => 'éran']);
                $this->fail('Search leaked a different namespace');
            } catch (\DomainException $e) {
                $this->assertContains($e->getMessage(), ['WEEKLY_SOURCE_MISSING', 'WEEKLY_ANALYSIS_NOT_READY']);
            }
        }
        Http::assertNothingSent();
    }

    public function test_http_search_renders_server_filtered_rows_and_never_creates_a_draft(): void
    {
        $before = CashWorkflow::count();
        $this->actingAs($this->maker);
        foreach (['Rencana AR' => '-AR-', 'Rencana AP' => '-AP-'] as $tab => $term) {
            $response = $this->get('/workspace/working-capital?'.http_build_query(['mode' => 'operational', 'company' => $this->company->id, 'tab' => $tab, 'cutoff' => '2026-11-02', 'week_start' => '2026-11-09', 'bank_account_id' => $this->account->id, 'search' => $term]));
            $response->assertOk()->assertSee('data-weekly-invoice-filter', false)->assertSee('data-weekly-invoice-results', false)->assertSee('data-count="36"', false)->assertSee('Ketik sebagian nama atau nomor');
        }
        $this->assertSame($before, CashWorkflow::count());
        Http::assertNothingSent();
    }
}
