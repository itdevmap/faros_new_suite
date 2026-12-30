<?php

namespace App\Services\Sap;

use App\Models\SapDataSource;
use App\Models\SapSnapshot;
use App\Models\SapSnapshotRow;
use App\Models\SapSyncRun;
use App\Services\AuditTrailService;
use App\Services\EvidencePayloadStore;
use App\Services\Reconciliation\SnapshotEvidence;
use App\Services\Reconciliation\SnapshotPayloadBudget;
use DomainException;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Shared immutable document versions, ordered snapshot manifests and one current identity. */
class CurrentSapDocuments
{
    private ?bool $schemaReady = null;

    private ?bool $orderedIndex = null;

    private function hasOrderedIndex(): bool
    {
        return $this->orderedIndex ??= Schema::hasIndex('sap_snapshot_rows', 'sap_rows_snapshot_object_id');
    }

    public function ready(): bool
    {
        return $this->schemaReady ??= DB::table('migrations')
            ->where('migration', '2026_12_22_000002_create_operational_document_versions')->exists();
    }

    public function enabled(): bool
    {
        return config('sap.shared_document_versions', true) && $this->ready();
    }

    /** Avoid materializing the cross-publication UNION for ordinary single-snapshot reads. */
    public function rows(string $snapshotId, ?string $object = null): Builder
    {
        if (! DB::table('sap_snapshot_row_links')->where('sap_snapshot_id', $snapshotId)->exists()) {
            $query = DB::table('sap_snapshot_rows as r')->where('r.sap_snapshot_id', $snapshotId)
                ->when($object !== null, fn ($query) => $query->where('r.object_type', $object))
                ->selectRaw('r.id, r.sap_data_source_id, r.company_id, r.environment, r.company_db, r.object_type, r.source_key, r.posting_date, r.version_hash, r.payload, r.sap_snapshot_id, r.id AS row_order');
            if ($this->hasOrderedIndex()) {
                $query->forceIndex('sap_rows_snapshot_object_id');
            }

            return $query;
        }

        return DB::table('sap_snapshot_row_links as l')->join('sap_snapshot_row_sets as s', 's.id', '=', 'l.row_set_id')
            ->join(DB::raw("JSON_TABLE(s.row_ids, '$[*]' COLUMNS(row_order FOR ORDINALITY, source_row_id BIGINT PATH '$')) j"), DB::raw('TRUE'), '=', DB::raw('TRUE'))
            ->join('sap_snapshot_rows as r', 'r.id', '=', 'j.source_row_id')->where('l.sap_snapshot_id', $snapshotId)
            ->when($object !== null, fn ($query) => $query->where('l.object_type', $object))
            ->selectRaw('r.id, r.sap_data_source_id, r.company_id, r.environment, r.company_db, r.object_type, r.source_key, r.posting_date, r.version_hash, r.payload, l.sap_snapshot_id, j.row_order');
    }

    /** Page small immutable IDs first; never filesort encrypted LONGTEXT for each hash-stream page. */
    public function orderedRows(SapSnapshot $snapshot, string $object, int $batch, array $storedSizes = [], ?int $bufferBytes = null, ?int $maxRows = null): iterable
    {
        $set = DB::table('sap_snapshot_row_links as l')->join('sap_snapshot_row_sets as s', 's.id', '=', 'l.row_set_id')
            ->where('l.sap_snapshot_id', $snapshot->id)->where('l.object_type', $object)->first(['s.row_ids', 's.row_count', 's.object_type']);
        if (! $set) {
            if (DB::table('sap_snapshot_row_links')->where('sap_snapshot_id', $snapshot->id)->exists()) {
                throw new DomainException('RECON_SNAPSHOT_INTEGRITY');
            }
            $query = SapSnapshotRow::withoutGlobalScopes()->where('sap_snapshot_id', $snapshot->id)->where('object_type', $object);
            if ($this->hasOrderedIndex()) {
                $query->forceIndex('sap_rows_snapshot_object_id');
            }
            yield from $query->lazyById($batch);

            return;
        }
        $ids = json_decode($set->row_ids, true, flags: JSON_THROW_ON_ERROR);
        if (! is_array($ids) || ! array_is_list($ids) || count($ids) !== (int) $set->row_count || $set->object_type !== $object) {
            throw new DomainException('RECON_SNAPSHOT_INTEGRITY');
        }
        $ordinal = 0;
        $batches = $storedSizes && $bufferBytes !== null
            ? app(SnapshotPayloadBudget::class)->batches($ids, $storedSizes, $maxRows ?? $batch, $bufferBytes)
            : array_chunk($ids, max(1, $batch));
        foreach ($batches as $chunk) {
            $rows = SapSnapshotRow::withoutGlobalScopes()->whereIn('id', $chunk)->get()->keyBy('id');
            foreach ($chunk as $id) {
                $row = $rows->get($id);
                if (! $row || $row->object_type !== $object) {
                    throw new DomainException('RECON_SNAPSHOT_INTEGRITY');
                }
                $row->setAttribute('sap_snapshot_id', $snapshot->id);
                $row->setAttribute('row_order', ++$ordinal);
                yield $row;
            }
        }
    }

