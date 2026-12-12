<?php

namespace App\Services\Reconciliation;

use App\Services\Sap\SapLocalCurrency;
use App\Models\BankAccount;
use App\Models\SapSnapshotRow;
use App\Models\User;
use App\Services\AccessControl;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;

/** Immutable display evidence only. Draft/approval capacity never comes from this cache. */
class BankWorkspaceProjection
{
    private const MAX_AGE = 900;

    public function read(User $actor, int $accountId, string $snapshotId, string $cutoff, bool $dailyOnly = false, bool $deferBuild = false): array
    {
        $account = BankAccount::whereKey($accountId)->where('is_active', true)->firstOrFail();
        app(AccessControl::class)->authorize($actor, 'bank.match.view', $account->company_id);
        $reader = app(SnapshotEvidence::class);
        $context = $reader->publishedContext($snapshotId, ['JournalEntries', 'ChartOfAccounts'], $cutoff);
        app(BankReconciliation::class)->account($accountId, $context);
        // Snapshot rows cannot be updated/deleted by the runtime (database triggers).
        // Also bind every immutable row identity/version/namespace: an extra row must force a full rebuild.
        $rowHash = hash_init('sha256');
        foreach (SapSnapshotRow::where('sap_snapshot_id', $snapshotId)->orderBy('id')->select(['id', 'object_type', 'company_id', 'sap_data_source_id', 'environment', 'company_db', 'version_hash'])->toBase()->cursor() as $row) {
            hash_update($rowHash, json_encode((array) $row, JSON_THROW_ON_ERROR));
        }
        $scope = app(MatchingEvidence::class)->hash([
            'schema' => 'bank-workspace-projection-v2-documents',
            'runtime' => [app()->environment(), config('database.connections.mysql.host'), config('database.connections.mysql.port'), config('database.connections.mysql.database')],
            'account' => $account->only(['id', 'company_id', 'sap_data_source_id', 'environment', 'currency_code', 'gl_account', 'version']),
            'snapshot' => $context['snapshot']->getAttributes(), 'run' => $context['run']->getAttributes(),
            'source_version' => $context['source']->version, 'cutoff' => $cutoff,
            'rows' => hash_final($rowHash), 'local_currency' => app(SapLocalCurrency::class)->resolve($context['source']),
            'code' => array_map(fn ($class) => hash_file('sha256', (new \ReflectionClass($class))->getFileName()), [self::class, SnapshotEvidence::class, FinancialEvidenceProjection::class, BankReconciliation::class, BankAllocationDocuments::class]),
        ]);
        $cache = Cache::store('file');
        $key = 'faros:bank:workspace:'.$scope;
        $payload = $this->cached($dailyOnly ? $key.':daily' : $key, $scope);
        if (! $payload) {
            if ($deferBuild) {
                if ($dailyOnly && ($full = $this->cached($key, $scope))) {
                    $payload = $this->daily($full);
                    $cache->put($key.':daily', Crypt::encryptString(json_encode($payload, JSON_THROW_ON_ERROR)), self::MAX_AGE);
                } else {
                    if (config('queue.default') === 'sync') { throw new \DomainException('BANK_PROJECTION_WORKER_REQUIRED'); }
                    \App\Jobs\WarmBankWorkspaceProjection::dispatch($actor->id, $accountId, $snapshotId, $cutoff)->onQueue(config('v2.batch_queue', 'reconciliation_batches'))->afterCommit();
                    throw new \DomainException('BANK_PROJECTION_PENDING');
                }
            }
        }
        if (! $payload) {
            $payload = $cache->lock($key.':build', 90)->block(30, function () use ($key, $scope, $snapshotId, $cutoff, $account, $cache, $dailyOnly) {
                if ($old = $this->cached($dailyOnly ? $key.':daily' : $key, $scope)) { return $old; }
                if ($dailyOnly && ($full = $this->cached($key, $scope))) {
                    $daily = $this->daily($full);
                    $cache->put($key.':daily', Crypt::encryptString(json_encode($daily, JSON_THROW_ON_ERROR)), self::MAX_AGE);
                    return $daily;
                }
                $evidence = app(SnapshotEvidence::class)->readFinancial($snapshotId, ['JournalEntries', 'ChartOfAccounts'], $cutoff);
                $engine = app(BankReconciliation::class);
                $engine->account($account->id, $evidence);
                $lines = $engine->lines($evidence, $account, $cutoff);
                $payload = ['scope' => $scope, 'verified_at' => time(), 'projection_kind' => 'full',
                    'lines' => $lines,
                    'documents' => app(BankAllocationDocuments::class)->index($evidence, $account, $lines, $cutoff),
                    'payments' => array_merge($evidence['objects']['IncomingPayments'] ?? [], $evidence['objects']['VendorPayments'] ?? [])];
                $json = json_encode($payload, JSON_THROW_ON_ERROR);
                if (strlen($json) <= 8 * 1024 * 1024) {
                    $cache->put($key, Crypt::encryptString($json), self::MAX_AGE);
                }
                $daily = $this->daily($payload);
                $dailyJson = json_encode($daily, JSON_THROW_ON_ERROR);
                if (strlen($dailyJson) <= 8 * 1024 * 1024) { $cache->put($key.':daily', Crypt::encryptString($dailyJson), self::MAX_AGE); }
                return $dailyOnly ? $daily : $payload;
            });
        }

        return ['evidence' => $context, 'lines' => $payload['lines'], 'payments' => $payload['payments'], 'documents' => $payload['documents']];
    }

    /** Exact signed daily movements only; no payment/partner/document metadata in this sibling cache. */
    private function daily(array $full): array
    {
        $lines = [];
        foreach ($full['lines'] as $line) {
            $date = $line['date'];
            $lines[$date] ??= ['date' => $date, 'signed' => '0.0000'];
            $lines[$date]['signed'] = \App\Support\Decimal::add($lines[$date]['signed'], $line['signed']);
        }
        ksort($lines);
        return ['scope' => $full['scope'], 'verified_at' => $full['verified_at'], 'projection_kind' => 'daily', 'lines' => $lines, 'payments' => [], 'documents' => []];
    }

    private function cached(string $key, string $scope): ?array
    {
        $value = Cache::store('file')->get($key);
        if (! is_string($value)) { return null; }
        try {
            $payload = json_decode(Crypt::decryptString($value), true, 512, JSON_THROW_ON_ERROR);
            if (! is_array($payload) || ($payload['scope'] ?? null) !== $scope || ($payload['projection_kind'] ?? null) !== (str_ends_with($key, ':daily') ? 'daily' : 'full') || ! is_int($payload['verified_at'] ?? null) || $payload['verified_at'] > time() || time() - $payload['verified_at'] >= self::MAX_AGE || ! is_array($payload['lines'] ?? null) || ! is_array($payload['payments'] ?? null)) { return null; }
            return $payload;
        } catch (DecryptException|\JsonException $e) {
            return null;
        }
    }
}
