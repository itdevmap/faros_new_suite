<?php

namespace App\Services\Reconciliation;

use App\Models\BankAccount;
use App\Models\User;
use App\Services\AccessControl;
use App\Services\EvidencePayloadStore;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;

/** Bounded, read-only presentation cache. The matching and approval paths never use it. */
class BankDisplayResultCache
{
    private const RETENTION = 86400;

    private const MAX_BYTES = 4 * 1024 * 1024;

    private const MAX_PACKED_BYTES = 512 * 1024;

    public function identity(string $view, User $actor, BankAccount $account, array $context, array $filters): array
    {
        $access = app(AccessControl::class);
        $access->authorize($actor, 'bank.match.view', $account->company_id);
        $hash = app(MatchingEvidence::class);
        $snapshot = $context['snapshot'];
        $key = 'faros:bank:display-result:'.$hash->hash([
            'display-v1', $view, app()->environment(), config('database.connections.mysql.host'),
            config('database.connections.mysql.port'), config('database.connections.mysql.database'),
            $actor->id, $account->only(['id', 'company_id', 'sap_data_source_id', 'environment', 'currency_code', 'gl_account', 'version']),
            $snapshot->getAttributes(), $context['source']->version, $context['run']->getAttributes(), $filters,
            $view === 'findings' ? [
                $access->allows($actor, 'ar.view', $account->company_id),
                $access->allows($actor, 'ap.view', $account->company_id),
            ] : [],
        ]);

        // Application writes publish signed events when their financial state changes.
        // View, queue heartbeat and display-preparation events never invalidate a result.
        $prefixes = ['matching.', 'recon.', 'statement.', 'bank.gl_opening_', 'sync.'];
        if ($view === 'findings') {
            array_push($prefixes, 'ar.analysis_', 'ap.analysis_');
        }
        // A reverse sequence scan reads the full audit history if no recent
        // matching action exists. Aggregate the covering company/action index.
        $ledgerQuery = DB::table('audit_events')->where('company_id', $account->company_id)
            ->whereNotIn('action', ['matching.workspace_viewed', 'statement.viewed', 'statement.page_viewed'])
            ->where(function ($query) use ($prefixes) {
                foreach ($prefixes as $prefix) {
                    $query->orWhere('action', 'like', $prefix.'%');
                }
            });
        $ledger = app(\App\Services\AuditReadIndex::class)->prefer($ledgerQuery, 'audit_company_action_sequence')->max('sequence');
        $rows = app(EvidencePayloadStore::class)->schemaReady()
            ? DB::table('evidence_read_generations')->where('sap_data_source_id', $account->sap_data_source_id)
                ->whereIn('module', $view === 'findings' ? ['sap', 'ar', 'ap'] : ['sap'])->max('id')
            : app(BankDisplayReadScope::class)->fingerprint($snapshot->id);

        return [$key, $hash->hash([$ledger, $rows])];
    }

    public function read(array $identity): ?array
    {
        [$key, $version] = $identity;
        $encrypted = Cache::store('file')->get($key);
        if (! is_string($encrypted) || strlen($encrypted) > 2 * self::MAX_PACKED_BYTES) {
            return null;
        }

        try {
            $json = @gzdecode(Crypt::decryptString($encrypted), self::MAX_BYTES);
            $payload = $json === false ? null : json_decode($json, true, flags: JSON_THROW_ON_ERROR);

            return ($payload['key'] ?? null) === $key && ($payload['version'] ?? null) === $version
                && is_array($payload['data'] ?? null) ? $payload['data'] : null;
        } catch (DecryptException|\JsonException) {
            return null;
        }
    }

    public function put(array $identity, array $data): void
    {
        [$key, $version] = $identity;
        $json = json_encode(compact('key', 'version', 'data'), JSON_THROW_ON_ERROR);
        if (strlen($json) > self::MAX_BYTES) {
            return;
        }
        $packed = gzencode($json, 6);
        if ($packed !== false && strlen($packed) <= self::MAX_PACKED_BYTES) {
            Cache::store('file')->put($key, Crypt::encryptString($packed), self::RETENTION);
        }
    }
}