    public function identity(SapDataSource $source, string $object, string $key): string
    {
        return hash('sha256', json_encode([$source->company_id, $source->id, $source->environment, $source->company_db, $object, $key], JSON_THROW_ON_ERROR));
    }

    /** Adopt an authenticated legacy publication without copying, updating or deleting its rows. */
    public function adopt(SapSnapshot $snapshot, ?callable $checkpoint = null): array
    {
        if (! app()->runningInConsole() || ! $this->enabled()) {
            throw new DomainException('SAP_ADOPTION_CLI_SCHEMA_REQUIRED');
        }

        $notify = fn (string $stage) => $checkpoint ? $checkpoint($stage) : null;
        $notify('waiting_source');

        return DB::transaction(function () use ($snapshot, $notify) {
            $source = SapDataSource::whereKey($snapshot->sap_data_source_id)->lockForUpdate()->firstOrFail();
            $notify('source_locked');
            $run = SapSyncRun::findOrFail($snapshot->sap_sync_run_id);
            if (DB::table('sap_snapshot_row_links')->where('sap_snapshot_id', $snapshot->id)->exists()) {
                return ['already_shared' => true];
            }
            if (DB::table('sap_current_documents')->where('sap_data_source_id', $source->id)->exists()) {
                throw new DomainException('SAP_ADOPTION_CURRENT_INDEX_ALREADY_INITIALIZED');
            }
            logger()->info('Operational publication adoption', ['stage' => 'authenticate', 'source_id' => $source->id]);
            $notify('authenticate');
            app(SnapshotEvidence::class)->read($snapshot->id, $run->object_types, $snapshot->period_end, financial: true, retain: false);
            $rows = function () use ($snapshot, $run) {
                foreach ($run->object_types as $object) {
                    $query = SapSnapshotRow::withoutGlobalScopes()->where('sap_snapshot_id', $snapshot->id)->where('object_type', $object);
                    if ($this->hasOrderedIndex()) {
                        $query->forceIndex('sap_rows_snapshot_object_id');
                    }
                    yield from $query->lazyById(100);
                }
            };
            logger()->info('Operational publication adoption', ['stage' => 'register_versions', 'source_id' => $source->id]);
            $notify('register_versions');
            $registrations = [];
            foreach ($rows() as $row) {
                $documentId = $this->identity($source, $row->object_type, $row->source_key);
                $versionId = hash('sha256', $documentId.':'.$row->version_hash);
                $registrations[] = ['id' => $versionId, 'document_id' => $documentId,
                    'version_hash' => $row->version_hash, 'source_row_id' => $row->id, 'created_at' => now('UTC')];
                if (count($registrations) >= 100) {
                    DB::table('sap_document_versions')->insertOrIgnore($registrations);
                    $registrations = [];
                }
            }
            if ($registrations) {
                DB::table('sap_document_versions')->insertOrIgnore($registrations);
            }
            $items = (function () use ($rows) {
                foreach ($rows() as $row) {
                    yield ['object' => $row->object_type, 'row' => $row->payload];
                }
            })();
            logger()->info('Operational publication adoption', ['stage' => 'publish_references', 'source_id' => $source->id]);
            $notify('publish_references');
            $stats = $this->publish($snapshot, $run, $source, $items);
            // Authenticate the entire logical publication again before committing its references.
            logger()->info('Operational publication adoption', ['stage' => 'verify_references', 'source_id' => $source->id]);
            $notify('verify_references');
            app(SnapshotEvidence::class)->read($snapshot->id, $run->object_types, $snapshot->period_end, financial: true, retain: false);
            $notify('append_audit');
            app(AuditTrailService::class)->append('system', 'storage.sap_publication_adopted', 'sap_snapshot', $snapshot->id,
                companyId: $snapshot->company_id, after: ['checksum' => $snapshot->content_hash, 'counts' => $stats]);

            return $stats;
        }, 3);
    }

