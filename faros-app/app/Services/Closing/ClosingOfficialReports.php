<?php

namespace App\Services\Closing;

use App\Models\AuditEvent;
use App\Models\ClosingCompositeSnapshot;
use App\Models\SapDataSource;
use App\Models\SapSnapshot;
use App\Models\User;
use App\Services\AuditTrailService;
use App\Services\Closing\ClosingDecimal as D;
use DomainException;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/** Background collection of separately reviewed official report queries already present in SAP. */
class ClosingOfficialReports
{
    public function context(SapDataSource $source, string $start, string $end, string $type, array $contract): array
    {
        if (! $source->is_active) {
            throw new DomainException('CLOSING_SOURCE_CHANGED');
        }
        $s = app(ClosingComposite::class)->select($source, $start, $end) ?? SapSnapshot::where('sap_data_source_id', $source->id)
            ->where('company_id', $source->company_id)->where('environment', $source->environment)->where('company_db', $source->company_db)
            ->where('period_start', '<=', $start)->where('period_end', '>=', $end)->orderByDesc('captured_at')->first();
        if (! $s) {
            throw new DomainException('PERIOD_COVERAGE_MISSING');
        }
        $publications = $s instanceof ClosingCompositeSnapshot ? [...array_map(fn ($v) => $v['snapshot'], $s->segments), $s->master] : [$s];
        $ids = [];
        foreach ($publications as $p) {
            $ids[$p->id] = $p->content_hash;
        } ksort($ids);
        $profile = app(ClosingDefinition::class)->profile($source);

        return $source->only(['id', 'company_id', 'version', 'environment', 'company_db']) + ['start' => $start, 'end' => $end, 'report_type' => $type,
            'currency' => app(ClosingFactStore::class)->currency($source) ?? config('sap.local_currencies.'.$source->id) ?? $profile['local_currency'] ?? null,
            'basis' => 'posting_date_local_currency', 'dimensions' => [], 'pnl_exclusions' => $type === 'profit-loss' ? ($profile['pl_journals'] ?? []) : [],
            'definition_sha256' => hash('sha256', json_encode($profile, JSON_THROW_ON_ERROR)), 'publications' => $ids,
            'template_id' => $contract['template_id'] ?? null, 'contract_sha256' => hash('sha256', json_encode($contract, JSON_THROW_ON_ERROR))];
    }

