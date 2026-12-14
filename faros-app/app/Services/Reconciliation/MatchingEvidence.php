<?php

namespace App\Services\Reconciliation;

use App\Models\AuditEvent;
use App\Services\AuditTrailService;
use DomainException;

class MatchingEvidence
{
    /** Latest immutable proof per entity; preserve replay detection without loading its whole history. */
    public function latestRecords(string $action, iterable $ids): \Illuminate\Support\Collection
    {
        $latest=\Illuminate\Support\Facades\DB::table('audit_events')->selectRaw('entity_id,MAX(sequence) AS latest_sequence')->where('action',$action)->whereIn('entity_id',$ids)->groupBy('entity_id');
        return \Illuminate\Support\Facades\DB::table('audit_events as proof')->joinSub($latest,'latest_proof',fn($join)=>$join->on('proof.sequence','=','latest_proof.latest_sequence'))->get(['proof.*'])->keyBy('entity_id');
    }

    public function hash(array $value): string
    {
        $sort = function ($item) use (&$sort) {
            if (! is_array($item)) { return $item; }
            if (! array_is_list($item)) { ksort($item); }
            return array_map($sort, $item);
        };
        return hash('sha256', json_encode($sort($value), JSON_THROW_ON_ERROR|JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE));
    }

    public function event(string $action, string $id, string $hash, ?object $record = null): AuditEvent
    {
        // Optional raw record comes from latestRecords in this same read transaction.
        // Authenticate every signature; this is batching, never a persisted trust cache.
        $event = $record ? (new AuditEvent)->newFromBuilder((array) $record) : AuditEvent::where('action', $action)->where('entity_id', $id)->orderByDesc('sequence')->first();
        if (! $event || $event->action !== $action || $event->entity_id !== $id
            || ! hash_equals($event->after_data['checksum'] ?? '', $hash)
            || ! app(AuditTrailService::class)->authenticateRecord($event->getRawOriginal())) {
            throw new DomainException('BANK_MATCH_EVIDENCE_INTEGRITY');
        }
        return $event;
    }
}
