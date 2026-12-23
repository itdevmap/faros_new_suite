<?php

namespace App\Support;

use App\Models\SapDataSource;
use App\Models\SapSnapshot;
use App\Models\SapSnapshotRow;
use App\Models\User;
use App\Services\AccessControl;
use App\Services\Reconciliation\SnapshotEvidence;
use DomainException;
use Illuminate\Contracts\Encryption\DecryptException;

/** Account names for display, read from the selected local SAP publication. */
class GlAccountLabel
{
    public function label(?User $actor, mixed $code, ?int $sourceId = null, ?string $snapshotId = null): string
    {
        $code = trim((string) $code);
        if ($code === '') {
            return '—';
        }

        $name = $this->name($actor, $code, $sourceId, $snapshotId);

        return $code.' · '.($name ?? 'Nama akun belum tersedia');
    }

    public function name(?User $actor, string $code, ?int $sourceId = null, ?string $snapshotId = null): ?string
    {
        return $this->names($actor, [$code], $sourceId, $snapshotId)[$code] ?? null;
    }

    /** Authorize once and read only the distinct account codes needed by a visible table. */
    public function names(?User $actor, array $codes, ?int $sourceId = null, ?string $snapshotId = null): array
    {
        $names = array_fill_keys(array_values(array_unique(array_filter(array_map('strval', $codes), fn ($code) => trim($code) !== ''))), null);
        if (! $actor || $names === []) {
            return $names;
        }
        $source = $sourceId ? SapDataSource::find($sourceId) : null;
        if (! $source || ! $source->is_active || $source->environment !== config('faros.data_partition')) {
            return $names;
        }
        $access = app(AccessControl::class);
        $scopes = $access->companyScopes($actor, ['bank.match.view', 'ar.view', 'ap.view', 'reports.view']);
        $permitted = in_array($source->company_id, array_merge(...array_values($scopes)), true)
            || $access->allows($actor, 'admin.companies');
        if (! $permitted) {
            return $names;
        }

        $attributes = request()->attributes;
        $keys = [];
        foreach ($names as $code => $_) {
            $key = 'faros.gl-name.'.hash('sha256', json_encode([$actor->id,
                $source->only(['id', 'company_id', 'company_db', 'environment', 'version']), $snapshotId, (string) $code]));
            if ($attributes->has($key)) {
                $names[$code] = $attributes->get($key);
            } else {
                $keys[$code] = $key;
            }
        }
        if ($keys === []) {
            return $names;
        }

        try {
            $publicationKey = 'faros.gl-publication.'.hash('sha256', json_encode([
                $source->only(['id', 'company_id', 'company_db', 'environment', 'version']), $snapshotId,
            ]));
            if (! $attributes->has($publicationKey)) {
                $snapshots = SapSnapshot::where('sap_data_source_id', $source->id)->where('company_id', $source->company_id)
                    ->where('company_db', $source->company_db)->where('environment', $source->environment);
                $snapshot = $snapshotId ? $snapshots->find($snapshotId)
                    : $snapshots->withRequiredObjects(['ChartOfAccounts'])->inPublicationOrder()->first();
                if ($snapshot) {
                    app(SnapshotEvidence::class)->publishedContext($snapshot->id, ['ChartOfAccounts'], $snapshot->period_end);
                }
                $attributes->set($publicationKey, $snapshot?->id);
            }
            $publication = $attributes->get($publicationKey);
            if ($publication) {
                $rows = SapSnapshotRow::where('sap_snapshot_id', $publication)->where('sap_data_source_id', $source->id)
                    ->where('company_id', $source->company_id)->where('company_db', $source->company_db)
                    ->where('environment', $source->environment)->where('object_type', 'ChartOfAccounts')
                    ->whereIn('source_key', array_keys($keys))->get()->groupBy('source_key');
                foreach ($rows as $code => $matches) {
                    if ($matches->count() !== 1) {
                        continue;
                    }
                    try {
                        $row = $matches->first();
                        $payload = $row->payload;
                        $candidate = $payload['Name'] ?? $payload['AccountName'] ?? null;
                        if ((string) ($payload['Code'] ?? '') === (string) $code && is_string($candidate)
                            && hash_equals($row->version_hash, hash('sha256', json_encode($payload, JSON_THROW_ON_ERROR)))) {
                            $names[$code] = trim($candidate) ?: null;
                        }
                    } catch (DecryptException|\JsonException) {
                        // A damaged account row cannot supply a display name.
                    }
                }
            }
        } catch (DomainException|DecryptException|\JsonException) {
            // Unavailable publication: leave names unknown instead of guessing.
        }
        foreach ($keys as $code => $key) {
            $attributes->set($key, $names[$code]);
        }

        return $names;
    }
}
