<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use InvalidArgumentException;
use RuntimeException;

class AuditTrailService
{
    private const FIELDS = ['user_id', 'role_id', 'company_id', 'source_id', 'permission_codes', 'role_codes', 'can_view', 'can_approve', 'is_active', 'version', 'status', 'checksum', 'reason_code', 'counts', 'changed_fields', 'entity_ids', 'environment', 'company_db', 'label', 'description'];

    public function append(string $module, string $action, string $type, int|string|null $entityId = null, ?int $actorId = null, ?int $companyId = null, ?array $before = null, ?array $after = null): string
    {
        foreach ([$before, $after] as $payload) {
            if ($payload !== null && array_diff(array_keys($payload), self::FIELDS)) {
                throw new InvalidArgumentException('Audit metadata must use the sanitized allowlist.');
            }
        }

        return DB::transaction(function () use ($module, $action, $type, $entityId, $actorId, $companyId, $before, $after) {
            // Financial actions lock their actor/company before appending. Acquire the
            // insert's FK locks in that same order before the global audit stream;
            // otherwise a view audit can hold the stream while waiting on its actor.
            if ($actorId !== null) { DB::table('users')->where('id', $actorId)->sharedLock()->first(['id']); }
            if ($companyId !== null) { DB::table('companies')->where('id', $companyId)->sharedLock()->first(['id']); }
            $stream = DB::table('audit_streams')->where('id', 1)->lockForUpdate()->first();
            if (! $stream) {
                throw new RuntimeException('Audit stream unavailable; action refused.');
            }
            // Locking reads use the current committed head even inside an older outer read view.
            $latest = DB::table('audit_events')->orderByDesc('sequence')->lockForUpdate()->first();
            if (($latest === null && ($stream->sequence !== 0 || $stream->head_hash !== str_repeat('0', 64))) || ($latest !== null && ($latest->sequence !== $stream->sequence || $latest->event_hash !== $stream->head_hash))) {
                throw new RuntimeException('Audit stream head differs; action refused.');
            }
            if ($latest) {
                $check = (array) $latest;
                foreach (['before_data', 'after_data'] as $key) {
                    $check[$key] = $check[$key] === null ? null : json_decode($check[$key], true, flags: JSON_THROW_ON_ERROR);
                }
                if (! $this->validHash($check, $latest->event_hash)) {
                    throw new RuntimeException('Audit stream authentication failed; action refused.');
                }
            }
            $event = [
                'id' => (string) Str::uuid(), 'sequence' => $stream->sequence + 1,
                'request_id' => request()->attributes->get('request_id', (string) Str::uuid()),
                'actor_id' => $actorId, 'company_id' => $companyId, 'module' => $module, 'action' => $action,
                'entity_type' => $type, 'entity_id' => $entityId === null ? null : (string) $entityId,
                'before_data' => $before, 'after_data' => $after,
                'occurred_at' => now('UTC')->format('Y-m-d H:i:s.u'), 'prev_hash' => $stream->head_hash,
            ];
            $event['event_hash'] = $this->hash($event);
            $row = $event;
            foreach (['before_data', 'after_data'] as $key) {
                $row[$key] = $row[$key] === null ? null : json_encode($row[$key], JSON_THROW_ON_ERROR);
            }
            DB::table('audit_events')->insert($row);
            DB::table('audit_streams')->where('id', 1)->update(['sequence' => $event['sequence'], 'head_hash' => $event['event_hash']]);

            return $event['id'];
        }, 3);
    }

    /** Authenticate one immutable evidence event without rescanning the entire stream per row.
     * Financial approval still verifies the complete chain/head through verify(). */
    public function authenticate(string $id): bool
    {
        $row = DB::table('audit_events')->where('id', $id)->first();
        if (! $row) {
            return false;
        }
        return $this->authenticateRecord($row);
    }

    /** Authenticate a complete raw DB record already loaded in a bounded batch. No trust cache. */
    public function authenticateRecord(object|array $row): bool
    {
        $event = (array) $row;
        foreach (['before_data', 'after_data'] as $key) {
            $event[$key] = $event[$key] === null ? null : json_decode($event[$key], true, flags: JSON_THROW_ON_ERROR);
        }
        return $this->validHash($event, $event['event_hash']);
    }

    public function verify(): bool
    {
        return DB::transaction(function () {
            $stream = DB::table('audit_streams')->where('id', 1)->lockForUpdate()->first();
            if (! $stream) {
                return false;
            }
            $previous = str_repeat('0', 64);
            $sequence = 0;
            // The stream lock serializes append; current reads must agree with that locked head.
            // PDO buffers cursor results; bound each current-read page without skipping any event.
            foreach (DB::table('audit_events')->orderBy('sequence')->lockForUpdate()->lazyById(1000, 'sequence') as $row) {
                $event = (array) $row;
                foreach (['before_data', 'after_data'] as $key) {
                    $event[$key] = $event[$key] === null ? null : json_decode($event[$key], true, flags: JSON_THROW_ON_ERROR);
                }
                if ($event['sequence'] !== ++$sequence || $event['prev_hash'] !== $previous || ! $this->validHash($event, $event['event_hash'])) {
                    return false;
                }
                $previous = $event['event_hash'];
            }

            return $sequence === $stream->sequence && hash_equals($stream->head_hash, $previous);
        });
    }

    private function validHash(array $event, string $hash): bool
    {
        foreach (array_unique(array_merge([config('app.key')], config('app.previous_keys', []))) as $key) {
            if (hash_equals($hash, $this->hash($event, $key))) {
                return true;
            }
        }

        return false;
    }

    private function hash(array $event, ?string $key = null): string
    {
        unset($event['event_hash']);
        $sort = function (mixed $value) use (&$sort): mixed {
            if (! is_array($value)) {
                return $value;
            }
            if (! array_is_list($value)) {
                ksort($value);
            }

            return array_map($sort, $value);
        };

        return hash_hmac('sha256', json_encode($sort($event), JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE), $key ?? config('app.key'));
    }
}
