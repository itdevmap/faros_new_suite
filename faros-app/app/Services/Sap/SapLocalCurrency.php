<?php

namespace App\Services\Sap;

use App\Models\AuditEvent;
use App\Models\SapDataSource;
use App\Services\AuditTrailService;
use DomainException;

/** Resolves SAP company metadata once per request or queue job. */
final class SapLocalCurrency
{
    private array $verified = [];

    private array $sources = [];

    public function resolve(object|int|null $source): ?string
    {
        if (is_int($source)) {
            if (! array_key_exists($source, $this->sources)) {
                $this->sources[$source] = SapDataSource::find($source);
            }

            $source = $this->sources[$source];
        }

        if ($source === null) {
            return null;
        }

        return ($source instanceof SapDataSource ? $this->verified($source) : null)
            ?? $this->valid(config('sap.local_currencies.'.$source->id));
    }

    public function required(SapDataSource $source): string
    {
        return $this->resolve($source) ?? throw new DomainException('SAP_LOCAL_CURRENCY_REQUIRED');
    }

    public function verified(SapDataSource $source): ?string
    {
        $key = $source->id.':'.$source->version;
        if (array_key_exists($key, $this->verified)) {
            return $this->verified[$key];
        }

        $event = AuditEvent::where('module', 'sap')->where('action', 'source.local_currency_read')
            ->where('entity_type', 'sap_data_source')->where('entity_id', (string) $source->id)
            ->where('company_id', $source->company_id)->orderByDesc('sequence')->first();
        if (! $event || ($event->after_data['version'] ?? null) !== $source->version) {
            return $this->verified[$key] = null;
        }

        $currency = $this->valid($event->after_data['label'] ?? null);
        if ($currency === null || ! app(AuditTrailService::class)->authenticate($event->id)) {
            throw new DomainException('SAP_LOCAL_CURRENCY_EVIDENCE_INVALID');
        }

        return $this->verified[$key] = $currency;
    }

    public function forget(SapDataSource $source): void
    {
        unset($this->verified[$source->id.':'.$source->version], $this->sources[$source->id]);
    }

    private function valid(mixed $value): ?string
    {
        return is_string($value) && preg_match('/^[A-Z]{3}$/D', $value) ? $value : null;
    }
}
