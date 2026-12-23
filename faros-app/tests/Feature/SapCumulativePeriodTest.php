<?php

namespace Tests\Feature;

use App\Models\AuditEvent;
use App\Models\SapSnapshot;
use App\Models\SapSnapshotRow;
use App\Services\Reconciliation\ApReconciliation;
use App\Services\Reconciliation\ArReconciliation;
use App\Services\Reconciliation\SnapshotEvidence;
use App\Services\Sap\SapSync;
use App\Services\Sap\SapSyncWindow;
use DomainException;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\Client\Factory;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\ReconciliationFixture;
use Tests\TestCase;

class SapCumulativePeriodTest extends TestCase
{
    use DatabaseTransactions, ReconciliationFixture;

    private function periodObjects(array $invoices = []): array
    {
        $objects = array_fill_keys(array_diff(array_keys(config('sap.objects')), ['InternalReconciliations']), []);
        $objects['ChartOfAccounts'] = $this->objects['ChartOfAccounts'];
        $objects['Invoices'] = $invoices;

        return $objects;
    }

    private function invoice(int $id, string $date, string $paid = '0'): array
    {
        return ['DocEntry' => $id, 'DocNum' => 92600000 + $id, 'DocDate' => $date, 'DocDueDate' => $date,
            'CardCode' => 'TEST_CUSTOMER', 'DocCurrency' => 'IDR', 'DocTotal' => '1000',
            'PaidToDate' => $paid, 'DocumentStatus' => $paid === '1000' ? 'bost_Close' : 'bost_Open', 'Cancelled' => 'tNO'];
    }

    private function input(string $start = '2026-12-19'): array
    {
        return ['period_start' => $start, 'period_end' => '2026-12-22',
            'objects' => array_keys($this->periodObjects()), 'request_key' => (string) Str::uuid()];
    }

    private function fakePeriod(array $objects, bool $invalid = false): void
    {
        Http::swap(new Factory);
        Http::preventStrayRequests();
        Http::fake(function ($request) use ($objects, $invalid) {
            $path = basename(parse_url($request->url(), PHP_URL_PATH));
            parse_str(parse_url($request->url(), PHP_URL_QUERY) ?? '', $query);
            if ($path === 'Login') {
                return Http::response(['SessionId' => 'synthetic-cumulative-session']);
            }
            if ($path === 'Logout') {
                return Http::response('', 204);
            }
            if ($path === 'JournalEntries' && isset($query['$top'])) {
                return Http::response(['value' => [['JdtNum' => 1, 'ReferenceDate' => '2026-10-31']]]);
            }
            if ($path === 'Invoices' && $invalid) {
                return Http::response(['invalid' => true]);
            }

            return Http::response(['value' => $objects[$path] ?? []]);
        });
    }

    public function test_follow_up_download_refreshes_the_combined_window_without_duplicate_or_stale_invoice(): void
    {
        $this->financeFixture();
        $old = $this->snapshot($this->periodObjects([$this->invoice(10, '2026-12-05')]), '2026-12-01', '2026-12-18');
        $oldHash = $old->content_hash;
        $input = $this->input();
        $run = app(SapSync::class)->request($this->reviewer, $this->source->id, $input);
        $this->assertSame('2026-12-01', $run->period_start);
        $this->assertSame('2026-12-19', $run->requested_start);
        $this->assertSame('2026-12-22', $run->period_end);
        $this->assertSame($run->id, app(SapSync::class)->request($this->reviewer, $this->source->id, $input)->id);
        $this->fakePeriod($this->periodObjects([$this->invoice(10, '2026-12-05', '1000'), $this->invoice(11, '2026-12-20')]));
        app(SapSync::class)->execute($run->id);
        $this->assertSame('completed', $run->fresh()->status, $run->fresh()->error_code ?? '');
        $snapshot = SapSnapshot::where('sap_sync_run_id', $run->id)->sole();
        $this->assertSame('fresh_cumulative_read', $snapshot->coverage['period_extension']['strategy']);
        $this->assertFalse($snapshot->coverage['period_extension']['historical_rows_reused']);
        $this->assertSame(2, SapSnapshotRow::where('sap_snapshot_id', $snapshot->id)->where('object_type', 'Invoices')->count());
        $fresh = SapSnapshotRow::where('sap_snapshot_id', $snapshot->id)->where('object_type', 'Invoices')->where('source_key', '10')->sole();
        $this->assertSame('1000', $fresh->payload['PaidToDate']);
        $this->assertSame('0', SapSnapshotRow::where('sap_snapshot_id', $old->id)->where('object_type', 'Invoices')->sole()->payload['PaidToDate']);
        $this->assertSame($oldHash, $old->fresh()->content_hash);
        Http::assertSent(function ($request) {
            parse_str(parse_url($request->url(), PHP_URL_QUERY) ?? '', $query);

            return basename(parse_url($request->url(), PHP_URL_PATH)) === 'Invoices'
                && str_contains($query['$filter'] ?? '', '2026-12-01') && str_contains($query['$filter'] ?? '', '2026-12-22');
        });
        foreach ([ArReconciliation::class, ApReconciliation::class] as $class) {
            $objects = app($class)->requiredObjects();
            $selected = app(SnapshotEvidence::class)->documentSnapshots(collect([$this->source]), $objects, '2026-12-22', null)->first();
            $this->assertSame($snapshot->id, $selected->id);
            $this->assertSame($snapshot->id, app(SnapshotEvidence::class)->readFinancial($selected->id, $objects, '2026-12-22')['snapshot']->id);
        }
        $bank = SapSnapshot::where('sap_data_source_id', $this->source->id)->withRequiredObjects(['JournalEntries', 'ChartOfAccounts'])
            ->where('period_start', '<=', '2026-12-01')->where('period_end', '>=', '2026-12-22')->inPublicationOrder()->first();
        $this->assertSame($snapshot->id, $bank->id);
        $this->assertSame($run->id, app(SapSync::class)->request($this->reviewer, $this->source->id, $input)->id);
        $this->assertSame(1, AuditEvent::where('entity_id', $run->id)->where('action', 'sync.window_expanded')->count());
        if ($directory = getenv('FAROS_CUMULATIVE_EXPORT_DIR')) {
            if (! is_dir($directory)) {
                mkdir($directory, 0700, true);
            }
            $page = $this->actingAs($this->reviewer)->get('/workspace/sap?tab=Riwayat&source_id='.$this->source->id)
                ->assertOk()->assertSee('Kumulatif')->assertSee('diminta sejak 2026-12-19');
            $html = preg_replace('/(<meta name="csrf-token" content=")[^"]*/', '$1REDACTED', $page->getContent());
            file_put_contents($directory.'/sap.html', $html);
            $form = $this->get('/workspace/sap?tab=Sync%20Periode&source_id='.$this->source->id)
                ->assertOk()->assertSee('cakupan kumulatif');
            file_put_contents($directory.'/sync.html', preg_replace('/(<meta name="csrf-token" content=")[^"]*/', '$1REDACTED', $form->getContent()));
        }
        $this->expectExceptionMessage('SAP_IDEMPOTENCY_CONFLICT');
        app(SapSync::class)->request($this->reviewer, $this->source->id, array_replace($input, ['period_start' => '2026-12-20']));
    }