    public function publish(SapSnapshot $snapshot, SapSyncRun $run, SapDataSource $source, iterable $items): array
    {
        if (DB::transactionLevel() === 0 || $snapshot->sap_sync_run_id !== $run->id
            || $snapshot->sap_data_source_id !== $source->id || $snapshot->company_id !== $source->company_id
            || $snapshot->environment !== $source->environment || $snapshot->company_db !== $source->company_db
            || $run->source_version !== $source->version) {
            throw new DomainException('SAP_CURRENT_PUBLICATION_SCOPE');
        }
        $stats = ['records' => 0, 'new_versions' => 0, 'reused_versions' => 0, 'payload_bytes' => 0,
            'created' => 0, 'changed' => 0, 'unchanged' => 0, 'missing_in_coverage' => 0];
        $sets = array_fill_keys($run->object_types, []);
        $seen = [];
        $batch = [];
        $bytes = 0;
        foreach ($items as $item) {
            $object = $item['object'];
            if (! array_key_exists($object, $sets)) {
                throw new DomainException('SAP_CURRENT_OBJECT_SCOPE');
            }
            $row = $item['row'];
            $definition = config('sap.objects.'.$object);
            $key = (string) $row[$definition['key']];
            $documentId = $this->identity($source, $object, $key);
            if (isset($seen[$documentId])) {
                throw new DomainException('SAP_DUPLICATE_SOURCE_KEY');
            }
            $seen[$documentId] = true;
            $json = json_encode($row, JSON_THROW_ON_ERROR);
            if ($batch && (count($batch) >= 100 || $bytes + strlen($json) > 4 * 1024 * 1024)) {
                $this->storeBatch($snapshot, $source, $batch, $sets, $stats);
                $batch = [];
                $bytes = 0;
            }
            $hash = hash('sha256', $json);
            $batch[] = ['document_id' => $documentId, 'version_id' => hash('sha256', $documentId.':'.$hash),
                'object_type' => $object, 'source_key' => $key, 'version_hash' => $hash,
                'posting_date' => $definition['date'] ? substr($row[$definition['date']], 0, 10) : null, 'payload' => $row];
            $bytes += strlen($json);
        }
        if ($batch) {
            $this->storeBatch($snapshot, $source, $batch, $sets, $stats);
        }
        foreach ($sets as $object => $ids) {
            $scope = hash('sha256', json_encode([$source->company_id, $source->id, $source->environment, $source->company_db, $object], JSON_THROW_ON_ERROR));
            $json = json_encode($ids, JSON_THROW_ON_ERROR);
            $setId = hash('sha256', $scope.':'.$json);
            DB::table('sap_snapshot_row_sets')->insertOrIgnore(['id' => $setId, 'scope_hash' => $scope,
                'object_type' => $object, 'row_ids' => $json, 'row_count' => count($ids), 'created_at' => now('UTC')]);
            $set = DB::table('sap_snapshot_row_sets')->where('id', $setId)->first();
            if (! $set || $set->scope_hash !== $scope || $set->object_type !== $object || (int) $set->row_count !== count($ids)
                || json_decode($set->row_ids, true, flags: JSON_THROW_ON_ERROR) !== $ids) {
                throw new DomainException('SAP_CURRENT_MANIFEST_INTEGRITY');
            }
            DB::table('sap_snapshot_row_links')->insert(['sap_snapshot_id' => $snapshot->id, 'object_type' => $object, 'row_set_id' => $setId]);
            // A complete period read can report absence only inside its exact
            // object/date coverage. Open-item and identity queries cannot do so.
            if ($run->coverage_mode === 'period' && ! $run->reconciliation_ids) {
                $missing = DB::table('sap_current_documents')->where('sap_data_source_id', $source->id)
                    ->where('company_id', $source->company_id)->where('environment', $source->environment)->where('company_db', $source->company_db)
                    ->where('source_version', $source->version)->where('object_type', $object)->where('state', 'PRESENT')
                    ->when(config('sap.objects.'.$object.'.date'), fn ($query) => $query->whereBetween('posting_date', [$run->period_start, $run->period_end]))
                    ->where('last_snapshot_id', '!=', $snapshot->id);
                $stats['missing_in_coverage'] += (clone $missing)->count();
                $missing->update(['state' => 'MISSING_IN_COVERAGE', 'revision' => DB::raw('revision+1'),
                    'last_snapshot_id' => $snapshot->id, 'observed_at' => $snapshot->captured_at]);
            }
        }

        return $stats;
    }

