<?php

namespace App\Jobs;

use App\Models\AuditEvent;
use App\Services\AuditTrailService;
use DomainException;
use Illuminate\Contracts\Queue\{ShouldBeEncrypted, ShouldBeUnique, ShouldQueue};
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

/** Durable successful-read receipt, queued before the HTTP response. No amounts,
 * customer data or financial mutation. The original access already occurred;
 * later permission revocation must not suppress its audit trail.
 */
class RecordClosingReadAudit implements ShouldQueue, ShouldBeEncrypted, ShouldBeUnique
{
    use Queueable;

    public int $tries = 5;
    public int $timeout = 120;
    public int $uniqueFor = 3600;
    public array $backoff = [1, 5, 15, 30];

    public function __construct(public string $eventId, public string $requestId, public int $actorId, public string $action, public array $metadata) {}

    public function uniqueVia() { return Cache::store('file'); }
    public function uniqueId(): string { return $this->eventId; }

    public function handle(): void
    {
        if (! Str::isUuid($this->eventId) || ! Str::isUuid($this->requestId) || $this->actorId < 1
            || ! in_array($this->action, ['closing.viewed', 'closing.detail_viewed', 'closing.journal_viewed'], true)
            || array_diff(array_keys($this->metadata), ['environment', 'checksum', 'counts', 'description'])
            || ! preg_match('/^[a-f0-9]{64}$/D', $this->metadata['checksum'] ?? '')) { throw new DomainException('CLOSING_READ_AUDIT_INVALID'); }
        $lock = Cache::store('file')->lock('faros:closing:read-audit:'.$this->eventId, 180);
        if (! $lock->get()) { $this->release(5); return; }
        try { $this->record(); } finally { $lock->release(); }
    }

    private function record(): void
    {
        $audit = app(AuditTrailService::class);
        $existing = AuditEvent::where('entity_type', 'closing_read')->where('entity_id', $this->eventId)->first();
        if ($existing) {
            if ($existing->actor_id !== $this->actorId || $existing->action !== $this->action || $existing->request_id !== $this->requestId
                || $existing->after_data != $this->metadata || ! $audit->authenticate($existing->id)) { throw new DomainException('CLOSING_READ_AUDIT_CONFLICT'); }

            return;
        }
        $previous = request()->attributes->get('request_id');
        request()->attributes->set('request_id', $this->requestId);
        try {
            $audit->append('closing', $this->action, 'closing_read', $this->eventId, $this->actorId, after: $this->metadata);
        } finally {
            if ($previous === null) { request()->attributes->remove('request_id'); }
            else { request()->attributes->set('request_id', $previous); }
        }
    }
}
