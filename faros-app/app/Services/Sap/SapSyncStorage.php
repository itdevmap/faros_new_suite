<?php

namespace App\Services\Sap;

use App\Models\SapSnapshot;
use App\Models\SapSyncRun;
use App\Services\AuditTrailService;
use Illuminate\Support\Facades\DB;

/** Read only the signed storage metadata for runs that the caller has already authorized. */
final class SapSyncStorage
{
    public function forRuns(iterable $runs): array
    {
        $completed = collect($runs)->filter(fn (SapSyncRun $run) => $run->status === 'completed')->keyBy('id');
        if ($completed->isEmpty()) {
            return [];
        }
        $snapshots = SapSnapshot::withoutGlobalScope(SapSnapshot::ACTIVE_PUBLICATION)
            ->whereIn('sap_sync_run_id', $completed->keys())
            ->get(['id', 'sap_sync_run_id', 'company_id', 'sap_data_source_id', 'company_db', 'environment', 'content_hash'])
            ->filter(function (SapSnapshot $snapshot) use ($completed) {
                $run = $completed->get($snapshot->sap_sync_run_id);

                return $run && $snapshot->company_id === $run->company_id && $snapshot->sap_data_source_id === $run->sap_data_source_id
                    && $snapshot->company_db === $run->company_db && $snapshot->environment === $run->environment;
            })->keyBy('id');
        if ($snapshots->isEmpty()) {
            return [];
        }
        $events = DB::table('audit_events')->whereIn('entity_id', $snapshots->keys())
            ->whereIn('action', ['sync.completed', 'sync.current_documents_published'])->orderByDesc('sequence')->get();
        $stats = [];
        foreach ($events as $event) {
            $snapshot = $snapshots->get($event->entity_id);
            if ($event->module !== 'sap' || $event->entity_type !== 'sap_snapshot' || $event->company_id !== $snapshot->company_id) {
                continue;
            }
            $after = json_decode($event->after_data ?? '', true);
            if (($after['source_id'] ?? null) !== $snapshot->sap_data_source_id
                || ! hash_equals($snapshot->content_hash, (string) ($after['checksum'] ?? ''))
                || ! app(AuditTrailService::class)->authenticateRecord($event)) {
                continue;
            }
            $payload = $after['counts'] ?? null;
            if (! is_array($payload)) {
                continue;
            }
            $counts = array_intersect_key($payload, array_flip(['new_versions', 'reused_versions', 'payload_bytes']));
            $counts = array_filter($counts, fn ($value) => is_int($value) && $value >= 0);
            if ($counts) {
                $id = $snapshot->sap_sync_run_id;
                $stats[$id] = ($stats[$id] ?? []) + $counts;
            }
        }

        foreach ($stats as &$item) {
            $item += ['new_versions' => null, 'reused_versions' => null, 'payload_bytes' => null];
            $item['payload_label'] = $item['payload_bytes'] === null ? null : $this->formatBytes($item['payload_bytes']);
            $item['version_label'] = $item['new_versions'] === null || $item['reused_versions'] === null ? null
                : number_format($item['new_versions'], 0, ',', '.').' baru · '.number_format($item['reused_versions'], 0, ',', '.').' dipakai ulang';
        }
        unset($item);

        return $stats;
    }

    private function formatBytes(int $bytes): string
    {
        foreach (['GiB' => 1024 ** 3, 'MiB' => 1024 ** 2, 'KiB' => 1024] as $unit => $size) {
            if ($bytes >= $size) {
                return number_format($bytes / $size, 2, ',', '.').' '.$unit;
            }
        }

        return $bytes.' B';
    }
}
