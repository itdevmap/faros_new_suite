<?php

namespace App\Services\Reconciliation;

use App\Models\AuditEvent;
use App\Services\AuditReadIndex;
use App\Services\AuditTrailService;
use DomainException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class MatchingEvidence
{
    /** Batch immutable order links inside the existing consistent display read. */
    public function primeCandidateOrders(iterable $results): void
    {
        $ids = collect($results)->filter(fn ($result) => isset($result->payload['candidate_order']))->pluck('id');
        foreach ($ids->chunk(256) as $chunk) {
            $orders = DB::table('bank_match_candidate_links')->whereIn('bank_match_result_id', $chunk)
                ->orderBy('rank')->get(['bank_match_result_id', 'candidate_id'])->groupBy('bank_match_result_id');
            foreach ($chunk as $id) {
                app(BankDisplayReadScope::class)->remember('candidate-order:'.$id,
                    fn () => $orders->get($id, collect())->pluck('candidate_id')->all());
            }
        }
    }

    public function candidateOrder(string $resultId): array
    {
        return app(BankDisplayReadScope::class)->remember('candidate-order:'.$resultId,
            fn () => DB::table('bank_match_candidate_links')
                ->where('bank_match_result_id', $resultId)->orderBy('rank')->pluck('candidate_id')->all());
    }

    /** Latest immutable proof per entity; preserve replay detection without loading its whole history. */
    public function latestRecords(string $action, iterable $ids): Collection
    {
        $ids = collect($ids)->unique()->values();
        if ($ids->isEmpty()) {
            return collect();
        }
        // The scope exists only inside one consistent display transaction and
        // is discarded on any local write/rollback. Every caller still verifies
        // the returned signature; nothing is trusted across requests or jobs.
        $records = app(BankDisplayReadScope::class)->remember('latest-audit-records:'.$action, fn () => collect());
        $missing = $ids->reject(fn ($id) => $records->has($id))->values();
        if ($missing->isNotEmpty()) {
            // Resolve the covering-index heads first, then read their exact unique
            // sequences as one range batch instead of random derived-table lookups.
            // Both statements belong to the same read view, including non-display callers.
            $loaded = DB::transaction(function () use ($action, $missing) {
                $sequences = app(AuditReadIndex::class)->prefer(DB::table('audit_events'), 'audit_entity_action_sequence')
                    ->selectRaw('entity_id,MAX(sequence) AS latest_sequence')->where('action', $action)
                    ->whereIn('entity_id', $missing)->groupBy('entity_id')->pluck('latest_sequence');

                return $sequences->isEmpty() ? collect() : DB::table('audit_events')
                    ->whereIn('sequence', $sequences)->get()->keyBy('entity_id');
            });
            foreach ($missing as $id) {
                $records->put($id, $loaded->get($id));
            }
        }

        return $records->only($ids->all())->filter(fn ($record) => $record !== null);
    }

    public function hash(array $value): string
    {
        $sort = function ($item) use (&$sort) {
            if (! is_array($item)) {
                return $item;
            }
            if (! array_is_list($item)) {
                ksort($item);
            }

            return array_map($sort, $item);
        };

        return hash('sha256', json_encode($sort($value), JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));
    }

    public function event(string $action, string $id, string $hash, ?object $record = null): AuditEvent
    {
        // Optional raw record comes from latestRecords in this same read transaction.
        // Authenticate every signature; this is batching, never a persisted trust cache.
        if ($record === null) {
            $scope = app(BankDisplayReadScope::class);
            $records = $scope->remember('latest-audit-records:'.$action, fn () => collect());
            if (! $records->has($id)) {
                $loaded = app(AuditReadIndex::class)->prefer(AuditEvent::query(), 'audit_entity_action_sequence')
                    ->where('action', $action)->where('entity_id', $id)->orderByDesc('sequence')->first();
                $records->put($id, $loaded ? (object) $loaded->getRawOriginal() : null);
            }
            $record = $records->get($id);
        }
        // Hydrate a fresh model each time so a caller cannot alter the memo.
        $event = $record ? (new AuditEvent)->newFromBuilder((array) $record) : null;
        if (! $event || $event->action !== $action || $event->entity_id !== $id
            || ! hash_equals($event->after_data['checksum'] ?? '', $hash)
            || ! app(AuditTrailService::class)->authenticateRecord($event->getRawOriginal())) {
            throw new DomainException('BANK_MATCH_EVIDENCE_INTEGRITY');
        }

        return $event;
    }
}
