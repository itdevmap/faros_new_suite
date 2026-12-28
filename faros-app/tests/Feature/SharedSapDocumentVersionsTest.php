<?php

namespace Tests\Feature;

use App\Models\SapSnapshotRow;
use App\Models\SapSyncRun;
use App\Services\EvidencePayloadCodec;
use App\Services\EvidencePayloadStore;
use App\Services\EvidenceStorageMaintenance;
use App\Services\Reconciliation\PublicationIdentity;
use App\Services\Reconciliation\SnapshotEvidence;
use App\Services\Sap\CurrentSapDocuments;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\AssertionFailedError;
use Tests\Support\ReconciliationFixture;
use Tests\TestCase;

class SharedSapDocumentVersionsTest extends TestCase
{
    use DatabaseTransactions, ReconciliationFixture;

    private function physicalCount(): int
    {
        return DB::table('sap_snapshot_rows')->where('sap_data_source_id', $this->source->id)->count();
    }

    public function test_populated_membership_seals_refuse_rollback(): void
    {
        $this->financeFixture();
        $migration = require database_path('migrations/2026_12_22_000005_seal_shared_publication_memberships.php');
        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('forward repair');
        $migration->down();
    }

    public function test_legacy_adoption_keeps_original_rows_and_reuses_them_on_next_sync(): void
    {
        config(['sap.shared_document_versions' => false]);
        $this->financeFixture();
        $before = $this->physicalCount();
        $hash = $this->sap->content_hash;
        config(['sap.shared_document_versions' => true]);
        $stats = app(CurrentSapDocuments::class)->adopt($this->sap);
        $this->assertSame($before, $stats['reused_versions']);
        $this->assertSame(0, $stats['new_versions']);
        $this->assertSame($before, $this->physicalCount());
        $this->snapshot();
        $this->assertSame($before, $this->physicalCount());
        $this->assertSame($hash, $this->sap->fresh()->content_hash);
    }

    public function test_equivalence_requires_coverage_namespace_and_extraction_day(): void
    {
        $this->financeFixture();
        $identity = app(PublicationIdentity::class);
        foreach (['company_id', 'period_end', 'captured_at', 'coverage'] as $field) {
            $copy = clone $this->sap;
            $copy->$field = match ($field) {
                'company_id' => $copy->company_id + 1,
                'period_end' => '2026-11-03',
                'captured_at' => CarbonImmutable::parse($copy->captured_at, 'UTC')->addDay()->format('Y-m-d H:i:s.u'),
                'coverage' => ['mode' => 'partial'],
            };
            $this->assertFalse($identity->same($this->sap, $copy), $field);
        }
    }

    public function test_identical_downloads_share_versions_and_preserve_both_complete_snapshots(): void
    {
        $this->financeFixture();
        $physical = $this->physicalCount();
        $logical = SapSnapshotRow::where('sap_snapshot_id', $this->sap->id)->count();
        $next = $this->snapshot();
        $this->assertSame($physical, $this->physicalCount());
        $this->assertSame($logical, SapSnapshotRow::where('sap_snapshot_id', $next->id)->count());
        $row = SapSnapshotRow::where('sap_snapshot_id', $next->id)->firstOrFail();
        $this->assertSame($next->id, $row->fresh()->sap_snapshot_id);
        $this->assertSame($this->sap->content_hash, $next->content_hash);
        $this->assertSame($physical, DB::table('sap_document_versions')->whereIn('source_row_id', DB::table('sap_snapshot_rows')->where('sap_data_source_id', $this->source->id)->select('id'))->count());
        $this->assertSame($physical, DB::table('sap_current_documents')->where('sap_data_source_id', $this->source->id)->count());
        $read = app(SnapshotEvidence::class)->readFinancial($next->id, array_keys($this->objects), $next->period_end);
        $old = app(SnapshotEvidence::class)->readFinancial($this->sap->id, array_keys($this->objects), $this->sap->period_end, current: false);
        $this->assertSame($old['objects'], $read['objects']);
        $this->assertSame(0, DB::table('sap_snapshot_rows')->where('sap_snapshot_id', $next->id)->count());
    }

