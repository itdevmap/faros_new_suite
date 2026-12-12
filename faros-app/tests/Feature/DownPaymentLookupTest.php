<?php

namespace Tests\Feature;

use App\Models\ApDocumentResult;
use App\Models\ArDocumentResult;
use App\Models\SapSnapshot;
use App\Models\User;
use App\Services\Reconciliation\ApAnalysis;
use App\Services\Reconciliation\ArAnalysis;
use DomainException;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\Client\Factory;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\ApParityFixture;
use Tests\Support\ReconciliationFixture;
use Tests\TestCase;

class DownPaymentLookupTest extends TestCase
{
    use ApParityFixture, DatabaseTransactions, ReconciliationFixture;

    public static function modules(): array
    {
        return [['ar'], ['ap']];
    }

    #[DataProvider('modules')]
    public function test_lookup_uses_only_signed_invoice_references_and_preserves_published_matching(string $module): void
    {
        $record = $this->document($module);
        $before = [$record->matching_status, $record->payload_hash];
        $snapshotCount = SapSnapshot::count();
        $this->actingAs($this->maker)->get('/workspace/'.$module.'?'.http_build_query([
            'mode' => 'operational', 'source_id' => $this->source->id, 'cutoff' => '2026-11-02',
            'currency' => 'IDR', 'tab' => 'Matching Workspace', 'selected' => $record->id,
        ]))->assertOk()->assertSeeInOrder(['Hasil Penelusuran Otomatis SAP', 'data-dp-lookup'], false)
            ->assertDontSee('Cari DP di SAP');
        $this->sapLookup($module);

        $this->actingAs($this->maker)->postJson(route('documents.down-payment-lookup', [$module, $record->id]), ['dp_id' => 999])
            ->assertOk()->assertHeader('Cache-Control', 'no-store, private')
            ->assertJsonPath('requested', 1)->assertJsonPath('documents.0.number', '4001')
            ->assertJsonPath('documents.0.journal', '71')->assertJsonPath('documents.0.paid', 'Rp 50.000')
            ->assertJsonMissingPath('documents.0.CardCode');

        Http::assertSentCount(4);
        Http::assertSent(fn ($request) => $request->method() === 'GET' && str_contains(urldecode($request->url()), 'DocEntry eq 40'));
        Http::assertSent(fn ($request) => $request->method() === 'GET' && str_contains(urldecode($request->url()), 'JdtNum eq 71'));
        Http::assertNotSent(fn ($request) => str_contains(urldecode($request->url()), 'DocEntry eq 999'));
        $this->assertSame($snapshotCount, SapSnapshot::count());
        $this->assertSame($before, [$record->fresh()->matching_status, $record->fresh()->payload_hash]);
    }

    public function test_lookup_does_not_read_sap_for_actor_outside_company(): void
    {
        $record = $this->document('ap');
        $this->sapLookup('ap');

        $this->actingAs(User::factory()->create())
            ->postJson(route('documents.down-payment-lookup', ['ap', $record->id]))->assertForbidden();
        Http::assertNothingSent();
    }

    public function test_conflicting_partner_is_omitted_without_querying_its_journal(): void
    {
        $record = $this->document('ap');
        $this->sapLookup('ap', 'UNRELATED_VENDOR');

        $this->actingAs($this->maker)->postJson(route('documents.down-payment-lookup', ['ap', $record->id]))
            ->assertOk()->assertExactJson(['requested' => 1, 'documents' => []]);
        Http::assertSentCount(3);
    }

    public function test_timeout_has_clear_feedback_and_logs_out_of_sap(): void
    {
        $record = $this->document('ar');
        $this->sapLookup('ar', timeout: true);

        $this->actingAs($this->maker)->postJson(route('documents.down-payment-lookup', ['ar', $record->id]))
            ->assertStatus(504)->assertJsonPath('message', 'SAP belum menjawab dalam waktu pencarian. Coba lagi.');
        Http::assertSent(fn ($request) => str_ends_with($request->url(), '/Logout'));
    }

    private function document(string $module): ArDocumentResult|ApDocumentResult
    {
        config(['v2.ar_workspace' => true, 'v2.ap_workspace' => true]);
        $this->financeFixture();
        $this->give($this->maker, 'finance_supervisor');
        $objects = $this->arObjects();
        $objects['Invoices'][0]['DownPaymentsToDraw'] = [['DocEntry' => 40, 'AmountToDraw' => '50000', 'GrossAmountToDraw' => '50000']];
        $ar = $module === 'ar';
        $snapshot = $this->snapshot($ar ? $objects : $this->mirrorAp($objects));
        $engine = app($ar ? ArAnalysis::class : ApAnalysis::class);
        $run = $engine->request($this->maker, [
            'sap_snapshot_id' => $snapshot->id,
            'cutoff' => '2026-11-02',
            'currency' => 'IDR',
            'request_key' => (string) Str::uuid(),
        ], false);
        $engine->execute($run->id);
        $model = $ar ? ArDocumentResult::class : ApDocumentResult::class;

        return $model::where($module.'_analysis_run_id', $run->id)->where('family', $ar ? 'Invoices' : 'PurchaseInvoices')->sole();
    }

    private function sapLookup(string $module, ?string $partner = null, bool $timeout = false): void
    {
        Http::swap(new Factory);
        Http::preventStrayRequests();
        $ar = $module === 'ar';
        $dpFamily = $ar ? 'DownPayments' : 'PurchaseDownPayments';
        Http::fake(function ($request) use ($ar, $dpFamily, $partner, $timeout) {
            $family = basename(parse_url($request->url(), PHP_URL_PATH));

            return match ($family) {
                'Login' => Http::response(['SessionId' => 'synthetic-local-contract-session']),
                'Logout' => Http::response('', 204),
                $dpFamily => $timeout ? throw new DomainException('SAP_LOOKUP_TIMEOUT') : Http::response(['value' => [[
                    'DocEntry' => 40, 'DocNum' => 4001, 'DocDate' => '2026-10-31', 'DocCurrency' => 'IDR',
                    'CardCode' => $partner ?? ($ar ? 'TEST_CUSTOMER' : 'TEST_VENDOR'), 'Cancelled' => 'tNO',
                    'DownPaymentType' => 'dptInvoice', 'TransNum' => 71, 'DocTotal' => '50000', 'PaidToDate' => '50000',
                ]]]),
                'JournalEntries' => Http::response(['value' => [[
                    'JdtNum' => 71, 'ReferenceDate' => '2026-10-31',
                    'OriginalJournal' => $ar ? 'ttDownPayment' : 'ttPurchaseDownPayment', 'Original' => 40,
                ]]]),
                default => throw new DomainException('UNEXPECTED_TEST_SAP_RESOURCE'),
            };
        });
    }
}
