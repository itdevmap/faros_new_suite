<?php

namespace App\Services\Reconciliation;

use App\Models\{AuditEvent, BankMatchingRun, ReconciliationCase, User};
use App\Services\{AccessControl, AuditTrailService};
use DomainException;
use Illuminate\Support\Facades\DB;

/** Explicit, reversible user exception; never rewrites external reference evidence. */
class BankReferenceException
{
    private const ACTION = 'matching.reference_exception_configured';

    public function configure(User $actor, bool $enabled): array
    {
        app(AccessControl::class)->authorize($actor, 'admin.roles');
        if (! app()->environment(['local', 'testing'])) { throw new DomainException('BANK_REFERENCE_EXCEPTION_RUNTIME'); }
        return DB::transaction(function () use ($actor, $enabled) {
            app(AccessControl::class)->lockForMutation($actor, 'admin.roles');
            $previous = $this->current(true);
            $definition = ['schema' => 'bank-reference-exception-v1', 'scope' => 'all_companies_and_sources', 'enabled' => $enabled, 'configured_by' => $actor->id, 'version' => ($previous['definition']['version'] ?? 0) + 1, 'reason' => 'TEMPORARY_REFERENCE_SOCIALIZATION', 'expires_at' => null];
            $id = app(AuditTrailService::class)->append('bank', self::ACTION, 'bank_reference_exception', 'all_sources', $actor->id, after: ['description' => json_encode($definition, JSON_THROW_ON_ERROR), 'checksum' => app(MatchingEvidence::class)->hash($definition), 'version' => $definition['version'], 'is_active' => $enabled, 'reason_code' => $enabled ? 'USER_AUTHORIZED_TEMPORARY_REFERENCE_EXCEPTION' : 'STRICT_REFERENCE_RESTORED']);
            return ['event_id' => $id, 'definition' => $definition];
        }, 3);
    }

    public function current(bool $locking = false): ?array
    {
        if ($locking) {
            if (DB::transactionLevel() === 0) { throw new DomainException('BANK_MATCH_TRANSACTION_REQUIRED'); }
            // Serialize with policy revisions and use current reads, even in an older outer read view.
            DB::table('audit_streams')->where('id', 1)->lockForUpdate()->firstOrFail();
        }
        $query = AuditEvent::where('action', self::ACTION)->where('entity_type', 'bank_reference_exception')->where('entity_id', 'all_sources')->orderByDesc('sequence');
        $event = $locking ? $query->lockForUpdate()->first() : $query->first();
        if (! $event) { return null; }
        $bound = ['event_id' => $event->id, 'definition' => json_decode($event->after_data['description'] ?? '', true, flags: JSON_THROW_ON_ERROR)];
        $this->verify($bound, $locking);
        return $bound;
    }

    public function verify(?array $bound, bool $currentRead = false): void
    {
        if ($bound === null) { return; }
        $query = AuditEvent::whereKey($bound['event_id'] ?? '');
        // Immutable historical proofs need authentication, not an exclusive write lock.
        // Explicit current(true) still serializes financial checks with policy revisions.
        // A read-only workbench transaction must not contend with the audit writer.
        if ($currentRead && DB::transactionLevel() === 0) { throw new DomainException('BANK_MATCH_TRANSACTION_REQUIRED'); }
        $event = $currentRead ? $query->lockForUpdate()->first() : $query->first(); $p = $bound['definition'] ?? [];
        if (! $event || $event->action !== self::ACTION || $event->entity_type !== 'bank_reference_exception' || $event->entity_id !== 'all_sources' || ! app(AuditTrailService::class)->authenticateRecord($event->getRawOriginal()) || ($p['schema'] ?? null) !== 'bank-reference-exception-v1' || ($p['scope'] ?? null) !== 'all_companies_and_sources' || ! is_bool($p['enabled'] ?? null) || ($p['configured_by'] ?? null) !== $event->actor_id || ($p['reason'] ?? null) !== 'TEMPORARY_REFERENCE_SOCIALIZATION' || ! hash_equals($event->after_data['checksum'] ?? '', app(MatchingEvidence::class)->hash($p))) { throw new DomainException('BANK_REFERENCE_EXCEPTION_INTEGRITY'); }
    }

    public function assertCurrent(?array $bound): void
    {
        $this->verify($bound);
        $current = $this->current(true);
        if (! $this->same($bound,$current)) { throw new DomainException('BANK_REFERENCE_EXCEPTION_CHANGED'); }
    }

    public function same(?array $first, ?array $second): bool
    {
        if ($first === null || $second === null) { return $first === $second; }
        return hash_equals(app(MatchingEvidence::class)->hash($first),app(MatchingEvidence::class)->hash($second));
    }

    public function enabled(?array $bound): bool
    {
        return ($bound['definition']['enabled'] ?? false) === true;
    }

    public function linkCase(ReconciliationCase $case, BankMatchingRun $run, User $actor): void
    {
        $bound = $run->policy['reference_exception'] ?? null;
        if (! $this->enabled($bound)) { return; }
        app(AuditTrailService::class)->append('bank', 'matching.reference_exception_case', 'reconciliation_case', $case->id, $actor->id, $case->company_id, after: ['checksum' => $case->content_hash, 'entity_ids' => ['run' => $run->id, 'exception' => $bound['event_id']], 'reason_code' => 'TEMPORARY_REFERENCE_SOCIALIZATION']);
    }

    public function assertCase(ReconciliationCase $case): void
    {
        $proof = AuditEvent::where('action', 'matching.reference_exception_case')->where('entity_id', $case->id)->first();
        if (! $proof) { return; }
        $run = BankMatchingRun::findOrFail($proof->after_data['entity_ids']['run'] ?? '');
        app(SmartBankMatching::class)->runIntegrity($run);
        if (! app(AuditTrailService::class)->authenticate($proof->id) || $proof->company_id !== $case->company_id || ($proof->after_data['checksum'] ?? null) !== $case->content_hash || $run->company_id !== $case->company_id || $run->sap_data_source_id !== $case->sap_data_source_id || $run->sap_snapshot_id !== $case->sap_snapshot_id || ($proof->after_data['entity_ids']['exception'] ?? null) !== ($run->policy['reference_exception']['event_id'] ?? null)) { throw new DomainException('BANK_REFERENCE_EXCEPTION_INTEGRITY'); }
        $this->assertCurrent($run->policy['reference_exception'] ?? null);
    }
}