    public function test_storage_metrics_are_signed_and_show_exact_writes_or_reuse_in_history(): void
    {
        config(['performance.shared_payloads' => true]);
        $this->financeFixture();
        $initial = $this->sap;
        $physical = DB::table('sap_snapshot_rows')->where('sap_snapshot_id', $initial->id)->pluck('payload');
        foreach ($physical as $payload) {
            $this->assertStringStartsWith(EvidencePayloadCodec::PREFIX, $payload);
        }
        $bytes = $physical->sum(fn (string $payload) => strlen($payload));
        $this->assertGreaterThan(0, $bytes);
        $next = $this->snapshot();
        $this->actingAs($this->maker)->getJson(route('sap.status', $initial->sap_sync_run_id))
            ->assertOk()->assertJsonPath('storage.new_versions', $physical->count())
            ->assertJsonPath('storage.reused_versions', 0)->assertJsonPath('storage.payload_bytes', $bytes);
        $this->getJson(route('sap.status', $next->sap_sync_run_id))
            ->assertOk()->assertJsonPath('storage.new_versions', 0)
            ->assertJsonPath('storage.reused_versions', $physical->count())->assertJsonPath('storage.payload_bytes', 0);
        $this->get(route('workspace.show', ['module' => 'sap', 'tab' => 'Riwayat', 'source_id' => $this->source->id]))
            ->assertOk()->assertSee('0 B payload baru')->assertSee($physical->count().' dipakai ulang');

        $dryRun = app(EvidenceStorageMaintenance::class)->compact('sap', 100, (string) (DB::table('sap_snapshot_rows')
            ->where('sap_snapshot_id', $initial->id)->min('id') - 1));
        $this->assertSame(0, $dryRun['selected']);
        $this->actingAs($this->actor('finance_staff'))->getJson(route('sap.status', $next->sap_sync_run_id))->assertForbidden();
    }

    public function test_compaction_of_duplicate_legacy_payloads_is_smaller_and_preserves_original_snapshots(): void
    {
        config(['performance.shared_payloads' => false, 'sap.shared_document_versions' => false]);
        $this->financeFixture();
        $older = $this->sap;
        $newer = $this->snapshot();
        $rows = DB::table('sap_snapshot_rows')->whereIn('sap_snapshot_id', [$older->id, $newer->id]);
        $before = (clone $rows)->pluck('payload')->sum(fn (string $payload) => strlen($payload));
        $count = (clone $rows)->count();
        $start = (string) ((clone $rows)->min('id') - 1);
        $maintenance = app(EvidenceStorageMaintenance::class);
        $dryRun = $maintenance->compact('sap', $count, $start);
        $this->assertSame(0, $dryRun['converted']);
        $this->assertSame($before, $dryRun['old_bytes']);
        $this->assertSame($count, $maintenance->compact('sap', $count, $start, true)['converted']);

        $pointers = (clone $rows)->pluck('payload');
        $ids = $pointers->map(fn ($payload) => substr($payload, strlen(EvidencePayloadStore::PREFIX)))->unique()->values();
        $this->assertSame(intdiv($count, 2), $ids->count());
        $blobs = DB::table('evidence_payload_versions')->whereIn('id', $ids)->pluck('payload')->sum(fn (string $payload) => strlen($payload));
        $this->assertLessThan($before, $blobs + $pointers->sum(fn (string $payload) => strlen($payload)));
        $this->assertSame($count, (clone $rows)->count());
        foreach ([$older, $newer] as $snapshot) {
            $read = app(SnapshotEvidence::class)->readFinancial($snapshot->id, array_keys($this->objects), $snapshot->period_end, current: false);
            $this->assertSame($snapshot->content_hash, $read['snapshot']->content_hash);
        }
    }

    public function test_first_canonical_publication_reuses_preexisting_legacy_blobs(): void
    {
        config(['performance.shared_payloads' => true, 'sap.shared_document_versions' => false]);
        $this->financeFixture();
        $legacy = DB::table('sap_snapshot_rows')->where('sap_snapshot_id', $this->sap->id)->pluck('payload', 'source_key')->all();
        config(['sap.shared_document_versions' => true]);
        $next = $this->snapshot();
        $canonical = DB::table('sap_snapshot_rows')->where('sap_snapshot_id', $next->id)->pluck('payload', 'source_key')->all();
        $this->assertSame($legacy, $canonical);
        foreach ($canonical as $pointer) {
            $this->assertStringStartsWith(EvidencePayloadStore::PREFIX, $pointer);
        }
        $this->actingAs($this->maker)->getJson(route('sap.status', $next->sap_sync_run_id))
            ->assertOk()->assertJsonPath('storage.payload_bytes', array_sum(array_map('strlen', $canonical)));
    }

