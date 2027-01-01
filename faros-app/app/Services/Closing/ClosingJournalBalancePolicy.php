<?php

namespace App\Services\Closing;

use App\Models\AuditEvent;
use App\Models\SapDataSource;
use App\Services\AuditTrailService;
use DomainException;

/** Source-bound Finance validation setting; never rounding or financial approval. */
class ClosingJournalBalancePolicy
{
    public function forSource(SapDataSource $source): array
    {
        $rules = config('closing.journal_balance_rules', []);
        if (! is_array($rules)) { throw new DomainException('CLOSING_JOURNAL_POLICY_INVALID'); }
        $rule = $rules[$source->id] ?? null;
        if ($rule === null) {
            return ['maximum_difference' => '0.0000'];
        }
        if (! is_array($rule) || ! $source->is_active) {
            throw new DomainException('CLOSING_JOURNAL_POLICY_INVALID');
        }
        $identity = ['sap_data_source_id' => $source->id, 'company_id' => $source->company_id, 'source_version' => $source->version, 'environment' => $source->environment, 'company_db' => $source->company_db];
        foreach ($identity as $field => $value) {
            if (($rule[$field] ?? null) !== $value) { throw new DomainException('CLOSING_JOURNAL_POLICY_SOURCE_CHANGED'); }
        }
        if (! is_string($rule['currency'] ?? null) || $rule['currency'] !== app(ClosingFactStore::class)->currency($source)
            || ! is_string($rule['finance_reference'] ?? null) || trim($rule['finance_reference']) === '') { throw new DomainException('CLOSING_JOURNAL_POLICY_UNVERIFIED'); }
        try { $maximum = ClosingDecimal::of($rule['maximum_difference'] ?? null, negative: false); }
        catch (DomainException) { throw new DomainException('CLOSING_JOURNAL_POLICY_INVALID'); }
        if ($maximum !== $rule['maximum_difference']) { throw new DomainException('CLOSING_JOURNAL_POLICY_INVALID'); }
        $event = AuditEvent::find($rule['audit_id'] ?? '');
        $definition = array_diff_key($rule, ['audit_id' => true]);
        if (! $event || $event->action !== 'closing.journal_balance_rule_configured' || (string) $event->entity_id !== (string) $source->id
            || $event->company_id !== $source->company_id || ($event->after_data['source_id'] ?? null) !== $source->id
            || ($event->after_data['checksum'] ?? null) !== hash('sha256', json_encode($definition, JSON_THROW_ON_ERROR)) || ! app(AuditTrailService::class)->authenticate($event->id)) {
            throw new DomainException('CLOSING_JOURNAL_POLICY_UNVERIFIED');
        }

        return $rule;
    }
}