    public static function isolatedWindows(): array
    {
        return [['gap'], ['version'], ['namespace'], ['disabled'], ['unpublished'], ['objects']];
    }

    #[DataProvider('isolatedWindows')]
    public function test_incompatible_or_unverified_windows_do_not_expand_a_request(string $case): void
    {
        $this->financeFixture();
        $old = $this->snapshot($this->periodObjects(), '2026-12-01', $case === 'gap' ? '2026-12-10' : '2026-12-18');
        $source = clone $this->source;
        if ($case === 'version') {
            $source->version++;
        }
        if ($case === 'namespace') {
            $source->company_db = 'SYNTHETIC_OTHER_NAMESPACE';
        }
        if ($case === 'disabled') {
            config(['sap.cumulative_period_enabled' => false]);
        }
        if ($case === 'unpublished') {
            $this->partialMock(SnapshotEvidence::class, fn ($mock) => $mock->shouldReceive('publishedContext')->andThrow(new DomainException('RECON_SNAPSHOT_INTEGRITY')));
        }
        $data = $this->input() + ['coverage_mode' => 'period', 'reconciliation_ids' => []];
        if ($case === 'objects') {
            $data['objects'][] = 'InternalReconciliations';
        }
        $window = app(SapSyncWindow::class)->resolve($source, $data);
        $this->assertSame('2026-12-19', $window['start']);
        $this->assertSame([], $window['predecessors']);
    }

    public function test_failed_cumulative_download_keeps_the_original_publication_intact(): void
    {
        $this->financeFixture();
        $old = $this->snapshot($this->periodObjects([$this->invoice(10, '2026-12-05')]), '2026-12-01', '2026-12-18');
        $run = app(SapSync::class)->request($this->reviewer, $this->source->id, $this->input());
        $this->fakePeriod($this->periodObjects(), invalid: true);
        app(SapSync::class)->execute($run->id);
        $this->assertSame('failed', $run->fresh()->status);
        $this->assertFalse(SapSnapshot::where('sap_sync_run_id', $run->id)->exists());
        $read = app(SnapshotEvidence::class)->readFinancial($old->id, ['Invoices'], '2026-12-18');
        $this->assertSame('0', $read['objects']['Invoices'][0]['PaidToDate']);
    }

    public function test_modified_effective_window_is_rejected_before_any_network_request(): void
    {
        $this->financeFixture();
        $this->snapshot($this->periodObjects(), '2026-12-01', '2026-12-18');
        $run = app(SapSync::class)->request($this->reviewer, $this->source->id, $this->input());
        $run->update(['period_start' => '2026-11-01']);
        $this->fakePeriod($this->periodObjects());
        app(SapSync::class)->execute($run->id);
        $this->assertSame('failed', $run->fresh()->status);
        $this->assertFalse(SapSnapshot::where('sap_sync_run_id', $run->id)->exists());
        Http::assertNothingSent();
    }

    public function test_existing_adjacent_fragments_form_one_fresh_read_window(): void
    {
        $this->financeFixture();
        config(['sap.cumulative_period_enabled' => false]);
        $this->snapshot($this->periodObjects(), '2026-12-01', '2026-12-10');
        $this->snapshot($this->periodObjects(), '2026-12-11', '2026-12-18');
        config(['sap.cumulative_period_enabled' => true]);
        $data = $this->input() + ['coverage_mode' => 'period', 'reconciliation_ids' => []];
        $window = app(SapSyncWindow::class)->resolve($this->source, $data);
        $this->assertSame('2026-12-01', $window['start']);
        $this->assertCount(2, $window['predecessors']);
    }

    public function test_cumulative_window_keeps_the_existing_366_day_limit_and_requested_end(): void
    {
        $this->financeFixture();
        $objects = $this->periodObjects();
        $objects['JournalEntries'] = $this->objects['JournalEntries'];
        $this->snapshot($objects, '2025-12-20', '2026-12-18');
        $run = app(SapSync::class)->request($this->reviewer, $this->source->id, $this->input());
        $this->assertSame('2025-12-21', $run->period_start);
        $this->assertSame('2026-12-22', $run->period_end);
        $this->assertSame('2026-12-19', $run->requested_start);
    }
}
