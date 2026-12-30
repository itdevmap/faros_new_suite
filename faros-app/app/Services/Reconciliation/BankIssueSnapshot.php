<?php

namespace App\Services\Reconciliation;

use App\Models\BankAccount;
use App\Models\SapSnapshot;
use App\Services\EvidencePayloadStore;
use DomainException;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use JsonException;
use ReflectionClass;

/** A verified publication can be reused across dates for the same mapped account. */
class BankIssueSnapshot
{
    private const MAX_PROJECTION_BYTES = 8 * 1024 * 1024;

    public function storageGeneration(int $sourceId): ?int
    {
        if (! app(EvidencePayloadStore::class)->schemaReady()) {
            return null;
        }

        // The storage migrations guard immutable payloads and record every row
        // insert and approved storage transition, including same-hash changes.
        return (int) DB::table('evidence_read_generations')->where('sap_data_source_id', $sourceId)->where('module', 'sap')->max('id');
    }

    public function forAllocation(BankAccount $account, SapSnapshot $snapshot, string $cutoff, bool $defer = true): array
    {
        if ($this->storageGeneration($snapshot->sap_data_source_id) === null) {
            return app(SnapshotEvidence::class)->readBank($snapshot->id, $account->id, $cutoff);
        }
        try {
            return $this->read($account, $snapshot, $cutoff, defer: $defer);
        } catch (DomainException $error) {
            if ($error->getMessage() === BankDocumentIssues::EVIDENCE_PENDING) {
                throw new DomainException('BANK_ALLOCATION_EVIDENCE_PENDING');
            }
            throw $error;
        }
    }

    public function read(BankAccount $account, SapSnapshot $snapshot, string $cutoff, bool $defer = false, bool $current = true): array
    {
        $reader = app(SnapshotEvidence::class);
        $objects = ['JournalEntries', 'ChartOfAccounts'];
        $context = $current
            ? $reader->publishedContext($snapshot->id, $objects, $cutoff)
            : $reader->historicalContext($snapshot->id, $objects, $cutoff);
        $mapped = app(BankReconciliation::class)->account($account->id, $context);
        $hash = app(MatchingEvidence::class);
        $publication = $hash->hash([
            'runtime' => [app()->environment(), config('database.connections.mysql.host'), config('database.connections.mysql.port'), config('database.connections.mysql.database')],
            'account' => $mapped->only(['id', 'company_id', 'sap_data_source_id', 'environment', 'currency_code', 'gl_account', 'version']),
            'snapshot' => $context['snapshot']->getAttributes(),
            'source_version' => $context['source']->version,
            'run' => $context['run']->getAttributes(),
            'code' => array_map(
                fn ($class) => hash_file('sha256', (new ReflectionClass($class))->getFileName()),
                [self::class, SnapshotEvidence::class, SnapshotPayloadBudget::class, BankFinancialProjection::class, FinancialEvidenceProjection::class],
            ),
        ]);
        $cache = Cache::store('file');
        $key = 'faros:bank:issue-snapshot:'.$publication;
        $encrypted = $cache->get($key);
        if ($defer && ! is_string($encrypted)) {
            // The worker owns the first scan of a publication that has no projection.
            throw new DomainException(BankDocumentIssues::EVIDENCE_PENDING);
        }
        // A cached projection is usable only while it covers the same ordered source rows.
        $scope = $hash->hash([
            'publication' => $publication,
            'rows' => app(BankDisplayReadScope::class)->fingerprint($snapshot->id),
            'storage_generation' => $this->storageGeneration($mapped->sap_data_source_id),
        ]);
        if (is_string($encrypted)) {
            try {
                $packed = base64_decode(Crypt::decryptString($encrypted), true);
                $json = $packed === false ? false : @gzdecode($packed, self::MAX_PROJECTION_BYTES);
                $payload = $json === false ? null : json_decode($json, true, flags: JSON_THROW_ON_ERROR);
                if (($payload['scope'] ?? null) === $scope && is_array($payload['objects'] ?? null)) {
                    $retainedBytes = $payload['retained_bytes'] ?? null;
                    if (is_int($retainedBytes) && $retainedBytes >= 0) {
                        if ($retainedBytes > (int) config('sap.snapshot_financial_max_bytes', 16 * 1024 * 1024)) {
                            throw new DomainException('RECON_SNAPSHOT_MEMORY_BUDGET');
                        }

                        return $context + ['objects' => $payload['objects']];
                    }
                }
                if ($defer && ($payload['scope'] ?? null) === $scope && ($payload['oversize'] ?? false) === true) {
                    throw new DomainException('RECON_SNAPSHOT_MEMORY_BUDGET');
                }
            } catch (DecryptException|JsonException) {
                // Rebuild unreadable cache entries from the authenticated publication.
            }
        }
        if ($defer) {
            throw new DomainException(BankDocumentIssues::EVIDENCE_PENDING);
        }

        $verified = $reader->readBank($snapshot->id, $mapped->id, $cutoff, current: $current);
        $json = json_encode([
            'scope' => $scope,
            'objects' => $verified['objects'],
            'retained_bytes' => $verified['bank_projection']['retained_bytes'],
        ], JSON_THROW_ON_ERROR);
        $oversize = strlen($json) > self::MAX_PROJECTION_BYTES;
        if ($oversize) {
            $json = json_encode(['scope' => $scope, 'oversize' => true], JSON_THROW_ON_ERROR);
        }
        $packed = gzencode($json, 6);
        if ($packed === false) {
            throw new DomainException('BANK_ISSUE_PREPARATION_FAILED');
        }
        $cache->put($key, Crypt::encryptString(base64_encode($packed)), $oversize ? 900 : 86400);

        return $verified;
    }
}
