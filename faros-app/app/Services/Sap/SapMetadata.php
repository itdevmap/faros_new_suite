<?php

namespace App\Services\Sap;

use App\Models\AuditEvent;
use App\Models\SapDataSource;
use App\Models\SapMetadataContract;
use App\Models\User;
use App\Services\AccessControl;
use App\Services\AuditTrailService;
use DomainException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class SapMetadata
{
    public function parse(#[\SensitiveParameter] string $xml): array
    {
        if (strlen($xml) > 20 * 1024 * 1024 || preg_match('/<!DOCTYPE|<!ENTITY/i', $xml)) {
            throw new DomainException('SAP_METADATA_UNSAFE');
        }
        $previous = libxml_use_internal_errors(true);
        try {
            $document = simplexml_load_string($xml, \SimpleXMLElement::class, LIBXML_NONET | LIBXML_COMPACT);
            if ($document === false) {
                throw new DomainException('SAP_METADATA_INVALID');
            }
            $types = [];
            foreach ($document->xpath('//*[local-name()="EntityType" or local-name()="ComplexType"]') as $type) {
                $namespace = (string) $type->xpath('..')[0]['Namespace'];
                $name = $namespace.'.'.(string) $type['Name'];
                $fields = [];
                foreach ($type->xpath('./*[local-name()="Property"]') as $property) {
                    $fields[(string) $property['Name']] = (string) $property['Type'];
                }
                $types[$name] = ['base' => (string) $type['BaseType'], 'properties' => $fields];
            }
            $resolve = function (string $type, array $seen = []) use (&$resolve, $types): array {
                if (isset($seen[$type]) || count($seen) > 12 || ! isset($types[$type])) {
                    throw new DomainException('SAP_METADATA_TYPE_UNPROVEN');
                }
                $seen[$type] = true;
                $definition = $types[$type];
                return $definition['base'] !== '' ? array_replace($resolve($definition['base'], $seen), $definition['properties']) : $definition['properties'];
            };
            $out = [];
            foreach ($document->xpath('//*[local-name()="EntitySet"]') as $set) {
                $name = (string) $set['Name'];
                if (! in_array($name, [...array_keys(config('sap.objects')), 'DownPayments', 'PurchaseDownPayments', 'Deposits'], true)) {
                    continue;
                }
                $fields = $resolve((string) $set['EntityType']);
                $children = [];
                foreach ($fields as $field => $type) {
                    if (preg_match('/^Collection\(([^)]+)\)$/D', $type, $m) && isset($types[$m[1]])) {
                        $children[$field] = $resolve($m[1]);
                    }
                }
                ksort($fields);
                ksort($children);
                $out[$name] = ['entity_type' => (string) $set['EntityType'], 'properties' => $fields, 'collections' => $children];
            }
            if (! isset($out['JournalEntries'], $out['ChartOfAccounts'])) {
                throw new DomainException('SAP_METADATA_REQUIRED_ENTITIES');
            }
            ksort($out);
            return $out;
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($previous);
        }
    }

    public function inspect(User $actor, int $sourceId): SapMetadataContract
    {
        app(AccessControl::class)->authorize($actor, 'sap.connection.manage');
        $source = SapDataSource::findOrFail($sourceId);
        $xml = app(SapClient::class)->session($source, fn (SapClient $client) => $client->send($source, 'GET', '$metadata')->body());
        $metadataHash = hash('sha256', $xml);
        $definitions = $this->parse($xml);
        unset($xml);
        $hash = hash('sha256', json_encode($definitions, JSON_THROW_ON_ERROR));
        return DB::transaction(function () use ($actor, $source, $definitions, $metadataHash, $hash) {
            app(AccessControl::class)->lockForMutation($actor, 'sap.connection.manage');
            $current = SapDataSource::whereKey($source->id)->lockForUpdate()->firstOrFail();
            app(SapPolicy::class)->assertEnvironment($current->environment);
            if (! $current->is_active || $current->version !== $source->version || $current->environment !== $source->environment || $current->company_id !== $source->company_id || $current->company_db !== $source->company_db) {
                throw new DomainException('SAP_METADATA_SOURCE_CHANGED');
            }
            if ($old = SapMetadataContract::where('sap_data_source_id', $source->id)->where('source_version', $source->version)->where('metadata_hash', $metadataHash)->first()) {
                $this->validate($old, $current);
                return $old;
            }
            $contract = SapMetadataContract::create(['id' => (string) Str::uuid(), 'sap_data_source_id' => $source->id, 'company_id' => $source->company_id, 'environment' => $source->environment, 'company_db' => $source->company_db, 'source_version' => $source->version, 'actor_id' => $actor->id, 'metadata_hash' => $metadataHash, 'content_hash' => $hash, 'definitions' => $definitions, 'verified_at' => now('UTC')]);
            app(AuditTrailService::class)->append('sap', 'source.metadata_verified', 'sap_metadata_contract', $contract->id, $actor->id, $source->company_id, after: ['checksum' => $hash, 'source_id' => $source->id, 'version' => $source->version, 'counts' => ['entities' => count($definitions)]]);
            return $contract;
        }, 3);
    }

    public function current(SapDataSource $source): ?SapMetadataContract
    {
        $contract = SapMetadataContract::where('sap_data_source_id', $source->id)->where('source_version', $source->version)->orderByDesc('verified_at')->first();
        if ($contract) {
            $this->validate($contract, $source);
        }
        return $contract;
    }

    private function validate(SapMetadataContract $contract, SapDataSource $source): void
    {
        $event = AuditEvent::where('action', 'source.metadata_verified')->where('entity_id', $contract->id)->first();
        if (! $source->is_active || $contract->company_id !== $source->company_id || $contract->environment !== $source->environment || $contract->company_db !== $source->company_db || $contract->source_version !== $source->version || ! hash_equals($contract->content_hash, hash('sha256', json_encode($contract->definitions, JSON_THROW_ON_ERROR))) || ! $event || ! app(AuditTrailService::class)->authenticate($event->id) || ($event->after_data['checksum'] ?? null) !== $contract->content_hash) {
            throw new DomainException('SAP_METADATA_INTEGRITY');
        }
    }
}