    public function collect(User $actor, SapDataSource $source, string $start, string $end): array
    {
        $out = [];
        foreach (array_keys(ClosingAccess::TABS) as $type) {
            $contract = config('closing.official_queries.'.$source->id.'.'.$type);
            try {
                if (! is_array($contract)) {
                    throw new DomainException('CLOSING_OFFICIAL_API_NOT_CONFIGURED');
                }
                if (($contract['authority'] ?? null) !== 'sap_official_report' || empty($contract['finance_reference']) || empty($contract['report_name']) || empty($contract['template_id'])
                    || ! is_string($contract['key_field'] ?? null) || ! is_string($contract['amount_field'] ?? null) || ! is_array($contract['keys'] ?? null)) {
                    throw new DomainException('CLOSING_OFFICIAL_API_AUTHORITY_REQUIRED');
                }
                app(ClosingAccess::class)->authorize($actor, $type, [$source->company_id], true);
                $context = $this->context($source, $start, $end, $type, $contract);
                if ($context['currency'] === null) {
                    throw new DomainException('REPORT_CURRENCY_UNPROVEN');
                }
                if (($contract['basis'] ?? null) !== $context['basis'] || ($contract['dimensions'] ?? null) !== [] || ($contract['pnl_exclusions'] ?? null) !== $context['pnl_exclusions']) {
                    throw new DomainException('CLOSING_OFFICIAL_API_BASIS_UNPROVEN');
                }
                $params = [];
                foreach ($contract['date_parameters'] ?? [] as $key => $boundary) {
                    if (! in_array($boundary, ['start', 'end'], true)) {
                        throw new DomainException('CLOSING_QUERY_PARAMETER_INVALID');
                    }
                    $params[$key] = $boundary === 'start' ? $start : $end;
                }
                if (! in_array('start', $contract['date_parameters'] ?? [], true) || ! in_array('end', $contract['date_parameters'] ?? [], true)) {
                    throw new DomainException('CLOSING_OFFICIAL_API_BASIS_UNPROVEN');
                }
                $result = app(ClosingSqlQuery::class)->run($actor, $source, $contract, $params);
                $rows = [];
                foreach ($result['rows'] as $row) {
                    $native = $row[$contract['key_field']] ?? null;
                    $key = is_scalar($native) ? ($contract['keys'][(string) $native] ?? null) : null;
                    if (! is_string($key)) {
                        throw new DomainException('CLOSING_OFFICIAL_API_ROWS_UNMAPPED');
                    }
                    $unit = $contract['units'][$key] ?? 'money';
                    if (! array_key_exists($contract['amount_field'], $row)) {
                        throw new DomainException('CLOSING_OFFICIAL_API_ROWS_UNMAPPED');
                    }
                    $rows[] = ['key' => $key, 'amount' => $unit === 'percent' ? $row[$contract['amount_field']] : D::of($row[$contract['amount_field']], 'sap'), 'unit' => $unit];
                }
                $proof = ['context' => $context, 'authority' => $contract['authority'], 'finance_reference' => $contract['finance_reference'],
                    'report_name' => $contract['report_name'], 'query_sha256' => $result['query_sha256'], 'rows' => $rows, 'at' => $result['at']];
                app(ClosingApiComparison::class)->compare($context, $rows, $proof); // Reject duplicate identities before publication.
                if ($context !== $this->context($source->fresh(), $start, $end, $type, $contract)) {
                    throw new DomainException('CLOSING_OFFICIAL_API_SOURCE_CHANGED');
                }
                app(ClosingAccess::class)->authorize($actor, $type, [$source->company_id], true);
                $id = (string) Str::uuid();
                $encrypted = Crypt::encryptString(json_encode($proof, JSON_THROW_ON_ERROR));
                if (! Storage::disk('local')->put('closing-official-api/'.$id.'.enc', $encrypted)) {
                    throw new DomainException('CLOSING_EVIDENCE_STORAGE_FAILED');
                }
                app(AuditTrailService::class)->append('closing', 'closing.official_api_collected', 'closing_official_api', $id, $actor->id, $source->company_id,
                    after: ['source_id' => $source->id, 'version' => $source->version, 'checksum' => hash('sha256', $encrypted), 'status' => 'SOURCE DATA VERIFIED']);
                $out[$type] = ['proof_id' => $id];
            } catch (DomainException $e) {
                $out[$type] = ['status' => 'VALIDATION BLOCKED', 'reason' => preg_match('/^[A-Z0-9_]+$/D', $e->getMessage()) ? $e->getMessage() : 'CLOSING_OFFICIAL_API_UNAVAILABLE'];
            }
        }

        return $out;
    }

    public function read(User $actor, SapDataSource $source, string $type, string $id): array
    {
        app(ClosingAccess::class)->authorize($actor, $type, [$source->company_id], true);
        if (! Str::isUuid($id)) {
            throw new DomainException('CLOSING_OFFICIAL_API_INTEGRITY');
        }
        $event = AuditEvent::where('action', 'closing.official_api_collected')->where('entity_id', $id)->first();
        $disk = Storage::disk('local');
        $path = 'closing-official-api/'.$id.'.enc';
        if (! $event || $event->company_id !== $source->company_id || ($event->after_data['source_id'] ?? null) !== $source->id || ($event->after_data['version'] ?? null) !== $source->version || ! app(AuditTrailService::class)->authenticate($event->id) || ! $disk->exists($path) || $disk->size($path) > 96 * 1024 * 1024) {
            throw new DomainException('CLOSING_OFFICIAL_API_INTEGRITY');
        }
        $encrypted = $disk->get($path);
        if (! hash_equals($event->after_data['checksum'], hash('sha256', $encrypted))) {
            throw new DomainException('CLOSING_OFFICIAL_API_INTEGRITY');
        }
        $proof = json_decode(Crypt::decryptString($encrypted), true, flags: JSON_THROW_ON_ERROR);
        $c = $proof['context'];
        $contract = config('closing.official_queries.'.$source->id.'.'.$type);
        if (! is_array($contract) || $c !== $this->context($source, $c['start'], $c['end'], $type, $contract)) {
            throw new DomainException('CLOSING_OFFICIAL_API_CONTEXT_UNPROVEN');
        }

        return $proof;
    }
}
