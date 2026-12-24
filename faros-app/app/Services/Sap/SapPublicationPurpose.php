<?php

namespace App\Services\Sap;

use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/** Publication purpose is independent of source authorization and financial verification. */
class SapPublicationPurpose
{
    public const MIGRATION = '2026_12_17_000002_isolate_closing_publications';

    public static function closingRunIds(): Builder
    {
        return DB::table('sap_sync_runs')->select('id')->where(function ($q) {
            $q->where('coverage_mode', 'closing_period')->orWhereExists(function ($a) {
                $a->selectRaw('1')->from('audit_events')->whereColumn('entity_id', 'sap_sync_runs.id')->where('action', 'closing.automatic_window_queued');
            });
        });
    }

    public static function closingSnapshotIds(): Builder
    {
        return DB::table('sap_snapshots')->select('id')->whereIn('sap_sync_run_id', self::closingRunIds());
    }

    public static function nativeGeneration($sources = null): ?int
    {
        $installed = DB::table('migrations')->where('migration', self::MIGRATION)->exists();
        $q = DB::table($installed ? 'closing_operational_generations' : 'evidence_read_generations');
        if (! $installed) {
            $q->where('module', 'sap');
        }
        if ($sources !== null) {
            $q->whereIn('sap_data_source_id', $sources);
        }

        return $q->max('id');
    }

    public static function nativeMetadata($query, string $table)
    {
        if ($table === 'sap_sync_runs') {
            $query->whereNotIn('id', self::closingRunIds());
        }
        if ($table === 'sap_snapshots') {
            $query->whereNotIn('sap_sync_run_id', self::closingRunIds());
        }

        return $query;
    }

    public static function nativeSyncProofs($query)
    {
        return $query->where(function ($q) {
            $q->where('action', 'not like', 'sync.%')->orWhereNull('entity_id')->orWhere(function ($a) {
                $a->whereNotIn('entity_id', self::closingRunIds())->whereNotIn('entity_id', self::closingSnapshotIds());
            });
        });
    }
}
