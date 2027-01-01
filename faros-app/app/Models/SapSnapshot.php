<?php

namespace App\Models;

use App\Services\Sap\SapPublicationPurpose;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

class SapSnapshot extends Model
{
    public const CLOSING_PURPOSE_SCOPE = 'closing_publication_isolation';

    /** Purpose opt-in only. Callers still authorize and verify the complete source. */
    public function scopeWithClosingPublications(Builder $q): Builder
    {
        return $q->withoutGlobalScope(self::CLOSING_PURPOSE_SCOPE);
    }

    public $timestamps = false;

    public $incrementing = false;

    protected $keyType = 'string';

    protected $guarded = [];

    protected $dateFormat = 'Y-m-d H:i:s.u';

    public const ACTIVE_PUBLICATION = 'active_publication';

    protected static function booted(): void
    {
        static::addGlobalScope(self::CLOSING_PURPOSE_SCOPE, fn (Builder $query) => $query->whereNotIn(
            $query->getModel()->qualifyColumn('sap_sync_run_id'), SapPublicationPurpose::closingRunIds()
        ));
        static::addGlobalScope(self::ACTIVE_PUBLICATION, function (Builder $query): void {
            $query->whereNotExists(AuditEvent::selectRaw('1')->whereColumn('entity_id', 'sap_snapshots.id')
                ->where('action', 'sync.snapshot_archived')->whereNotExists(
                    AuditEvent::from('audit_events as restoration')->selectRaw('1')
                        ->whereColumn('restoration.entity_id', 'audit_events.entity_id')
                        ->whereColumn('restoration.sequence', '>', 'audit_events.sequence')
                        ->where('restoration.action', 'sync.snapshot_restored')
                ));
        });
    }

    public function scopeWithPublicationSequence(Builder $query): Builder
    {
        return $query->select('sap_snapshots.*')->selectSub(
            AuditEvent::select('sequence')->whereColumn('entity_id', 'sap_snapshots.id')
                ->where('action', 'sync.completed')->orderByDesc('sequence')->limit(1),
            'publication_sequence',
        );
    }

    public function scopeWithRequiredObjects(Builder $query, array $objects): Builder
    {
        $runs = SapSyncRun::select('sap_sync_runs.id')->where('sap_sync_runs.status', 'completed')
            ->whereExists(SapDataSource::select('sap_data_sources.id')->whereColumn('sap_data_sources.id', 'sap_sync_runs.sap_data_source_id')
                ->whereColumn('sap_data_sources.company_id', 'sap_sync_runs.company_id')
                ->whereColumn('sap_data_sources.environment', 'sap_sync_runs.environment')
                ->whereColumn('sap_data_sources.company_db', 'sap_sync_runs.company_db')->where('sap_data_sources.is_active', true));
        foreach (['sap_data_source_id', 'company_id', 'environment', 'company_db', 'period_start', 'period_end'] as $field) {
            $runs->whereColumn('sap_sync_runs.'.$field, 'sap_snapshots.'.$field);
        }
        foreach ($objects as $object) {
            $runs->whereJsonContains('sap_sync_runs.object_types', $object);
        }

        return $query->whereIn('sap_snapshots.sap_sync_run_id', $runs);
    }

    public function scopeInPublicationOrder(Builder $query): Builder
    {
        return $query->withPublicationSequence()
            ->orderByDesc('sap_snapshots.period_end')
            ->orderByDesc('publication_sequence')
            ->orderByDesc('sap_snapshots.captured_at')
            ->orderByDesc('sap_snapshots.id');
    }

    protected function casts(): array
    {
        return ['coverage' => 'array'];
    }
}
