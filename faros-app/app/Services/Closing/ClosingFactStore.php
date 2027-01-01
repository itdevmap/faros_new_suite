<?php

namespace App\Services\Closing;

use App\Models\AuditEvent;
use App\Models\ClosingAutomaticFacts;
use App\Models\SapDataSource;
use App\Models\User;
use App\Services\AccessControl;
use App\Services\AuditTrailService;
use App\Services\Sap\SapLocalCurrency;
use DomainException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

class ClosingFactStore
{
    public function publish(User $actor, SapDataSource $source, array $facts): ClosingAutomaticFacts
    {
        $expected = $source->only(['id', 'company_id', 'environment', 'company_db', 'version', 'is_active']);
        if (($facts['source'] ?? null) !== $expected) {
            throw new DomainException('CLOSING_SOURCE_CHANGED');
        }
        if (strlen(json_encode($facts, JSON_THROW_ON_ERROR)) > 64 * 1024 * 1024) {
            throw new DomainException('CLOSING_FACTS_BYTE_LIMIT');
        }

        return DB::transaction(function () use ($actor, $source, $facts, $expected) {
            app(AccessControl::class)->lockForMutation($actor, 'sap.connection.manage');
            app(ClosingAccess::class)->authorize($actor, 'coa-trend', [$source->company_id], true);
            $fresh = SapDataSource::whereKey($source->id)->lockForUpdate()->firstOrFail();
            if ($fresh->only(array_keys($expected)) !== $expected || ! $fresh->is_active) {
                throw new DomainException('CLOSING_SOURCE_CHANGED');
            }
            $f = ClosingAutomaticFacts::create(['id' => (string) Str::uuid(), 'sap_data_source_id' => $source->id, 'company_id' => $source->company_id,
                'actor_id' => $actor->id, 'source_version' => $source->version, 'environment' => $source->environment, 'company_db' => $source->company_db,
                'facts' => $facts, 'content_hash' => hash('sha256', json_encode($facts, JSON_THROW_ON_ERROR)), 'collected_at' => now('UTC')]);
            app(AuditTrailService::class)->append('closing', 'closing.automatic_facts_published', 'closing_automatic_facts', $f->id, $actor->id, $source->company_id,
                after: ['source_id' => $source->id, 'version' => $source->version, 'checksum' => $f->content_hash, 'status' => 'SOURCE DATA VERIFIED']);

            return $f;
        }, 3);
    }

    public function current(SapDataSource $source): ?ClosingAutomaticFacts
    {
        $key = hash('sha256', json_encode([$source->only(['id', 'company_id', 'environment', 'company_db', 'version', 'is_active']),
            config('database.connections.mysql'), config('app.key'), config('app.previous_keys')], JSON_THROW_ON_ERROR));

        return app(\App\Services\Reconciliation\BankDisplayReadScope::class)->remember('closing-facts:'.$key, fn () => $this->currentRead($source));
    }

    private function currentRead(SapDataSource $source): ?ClosingAutomaticFacts
    {
        if (! Schema::hasTable('closing_automatic_facts')) {
            return null;
        }
        $f = ClosingAutomaticFacts::where('sap_data_source_id', $source->id)->where('source_version', $source->version)->orderByDesc('collected_at')->orderByDesc('id')->first();
        if (! $f) {
            return null;
        }
        $facts = $f->facts;
        $event = AuditEvent::where('action', 'closing.automatic_facts_published')->where('entity_id', $f->id)->first();
        if (! $source->is_active || $f->company_id !== $source->company_id || $f->environment !== $source->environment || $f->company_db !== $source->company_db
            || ($facts['source'] ?? null) !== $source->only(['id', 'company_id', 'environment', 'company_db', 'version', 'is_active'])
            || ! hash_equals($f->content_hash, hash('sha256', json_encode($facts, JSON_THROW_ON_ERROR))) || ! $event
            || $event->company_id !== $source->company_id || ($event->after_data['source_id'] ?? null) !== $source->id || ($event->after_data['version'] ?? null) !== $source->version
            || ($event->after_data['checksum'] ?? null) !== $f->content_hash || ! app(AuditTrailService::class)->authenticate($event->id)) {
            throw new DomainException('CLOSING_FACTS_INTEGRITY');
        }

        return $f->setRelation('closing_authenticated_facts', $facts);
    }

    public function currency(SapDataSource $source): ?string
    {
        $f = $this->current($source);
        $facts = $f?->relationLoaded('closing_authenticated_facts') ? $f->getRelation('closing_authenticated_facts') : $f?->facts;
        $code = $facts['reads']['CompanyService_GetAdminInfo']['body']['LocalCurrency'] ?? null;

        return is_string($code) && preg_match('/^[A-Z]{3}$/D', $code)
            ? $code
            : app(SapLocalCurrency::class)->verified($source);
    }
}