    public function test_selected_sap_compaction_preserves_other_rows_and_the_snapshot(): void
    {
        config(['performance.shared_payloads' => false, 'sap.shared_document_versions' => false]);
        $this->financeFixture();
        $rows = SapSnapshotRow::where('sap_snapshot_id', $this->sap->id)->orderBy('id')->take(2)->get();
        $target = $rows->last();
        $other = $rows->first();
        $maintenance = app(EvidenceStorageMaintenance::class);
        $this->assertSame(1, $maintenance->compact('sap', 10, '0', true, sapRowIds: [$target->id])['converted']);
        $this->assertStringStartsWith(EvidencePayloadStore::PREFIX, $target->fresh()->getRawOriginal('payload'));
        $this->assertSame($other->getRawOriginal('payload'), $other->fresh()->getRawOriginal('payload'));
        $this->assertSame($target->payload, $target->fresh()->payload);
        $read = app(SnapshotEvidence::class)->readFinancial($this->sap->id, array_keys($this->objects), $this->sap->period_end, current: false);
        $this->assertSame($this->sap->content_hash, $read['snapshot']->content_hash);
    }

    public function test_one_changed_document_adds_only_one_version_and_reverting_reuses_the_original(): void
    {
        $this->financeFixture();
        $physical = $this->physicalCount();
        $objects = $this->objects;
        $objects['IncomingPayments'][0]['DocNum'] = 99900020;
        $changed = $this->snapshot($objects);
        $this->assertSame($physical + 1, $this->physicalCount());
        $id = app(CurrentSapDocuments::class)->identity($this->source, 'IncomingPayments', '20');
        $this->assertSame(2, DB::table('sap_current_documents')->where('id', $id)->value('revision'));
        $this->assertSame(99900020, SapSnapshotRow::where('sap_snapshot_id', $changed->id)->where('object_type', 'IncomingPayments')->sole()->payload['DocNum']);
        $reverted = $this->snapshot();
        $this->assertSame($physical + 1, $this->physicalCount());
        $this->assertSame(3, DB::table('sap_current_documents')->where('id', $id)->value('revision'));
        $this->assertSame($this->sap->content_hash, $reverted->content_hash);
        app(SnapshotEvidence::class)->readIntegrity($reverted->id, array_keys($this->objects), $reverted->period_end);
    }

    public function test_absence_is_scoped_to_the_objects_of_a_complete_period_read(): void
    {
        $this->financeFixture();
        $id = app(CurrentSapDocuments::class)->identity($this->source, 'IncomingPayments', '20');
        $this->snapshot(['ChartOfAccounts' => [$this->objects['ChartOfAccounts'][0]]]);
        $this->assertSame('PRESENT', DB::table('sap_current_documents')->where('id', $id)->value('state'));
        $this->assertGreaterThan(0, DB::table('sap_current_documents')->where('sap_data_source_id', $this->source->id)->where('object_type', 'ChartOfAccounts')->where('state', 'MISSING_IN_COVERAGE')->count());
        $objects = $this->objects;
        $objects['IncomingPayments'] = [];
        $next = $this->snapshot($objects);
        $this->assertSame('MISSING_IN_COVERAGE', DB::table('sap_current_documents')->where('id', $id)->value('state'));
        $this->assertSame(0, SapSnapshotRow::where('sap_snapshot_id', $next->id)->where('object_type', 'IncomingPayments')->count());
        $this->assertSame(1, SapSnapshotRow::where('sap_snapshot_id', $this->sap->id)->where('object_type', 'IncomingPayments')->count());
        app(SnapshotEvidence::class)->readIntegrity($next->id, array_keys($this->objects), $next->period_end);
    }

    public function test_a_wrong_version_pointer_cannot_publish_a_new_snapshot(): void
    {
        $this->financeFixture();
        $objects = $this->objects;
        $objects['IncomingPayments'][0]['DocNum'] = 99900020;
        $documentId = app(CurrentSapDocuments::class)->identity($this->source, 'IncomingPayments', '20');
        $hash = hash('sha256', json_encode($objects['IncomingPayments'][0], JSON_THROW_ON_ERROR));
        $foreign = DB::table('sap_snapshot_rows')->where('sap_snapshot_id', $this->sap->id)->where('object_type', 'ChartOfAccounts')->value('id');
        DB::table('sap_document_versions')->insert(['id' => hash('sha256', $documentId.':'.$hash), 'document_id' => $documentId,
            'version_hash' => $hash, 'source_row_id' => $foreign, 'created_at' => now('UTC')]);
        $rejected = false;
        try {
            $this->snapshot($objects);
        } catch (AssertionFailedError $error) {
            $rejected = true;
            $this->assertStringContainsString('SAP_CURRENT_VERSION_INTEGRITY', $error->getMessage());
        }
        $this->assertTrue($rejected);
        $this->assertTrue(SapSyncRun::where('sap_data_source_id', $this->source->id)->where('status', 'failed')->where('error_code', 'SAP_CURRENT_VERSION_INTEGRITY')->exists());
    }
}
