<?php

namespace Tests\Feature;

use App\Models\SapSnapshot;
use App\Models\SapSyncRun;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\Client\Factory;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Tests\Support\ReconciliationFixture;
use Tests\TestCase;

class StoredSapSnapshotTest extends TestCase
{
    use DatabaseTransactions, ReconciliationFixture;

    private function history(array $filters): string
    {
        return route('workspace.show', ['module' => 'sap', 'tab' => 'Riwayat', 'source_id' => $this->source->id] + $filters);
    }

    public function test_one_period_form_checks_saved_evidence_or_requests_a_refresh(): void
    {
        $this->financeFixture();
        Http::swap(new Factory);
        Http::preventStrayRequests();
        Queue::fake();
        $endpoint = route('sap.sync', $this->source->id);
        $fields = ['period_start' => '2026-11-01', 'period_end' => '2026-11-02', 'groups' => ['JournalEntries'], 'request_key' => (string) Str::uuid()];
        $destination = route('workspace.show', ['module' => 'sap', 'tab' => 'Sync Periode', 'source_id' => $this->source->id,
            'stored' => 'history', 'stored_from' => $fields['period_start'], 'stored_to' => $fields['period_end'], 'stored_groups' => $fields['groups']]);
        $runs = SapSyncRun::where('sap_data_source_id', $this->source->id)->count();

        $this->actingAs($this->maker)->post($endpoint, $fields + ['period_action' => 'stored'])
            ->assertStatus(303)->assertRedirect($destination);
        $page = $this->get($destination)->assertOk()->assertSee('Lihat data tersimpan')->assertSee('Perbarui dari SAP');
        $this->assertSame($this->sap->id, $page->viewData('storedResult')['snapshot']->id);
        $this->post($endpoint, $fields + ['period_action' => 'refresh'])->assertForbidden();
        $this->assertSame($runs, SapSyncRun::where('sap_data_source_id', $this->source->id)->count());
        Queue::assertNothingPushed();

        $this->actingAs($this->reviewer)->post($endpoint, $fields + ['period_action' => 'refresh'])
            ->assertRedirect($destination);
        $this->assertSame($runs + 1, SapSyncRun::where('sap_data_source_id', $this->source->id)->count());
        $this->assertDatabaseHas('sap_sync_runs', ['sap_data_source_id' => $this->source->id, 'status' => 'queued',
            'idempotency_key' => hash('sha256', $fields['request_key']), 'period_end' => $fields['period_end']]);
        $this->get($destination)->assertOk()->assertSee('Pembaruan SAP masuk antrean')->assertSee('data-sap-run=', false);
        $this->post($endpoint, $fields + ['period_action' => 'refresh'])->assertRedirect($destination);
        $this->assertSame($runs + 1, SapSyncRun::where('sap_data_source_id', $this->source->id)->count());
        Http::assertNothingSent();
    }

    public function test_history_uses_the_exact_saved_cutoff_without_requesting_sap(): void
    {
        $this->financeFixture();
        $original = $this->sap;
        $later = $this->snapshot($this->objects, '2026-10-31', '2026-11-03');
        Http::swap(new Factory);
        Http::preventStrayRequests();
        Queue::fake();
        $before = SapSnapshot::where('sap_data_source_id', $this->source->id)->count();
        $runs = SapSyncRun::where('sap_data_source_id', $this->source->id)->count();
        $lookup = ['stored' => 'history', 'stored_from' => '2026-11-01', 'stored_to' => '2026-11-02',
            'stored_groups' => ['JournalEntries']];

        $result = $this->actingAs($this->maker)->get($this->history($lookup))
            ->assertOk()->assertSee('ID SAP tersimpan')->assertSee('data-sap-stored-result', false)
            ->viewData('storedResult');
        $this->assertSame($original->id, $result['snapshot']->id);
        $this->assertSame(['2026-11-01', '2026-11-02'], array_column($result['rows']->items(), 'date'));
        $this->get($this->history(array_replace($lookup, ['stored_groups' => ['']])))
            ->assertOk()->assertSee('data-sap-stored-result', false);
        $this->get($this->history(array_replace($lookup, ['stored_to' => '2026-11-04'])))
            ->assertOk()->assertSee('Belum ada snapshot tersimpan');
        $this->get($this->history(array_replace($lookup, ['stored_from' => '2026-10-29'])))
            ->assertOk()->assertSee('Belum ada snapshot tersimpan');
        $this->get($this->history($lookup + ['stored_run' => $later->sap_sync_run_id]))->assertNotFound();
        $this->assertSame($before, SapSnapshot::where('sap_data_source_id', $this->source->id)->count());
        $this->assertSame($runs, SapSyncRun::where('sap_data_source_id', $this->source->id)->count());
        Queue::assertNothingPushed();
        Http::assertNothingSent();
    }

    public function test_coa_reads_saved_metadata_without_showing_a_snapshot_balance(): void
    {
        $this->financeFixture();
        $objects = $this->objects;
        $objects['ChartOfAccounts'][0]['Name'] = 'Rekening uji 12345678901234';
        $objects['ChartOfAccounts'][0]['Balance'] = '987654321.1234';
        $snapshot = $this->snapshot($objects);
        Http::swap(new Factory);
        Http::preventStrayRequests();
        Queue::fake();

        $result = $this->actingAs($this->maker)->get($this->history(['stored' => 'coa', 'stored_key' => 'BANK_']))
            ->assertOk()->assertSee('Kode akun')->assertSee('Rekening uji ••••1234')
            ->assertDontSee('12345678901234')->assertDontSee('987654321.1234')->viewData('storedResult');
        $this->assertSame($snapshot->id, $result['snapshot']->id);
        $this->assertSame(['BANK_GL'], array_column($result['rows']->items(), 'key'));
        $this->get($this->history(['stored' => 'history', 'stored_run' => (string) Str::uuid()]))->assertNotFound();
        $this->actingAs($this->actor('finance_staff'))->get($this->history(['stored' => 'coa']))->assertForbidden();
        Queue::assertNothingPushed();
        Http::assertNothingSent();
    }
}
