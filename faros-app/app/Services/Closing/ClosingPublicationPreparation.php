<?php

namespace App\Services\Closing;

use App\Models\{SapDataSource, SapSnapshot, User};
use App\Services\Reconciliation\BankDisplayReadScope;
use DomainException;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Support\Facades\{Cache, Crypt};

/** Advisory scheduling only. Final reports MUST still authenticate every publication. */
class ClosingPublicationPreparation
{
    public function task(SapSnapshot $snapshot, SapDataSource $source, string $cutoff, bool $ledger): array
    {
        $identity = $source->only(['id', 'company_id', 'version', 'environment', 'company_db', 'is_active']);
        $rule = $ledger ? app(BankDisplayReadScope::class)->remember('closing-preparation-rule:'.hash('sha256', json_encode($identity, JSON_THROW_ON_ERROR)), fn () => app(ClosingJournalBalancePolicy::class)->forSource($source)) : [];
        $parts = [$snapshot->getAttributes(), $identity, $cutoff, $ledger, $rule, app()->environment(),
            config('database.connections.mysql.host'), config('database.connections.mysql.port'), config('database.connections.mysql.database'),
            hash('sha256', json_encode([config('app.key'), config('app.previous_keys')], JSON_THROW_ON_ERROR))];
        $parts[] = app(BankDisplayReadScope::class)->remember('closing-preparation-code', fn () => array_map(fn ($path) => hash_file('sha256', $path),
            [__FILE__, __DIR__.'/ClosingPublicationIntegrity.php', __DIR__.'/ClosingPayloadSizes.php', __DIR__.'/ClosingLedgerHistory.php', __DIR__.'/ClosingSource.php', __DIR__.'/ClosingJournalValidation.php', __DIR__.'/ClosingJournalBalancePolicy.php', __DIR__.'/ClosingDecimal.php', app_path('Services/Reconciliation/SnapshotEvidence.php')]));

        return ['snapshot_id' => $snapshot->id, 'source' => $identity, 'cutoff' => $cutoff, 'ledger' => $ledger, 'key' => 'faros:closing:publication-preparation:'.hash('sha256', json_encode($parts, JSON_THROW_ON_ERROR))];
    }

    public function state(array $task): array
    {
        $raw = Cache::store('file')->get($task['key']);
        if (is_string($raw)) {
            try {
                $value = json_decode(Crypt::decryptString($raw), true, flags: JSON_THROW_ON_ERROR);
                if (($value['key'] ?? null) === $task['key'] && in_array($value['status'] ?? null, ['READY', 'FAILED'], true)) { return $value; }
            } catch (DecryptException|\JsonException) { /* Rebuild through the original reader. */ }
        }

        return ['status' => 'MISSING'];
    }

    public function prepare(User $actor, string $tab, bool $detail, array $task): void
    {
        $source = SapDataSource::findOrFail($task['source']['id']);
        app(ClosingAccess::class)->authorize($actor, $tab, [$source->company_id], $detail);
        if ($source->only(array_keys($task['source'])) !== $task['source'] || !$source->is_active) { throw new DomainException('CLOSING_SOURCE_CHANGED'); }
        $snapshot = SapSnapshot::withClosingPublications()->findOrFail($task['snapshot_id']);
        $fresh = $this->task($snapshot, $source, $task['cutoff'], $task['ledger']);
        if (!hash_equals($task['key'], $fresh['key'])) { throw new DomainException('CLOSING_SOURCE_PREPARATION_SUPERSEDED'); }
        if ($this->state($task)['status'] === 'READY') { return; }
        $lock = new ClosingWorkLock;
        if (!$lock->acquire($task['key'].':build')) { return; }
        try {
            app(BankDisplayReadScope::class)->run(function () use ($snapshot, $source, $task): void {
                $proof = app(ClosingPublicationIntegrity::class)->read($snapshot, $task['cutoff']);
                if (($proof['coverage']['journal_collection_checked'] ?? false) !== true || !array_key_exists('first_journal_date', $proof['coverage'])) { throw new DomainException('JOURNAL_COVERAGE_UNPROVEN'); }
                if ($task['ledger']) { app(ClosingLedgerHistory::class)->afterIntegrity($snapshot, $source, app(ClosingJournalBalancePolicy::class)->forSource($source)); }
            });
            // Shorter than the underlying 24h caches. This marker contains no
            // amounts/proof; tampering with it cannot skip final authentication.
            $this->put($task, ['status' => 'READY'], 14400);
            if ($task['ledger']) { $this->put($this->task($snapshot, $source, $task['cutoff'], false), ['status' => 'READY'], 14400); }
        } catch (DomainException $e) {
            if ($e->getMessage() === 'QUEUE_LEASE_LOST') { throw $e; }
            $code = preg_match('/^[A-Z0-9_]{1,80}$/D', $e->getMessage()) ? $e->getMessage() : 'CLOSING_SOURCE_PREPARATION_FAILED';
            $this->put($task, ['status' => 'FAILED', 'code' => $code], 60);
        } finally { $lock->release(); }
    }

    private function put(array $task, array $state, int $seconds): void
    {
        Cache::store('file')->put($task['key'], Crypt::encryptString(json_encode(['key' => $task['key']] + $state, JSON_THROW_ON_ERROR)), $seconds);
    }
}
