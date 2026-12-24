<?php

namespace App\Services\Closing;

use App\Models\{AuditEvent, SapDataSource};
use App\Services\AuditTrailService;
use DomainException;

/** Local Finance confirmation of exact retained journals; never rewrites SAP types. */
class ClosingPnlClosingPolicy
{
    public function forSource(SapDataSource $source): ?array
    {
        $rules = config('closing.confirmed_closing_journals', []);
        if (! is_array($rules)) { throw new DomainException('CLOSING_PNL_CONFIRMATION_INVALID'); }
        $rule = $rules[$source->id] ?? null;
        if ($rule === null) { return null; }
        if (! is_array($rule) || ! $source->is_active) { throw new DomainException('CLOSING_PNL_CONFIRMATION_INVALID'); }
        foreach (['source_id' => $source->id, 'company_id' => $source->company_id, 'source_version' => $source->version,
            'environment' => $source->environment, 'company_db' => $source->company_db] as $key => $value) {
            if (($rule[$key] ?? null) !== $value) { throw new DomainException('CLOSING_PNL_CONFIRMATION_SOURCE_CHANGED'); }
        }
        if (! is_string($rule['finance_reference'] ?? null) || trim($rule['finance_reference']) === ''
            || ! is_array($rule['journals'] ?? null) || ! $rule['journals']) {
            throw new DomainException('CLOSING_PNL_CONFIRMATION_INVALID');
        }
        foreach ($rule['journals'] as $id => $journal) {
            if (! preg_match('/^[0-9]+$/D', (string) $id) || ! is_array($journal)
                || ! is_string($journal['date'] ?? null) || ! preg_match('/^\d{4}-\d{2}-\d{2}$/D', $journal['date'])
                || ! is_string($journal['hash'] ?? null) || ! preg_match('/^[a-f0-9]{64}$/D', $journal['hash'])) {
                throw new DomainException('CLOSING_PNL_CONFIRMATION_INVALID');
            }
        }
        $event = AuditEvent::find($rule['audit_id'] ?? '');
        $definition = array_diff_key($rule, ['audit_id' => true]);
        if (! $event || $event->action !== 'closing.pnl_closing_journals_confirmed'
            || (string) $event->entity_id !== (string) $source->id || $event->company_id !== $source->company_id
            || ($event->after_data['checksum'] ?? null) !== hash('sha256', json_encode($definition, JSON_THROW_ON_ERROR))
            || ! app(AuditTrailService::class)->authenticate($event->id)) {
            throw new DomainException('CLOSING_PNL_CONFIRMATION_UNVERIFIED');
        }

        return $rule;
    }

    public function confirms(array $line, ?array $rule): bool
    {
        $entry = $rule['journals'][$line['journal'] ?? ''] ?? null;
        if ($entry === null) { return false; }
        if (($line['source_id'] ?? null) !== $rule['source_id'] || ($line['company_id'] ?? null) !== $rule['company_id']
            || ($line['date'] ?? null) !== $entry['date'] || ! is_string($line['journal_hash'] ?? null)
            || ! hash_equals($entry['hash'], $line['journal_hash'])) {
            throw new DomainException('CLOSING_PNL_CONFIRMED_JOURNAL_CHANGED');
        }
        if (is_string($line['original_journal'] ?? null) && $line['original_journal'] !== '' && $line['original_journal'] !== 'ttClosingBalance') {
            throw new DomainException('CLOSING_PNL_CONFIRMATION_TYPE_CONFLICT');
        }

        return true;
    }
}