    private function storeBatch(SapSnapshot $snapshot, SapDataSource $source, array $batch, array &$sets, array &$stats): void
    {
        $versions = DB::table('sap_document_versions')->whereIn('id', array_column($batch, 'version_id'))->get()->keyBy('id');
        $stored = SapSnapshotRow::withoutGlobalScopes()->whereIn('id', $versions->pluck('source_row_id'))->get()->keyBy('id');
        $current = DB::table('sap_current_documents')->whereIn('id', array_column($batch, 'document_id'))->lockForUpdate()->get()->keyBy('id');
        $new = [];
        foreach ($batch as $entry) {
            $version = $versions->get($entry['version_id']);
            if ($version) {
                $row = $stored->get($version->source_row_id);
                if (! $row || $version->document_id !== $entry['document_id'] || $version->version_hash !== $entry['version_hash']
                    || $row->company_id !== $source->company_id || $row->sap_data_source_id !== $source->id
                    || $row->environment !== $source->environment || $row->company_db !== $source->company_db
                    || $row->object_type !== $entry['object_type'] || $row->source_key !== $entry['source_key']
                    || $row->version_hash !== $entry['version_hash'] || $row->payload !== $entry['payload']) {
                    throw new DomainException('SAP_CURRENT_VERSION_INTEGRITY');
                }
                $stats['reused_versions']++;
            } else {
                $new[] = ['sap_snapshot_id' => $snapshot->id, 'sap_data_source_id' => $source->id, 'company_id' => $source->company_id,
                    'environment' => $source->environment, 'company_db' => $source->company_db,
                    ...array_intersect_key($entry, array_flip(['object_type', 'source_key', 'posting_date', 'version_hash', 'payload']))];
            }
        }
        if ($new) {
            $written = app(EvidencePayloadStore::class)->insertRows(new SapSnapshotRow, $new, reuseSharedOnly: true);
            $stats['payload_bytes'] = $stats['payload_bytes'] === null || $written === null ? null : $stats['payload_bytes'] + $written;
            $inserted = DB::table('sap_snapshot_rows')->where('sap_snapshot_id', $snapshot->id)
                ->where(function ($query) use ($new) {
                    foreach (collect($new)->groupBy('object_type') as $object => $entries) {
                        $query->orWhere(fn ($part) => $part->where('object_type', $object)->whereIn('source_key', $entries->pluck('source_key')));
                    }
                })->get(['id', 'object_type', 'source_key', 'version_hash']);
            foreach ($inserted as $row) {
                $documentId = $this->identity($source, $row->object_type, $row->source_key);
                $versionId = hash('sha256', $documentId.':'.$row->version_hash);
                if (! $versions->has($versionId)) {
                    $record = ['id' => $versionId, 'document_id' => $documentId, 'version_hash' => $row->version_hash,
                        'source_row_id' => $row->id, 'created_at' => now('UTC')];
                    DB::table('sap_document_versions')->insert($record);
                    $versions->put($versionId, (object) $record);
                    $stats['new_versions']++;
                }
            }
        }
        $updates = [];
        foreach ($batch as $entry) {
            $version = $versions->get($entry['version_id']);
            if (! $version) {
                throw new DomainException('SAP_CURRENT_VERSION_MISSING');
            }
            $sets[$entry['object_type']][] = (int) $version->source_row_id;
            $old = $current->get($entry['document_id']);
            $changed = $old && ($old->document_version_id !== $entry['version_id'] || $old->state !== 'PRESENT');
            $stats[$old ? ($changed ? 'changed' : 'unchanged') : 'created']++;
            $stats['records']++;
            $updates[] = ['id' => $entry['document_id'], 'company_id' => $source->company_id, 'sap_data_source_id' => $source->id,
                'environment' => $source->environment, 'company_db' => $source->company_db, 'source_version' => $source->version,
                'object_type' => $entry['object_type'], 'source_key' => $entry['source_key'], 'posting_date' => $entry['posting_date'],
                'document_version_id' => $entry['version_id'], 'last_snapshot_id' => $snapshot->id,
                'revision' => $old ? $old->revision + (int) $changed : 1, 'state' => 'PRESENT', 'observed_at' => $snapshot->captured_at];
        }
        DB::table('sap_current_documents')->upsert($updates, ['id'], ['source_version', 'posting_date', 'document_version_id', 'last_snapshot_id', 'revision', 'state', 'observed_at']);
    }
}
