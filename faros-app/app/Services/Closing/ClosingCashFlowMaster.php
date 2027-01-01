<?php

namespace App\Services\Closing;

use App\Models\AuditEvent;
use App\Models\SapCashFlowMaster;
use App\Models\SapDataSource;
use App\Models\SapSnapshot;
use App\Models\SapSyncRun;
use App\Models\User;
use App\Services\AccessControl;
use App\Services\AuditTrailService;
use App\Services\Reconciliation\BankDisplayReadScope;
use App\Services\Reconciliation\SnapshotEvidence;
use App\Services\Sap\SapClient;
use App\Services\Sap\SapPolicy;
use DomainException;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class ClosingCashFlowMaster
{
    private const EVENT = 'source.cash_flow_master_saved';

    public function stored(SapDataSource $source): ?array
    {
        if (! $source->is_active) {
            return null;
        }

        return app(BankDisplayReadScope::class)->remember('sap-cash-flow-master:'.$source->id.':'.$source->version, fn () => $this->read($source));
    }

    public function groupsFromFacts(array $facts): array
    {
        $read = $facts['reads']['U_GROUP_CASHFLOW'] ?? null;

        return ($read['status'] ?? null) === 'SOURCE DATA VERIFIED' && is_array($read['body']['value'] ?? null)
            ? $read['body']['value'] : [];
    }

    /** Return true only when a new set of master data was saved. */
    public function sync(User $actor, SapDataSource $source, bool $refresh): bool
    {
        $access = app(AccessControl::class);
        $access->authorize($actor, 'sap.view', $source->company_id);
        $access->authorize($actor, 'sap.sync.execute', $source->company_id);
        app(SapPolicy::class)->assertEnvironment($source->environment);
        if (! $source->is_active || ! $source->last_test_at) {
            throw new DomainException('SAP_CASH_FLOW_SOURCE_NOT_READY');
        }
        if (! Schema::hasTable('sap_cash_flow_masters')) {
            throw new DomainException('SAP_CASH_FLOW_STORAGE_UNAVAILABLE');
        }

        $lock = new ClosingWorkLock;
        if (! $lock->acquire('sap:cash-flow-master:'.$source->id)) {
            throw new DomainException('SAP_CASH_FLOW_MASTER_BUSY');
        }
        try {
            if (! $refresh && $this->read($source) !== null) {
                return false;
            }
            $groups = $refresh ? [] : $this->groupsFromFacts(app(ClosingFactStore::class)->current($source)?->facts ?? []);
            $accounts = $refresh ? null : $this->localAccounts($source);
            if ($groups === [] || $accounts === null) {
                [$groups, $accounts] = app(SapClient::class)->lookupSession($source, hrtime(true) + 25_000_000_000,
                    function (SapClient $client) use ($source, $groups, $accounts) {
                        $api = app(ClosingReadApi::class);
                        $groupField = config('closing.automatic_cash_flow.group_field');

                        return [
                            $groups ?: $api->collection($client, $source, 'U_GROUP_CASHFLOW', ['$orderby' => 'Code asc'], 'Code'),
                            $accounts ?? $this->accounts($api->collection($client, $source, 'ChartOfAccounts', [
                                '$select' => 'Code,Name,CashAccount,'.$groupField, '$orderby' => 'Code asc',
                            ], 'Code')),
                        ];
                    });
            }
            if ($groups === []) {
                throw new DomainException('SAP_CASH_FLOW_MASTER_EMPTY');
            }
            if ($accounts === null) {
                throw new DomainException('SAP_CASH_FLOW_MASTER_INVALID');
            }
            $catalog = [];
            foreach ($groups as $item) {
                $code = $item['Code'] ?? null;
                if (! is_string($code) || $code === '' || isset($catalog[$code])) {
                    throw new DomainException('SAP_CASH_FLOW_MASTER_INVALID');
                }
                $catalog[$code] = array_intersect_key($item, array_flip(['Code', 'Name', 'U_AA_CF_GROUP', 'U_AA_CF_POSITIF', 'U_AA_CF_NEGATIF']));
                if (array_filter($catalog[$code], fn ($value) => $value !== null && ! is_string($value))) {
                    throw new DomainException('SAP_CASH_FLOW_MASTER_INVALID');
                }
                ksort($catalog[$code]);
            }
            ksort($catalog, SORT_STRING);
            $payload = ['groups' => array_values($catalog), 'accounts' => $accounts];
            $encoded = json_encode($payload, JSON_THROW_ON_ERROR);
            if (strlen($encoded) > 1024 * 1024) {
                throw new DomainException('SAP_CASH_FLOW_MASTER_TOO_LARGE');
            }

            return $this->save($actor, $source, $payload, hash('sha256', $encoded));
        } finally {
            $lock->release();
        }
    }

    private function localAccounts(SapDataSource $source): ?array
    {
        $scope = ['sap_data_source_id' => $source->id] + $source->only(['company_id', 'environment', 'company_db']);
        $snapshot = SapSnapshot::withClosingPublications()->where($scope)->withRequiredObjects(['ChartOfAccounts'])
            ->whereIn('sap_sync_run_id', SapSyncRun::where($scope)->where('source_version', $source->version)->select('id'))
            ->withPublicationSequence()->orderByDesc('captured_at')->orderByDesc('publication_sequence')->first();
        if (! $snapshot) {
            return null;
        }
        app(SnapshotEvidence::class)->read($snapshot->id, ['ChartOfAccounts'], $snapshot->period_end,
            current: false, financial: true, retain: false, includeClosing: true);

        return $this->accounts(app(ClosingSource::class)->rows($snapshot, 'ChartOfAccounts'));
    }

    private function accounts(iterable $rows): ?array
    {
        $accounts = [];
        $hasCashFlag = false;
        $groupField = config('closing.automatic_cash_flow.group_field');
        foreach ($rows as $row) {
            $flag = $row['CashAccount'] ?? null;
            $hasCashFlag = $hasCashFlag || in_array($flag, ['tYES', 'tNO'], true);
            $group = $row[$groupField] ?? null;
            if ($flag !== 'tYES' && (! is_string($group) || $group === '')) {
                continue;
            }
            $code = $row['Code'] ?? null;
            if (! is_string($code) || $code === '' || isset($accounts[$code])) {
                throw new DomainException('SAP_CASH_FLOW_MASTER_INVALID');
            }
            $name = $row['Name'] ?? null;
            $accounts[$code] = ['code' => $code,
                'name' => is_string($name) ? preg_replace_callback('/\d(?:[. -]*\d){10,}/u', fn ($m) => '••••'.substr(preg_replace('/\D/', '', $m[0]), -4), $name) : null,
                'cash' => $flag === 'tYES', 'group' => is_string($group) && $group !== '' ? $group : null];
        }
        ksort($accounts, SORT_STRING);

        return $hasCashFlag ? array_values($accounts) : null;
    }

    private function save(User $actor, SapDataSource $source, array $payload, string $checksum): bool
    {
        return DB::transaction(function () use ($source, $actor, $payload, $checksum) {
            $access = app(AccessControl::class);
            $access->lockForMutation($actor, 'sap.sync.execute', $source->company_id);
            $access->authorize($actor, 'sap.view', $source->company_id);
            $fresh = SapDataSource::whereKey($source->id)->lockForUpdate()->firstOrFail();
            if ($this->identity($source) !== $this->identity($fresh) || ! $fresh->is_active) {
                throw new DomainException('SAP_CASH_FLOW_SOURCE_NOT_READY');
            }
            if (($this->read($fresh)['checksum'] ?? null) === $checksum) {
                return false;
            }

            $master = SapCashFlowMaster::find($fresh->id) ?? new SapCashFlowMaster(['sap_data_source_id' => $fresh->id]);
            $master->fill(['source_version' => $fresh->version, 'payload' => $payload, 'content_hash' => $checksum])->save();
            app(AuditTrailService::class)->append('sap', self::EVENT, 'sap_data_source', $source->id, $actor->id, $source->company_id,
                after: $this->identity($fresh) + ['checksum' => $checksum, 'counts' => ['groups' => count($payload['groups']), 'accounts' => count($payload['accounts'])]]);

            return true;
        }, 3);
    }

    private function read(SapDataSource $source): ?array
    {
        if (! Schema::hasTable('sap_cash_flow_masters')) {
            return null;
        }
        $master = SapCashFlowMaster::whereKey($source->id)->where('source_version', $source->version)->first();
        if (! $master) {
            return null;
        }
        $event = AuditEvent::where('action', self::EVENT)->where('entity_id', (string) $source->id)->orderByDesc('sequence')->first();
        try {
            $payload = $master->payload;
        } catch (DecryptException $exception) {
            throw new DomainException('SAP_CASH_FLOW_MASTER_INTEGRITY', previous: $exception);
        }
        $identity = $this->identity($source);
        if (! is_array($payload) || ! $event || $event->company_id !== $source->company_id
            || array_map(fn ($field) => $event->after_data[$field] ?? null, array_keys($identity)) !== array_values($identity)
            || ($event->after_data['checksum'] ?? null) !== $master->content_hash
            || ! hash_equals($master->content_hash, hash('sha256', json_encode($payload, JSON_THROW_ON_ERROR)))
            || ! app(AuditTrailService::class)->authenticate($event->id)) {
            throw new DomainException('SAP_CASH_FLOW_MASTER_INTEGRITY');
        }

        return $payload + ['checksum' => $master->content_hash, 'saved_at' => $event->occurred_at];
    }

    private function identity(SapDataSource $source): array
    {
        return ['source_id' => $source->id] + $source->only(['company_id', 'company_db', 'environment', 'version']);
    }
}
