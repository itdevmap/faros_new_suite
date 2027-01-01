<?php

namespace App\Services\Closing;

use App\Models\AuditEvent;
use App\Models\SapDataSource;
use App\Models\SapSnapshot;
use App\Models\User;
use App\Services\AccessControl;
use App\Services\AuditTrailService;
use DomainException;
use Illuminate\Support\Facades\DB;

class ClosingCashFlowAliases
{
    private const EVENT = 'closing.cash_flow_aliases_configured';

    public function forSource(SapDataSource $source): array
    {
        $identity = $this->identity($source);
        $event = AuditEvent::where('entity_type', 'sap_data_source')->where('entity_id', (string) $source->id)
            ->where('company_id', $source->company_id)->where('action', self::EVENT)->orderByDesc('sequence')->first();
        if (! $event || array_map(fn ($field) => $event->after_data[$field] ?? null, array_keys($identity)) !== array_values($identity)) {
            return [];
        }
        if (! is_array($event->after_data['entity_ids'] ?? null) || ! app(AuditTrailService::class)->authenticate($event->id)) {
            throw new DomainException('CLOSING_CASH_FLOW_ALIASES_UNVERIFIED');
        }

        return $event->after_data['entity_ids'];
    }

    public function configure(User $actor, SapDataSource $source, SapSnapshot $publication, array $aliases, array $familyAliases = []): void
    {
        $access = app(AccessControl::class);
        $access->authorize($actor, 'sap.connection.manage');
        app(ClosingAccess::class)->authorize($actor, 'cash-flow', [$source->company_id], true);
        if ($publication->sap_data_source_id !== $source->id || $publication->company_id !== $source->company_id
            || $publication->environment !== $source->environment || $publication->company_db !== $source->company_db) {
            throw new DomainException('CLOSING_CASH_FLOW_ALIAS_SOURCE_MISMATCH');
        }
        app(ClosingPublicationIntegrity::class)->read($publication, $publication->period_end);
        $profile = app(ClosingDefinition::class)->profile($source);
        [$accounts] = app(ClosingSource::class)->accounts($publication, $source, $profile);
        foreach ($familyAliases as $code => $reference) {
            $account = $accounts[$code] ?? null;
            if (! $account || ! is_string($reference) || array_key_exists($code, $aliases)) {
                throw new DomainException('CLOSING_CASH_FLOW_ALIAS_ACCOUNT_MISMATCH');
            }
            $aliases[$code] = ['reference' => $reference, 'name' => $account['name'], 'parent' => $account['parent'], 'type' => $account['type']];
        }
        ksort($aliases);
        $definition = app(ClosingCounterpartCashFlow::class)->resolve(array_replace($profile['cash_flow'], ['account_aliases' => $aliases]), $accounts);
        if ($aliases && array_diff_key($aliases, $definition['account_alias_groups'] ?? [])) {
            throw new DomainException('CLOSING_CASH_FLOW_ALIAS_ACCOUNT_MISMATCH');
        }

        DB::transaction(function () use ($actor, $access, $source, $publication, $aliases): void {
            $access->lockForMutation($actor, 'sap.connection.manage');
            app(ClosingAccess::class)->authorize($actor, 'cash-flow', [$source->company_id], true);
            $current = SapDataSource::whereKey($source->id)->lockForUpdate()->firstOrFail();
            if (! $current->is_active || $this->identity($current) !== $this->identity($source)) {
                throw new DomainException('CLOSING_SOURCE_CHANGED');
            }
            $previous = $this->forSource($current);
            if ($previous === $aliases) {
                return;
            }
            app(AuditTrailService::class)->append('closing', self::EVENT, 'sap_data_source', $source->id, $actor->id,
                $source->company_id, before: ['entity_ids' => $previous], after: $this->identity($current) + [
                    'entity_ids' => $aliases, 'checksum' => $publication->content_hash, 'reason_code' => 'EQUIVALENT_SOURCE_COA',
                ]);
        }, 3);
    }

    private function identity(SapDataSource $source): array
    {
        return ['source_id' => $source->id, 'version' => $source->version, 'environment' => $source->environment, 'company_db' => $source->company_db];
    }
}
