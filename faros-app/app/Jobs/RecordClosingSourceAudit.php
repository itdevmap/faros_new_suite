<?php

namespace App\Jobs;

use App\Models\AuditEvent;
use App\Services\AuditTrailService;
use DomainException;
use Illuminate\Contracts\Queue\{ShouldBeEncrypted, ShouldBeUnique, ShouldQueue};
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

/** Durable successful Closing context-change receipt, queued before the HTTP response. No amounts,
 * customer data or financial mutation. The original access already occurred;
 * later permission revocation must not suppress its audit trail.
 */
class RecordClosingSourceAudit implements ShouldQueue, ShouldBeEncrypted, ShouldBeUnique
{
    use Queueable;

    public int $tries = 5;
    public int $timeout = 120;
    public int $uniqueFor = 3600;
    public array $backoff = [1, 5, 15, 30];

    public function __construct(public string $eventId, public string $requestId, public int $actorId, public string $action, public array $metadata, public ?int $companyId) {}

    public function uniqueVia() { return Cache::store('file'); }
    public function uniqueId(): string { return $this->eventId; }

    public function handle(): void
    {
        if (! Str::isUuid($this->eventId) || ! Str::isUuid($this->requestId) || $this->actorId < 1
            || $this->action !== 'source_context.changed'
            || ($this->companyId !== null && $this->companyId < 1)
            || ! in_array($this->metadata['environment'] ?? null, ['Testing', 'Production'], true)
            || ($this->metadata['status'] ?? null) !== 'operational'
            || ! array_key_exists('source_id', $this->metadata)
            || ($this->metadata['source_id'] !== null && (! is_int($this->metadata['source_id']) || $this->metadata['source_id'] < 1))
            || array_diff(array_keys($this->metadata), ['source_id', 'environment', 'status', 'checksum', 'description'])
            || ! preg_match('/^[a-f0-9]{64}$/D', $this->metadata['checksum'] ?? '')) { throw new DomainException('CLOSING_SOURCE_AUDIT_INVALID'); }
        $lock = Cache::store('file')->lock('faros:closing:source-audit:'.$this->eventId, 180);
        if (! $lock->get()) { $this->release(5); return; }
        try { $this->record(); } finally { $lock->release(); }
    }

    private function record(): void
    {
        $audit = app(AuditTrailService::class);
        $existing = AuditEvent::where('entity_type', 'workspace')->where('entity_id', $this->eventId)->first();
        if ($existing) {
            if ($existing->company_id !== $this->companyId || $existing->actor_id !== $this->actorId || $existing->action !== $this->action || $existing->request_id !== $this->requestId
                || $existing->after_data != $this->metadata || ! $audit->authenticate($existing->id)) { throw new DomainException('CLOSING_SOURCE_AUDIT_CONFLICT'); }

            return;
        }
        $previous = request()->attributes->get('request_id');
        request()->attributes->set('request_id', $this->requestId);
        try {
            $audit->append('workspace', $this->action, 'workspace', $this->eventId, $this->actorId, $this->companyId, after: $this->metadata);
        } finally {
            if ($previous === null) { request()->attributes->remove('request_id'); }
            else { request()->attributes->set('request_id', $previous); }
        }
    }
}
