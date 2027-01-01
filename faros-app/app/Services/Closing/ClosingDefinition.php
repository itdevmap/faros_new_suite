<?php

namespace App\Services\Closing;

use App\Models\SapDataSource;
use App\Services\Closing\ClosingDecimal as Decimal;
use DomainException;

/** Configured financial semantics, independent from immutable SAP master facts. */
class ClosingDefinition
{
    public function profile(SapDataSource $source): array
    {
        $override = config('closing.profiles.'.$source->id);
        // Validate the stored identity before merging. Defaults cannot repair a stale profile.
        if ($override !== null) {
            app(ClosingSource::class)->validateProfile($override, $source);
        }
        $defaults = config('closing.defaults', []);
        $profile = array_replace($defaults, $override ?? []);
        $profile['cash_flow'] = array_replace($defaults['cash_flow'] ?? [], $override['cash_flow'] ?? []);
        // Backward compatibility for the original adapter name, not an inferred SAP method.
        if (($profile['cash_flow']['method'] ?? null) === 'native_assignments') {
            $profile['cash_flow']['method'] = 'direct';
            $profile['cash_flow']['allocation'] = 'native_assignments';
        }
        if (config('closing.automatic_cash_flow.enabled') && ! isset($override['cash_flow'])) {
            $master = app(ClosingCashFlowMaster::class);
            $stored = $master->stored($source);
            $facts = $stored === null ? app(ClosingFactStore::class)->current($source) : null;
            $groups = $stored['groups'] ?? $master->groupsFromFacts($facts?->facts ?? []);
            if ($groups !== []) {
                $profile['cash_flow'] = array_replace($profile['cash_flow'], ['allocation' => 'counterpart_udt', 'catalog_id' => $stored['checksum'] ?? $facts?->id,
                    'catalog_rows' => $groups, 'evidence_reference' => config('closing.automatic_cash_flow.evidence_reference'),
                    'account_aliases' => app(ClosingCashFlowAliases::class)->forSource($source)]);
            }
        }
        foreach (['company_id', 'source_version', 'environment', 'company_db'] as $field) {
            $profile[$field] = $field === 'source_version' ? $source->version : $source->$field;
        }
        if (empty($profile['revision']) || ! in_array($profile['status'] ?? null, ['provisional', 'configured'], true)) {
            throw new DomainException('REPORT_DEFINITION_REVISION_REQUIRED');
        }
        foreach ($profile['pl_rules'] ?? [] as $flag => $rule) {
            if (! array_key_exists($flag, config('closing.udf_fields', [])) || ! isset(ClosingReport::PL_GROUPS[$rule['group'] ?? ''])
                || ! in_array($rule['sign'] ?? null, [1, -1], true)) {
                throw new DomainException('REPORT_UDF_RULE_INVALID');
            }
        }
        $this->journalRules($profile);
        $profile['pl_name_policy'] = app(ClosingPnlNamePolicy::class)->forSource($source);
        $profile['pl_confirmed_closing'] = app(ClosingPnlClosingPolicy::class)->forSource($source);
        $profile['journal_balance_rule'] = app(ClosingJournalBalancePolicy::class)->forSource($source);
        $profile['cash_flow']['journal_balance_rule'] = $profile['journal_balance_rule'];

        return $profile;
    }

    private function journalRules(array $profile): array
    {
        $rules = $profile['pl_journals'] ?? [];
        if (! is_array($rules)) {
            throw new DomainException('REPORT_PNL_JOURNAL_RULE_INVALID');
        }
        $excluded = $rules['excluded_original_types'] ?? [];
        if (! is_array($excluded) || ! array_is_list($excluded)) {
            throw new DomainException('REPORT_PNL_JOURNAL_RULE_INVALID');
        }
        foreach ($excluded as $type) {
            if (! is_string($type) || ! preg_match('/^[A-Za-z][A-Za-z0-9_]{0,79}$/D', $type)) {
                throw new DomainException('REPORT_PNL_JOURNAL_RULE_INVALID');
            }
        }
        if (count($excluded) !== count(array_unique($excluded))) {
            throw new DomainException('REPORT_PNL_JOURNAL_RULE_INVALID');
        }
        if ($excluded && empty($rules['evidence_reference'])) {
            throw new DomainException('REPORT_PNL_JOURNAL_EVIDENCE_REQUIRED');
        }

        return $excluded;
    }

    public function includePnlLine(array $line, array $profile): bool
    {
        $excluded = $this->journalRules($profile);
        if (app(ClosingPnlClosingPolicy::class)->confirms($line, $profile['pl_confirmed_closing'] ?? null)) {
            return false;
        }
        if (! $excluded) {
            return true;
        }
        if (! is_string($line['original_journal'] ?? null) || $line['original_journal'] === '') {
            if (isset($line['net']) && Decimal::cmp($line['net'], '0') === 0) {
                return true;
            }
            throw new DomainException('REPORT_PNL_JOURNAL_TYPE_UNPROVEN');
        }

        return ! in_array($line['original_journal'], $excluded, true);
    }

    public function account(array $payload, array $profile): array
    {
        $facts = app(ClosingUdf::class)->facts($payload);
        $mapping = $profile['accounts'][$payload['Code']] ?? [];
        if (array_key_exists('pl_group', $mapping)) {
            // Explicit account override can resolve conflicting flags, or leave group null.
            return $mapping;
        }
        // Resolve source-authorized names after the complete own COA hierarchy is read.
        // Do not fall back to old UDF semantics for an unrecognized financial name.
        if (! empty($profile['pl_name_policy'])) { return $mapping; }
        $matches = [];
        foreach ($profile['pl_rules'] ?? [] as $flag => $rule) {
            if (($facts[$flag] ?? null) === true) {
                $matches[] = $rule;
            }
        }
        if (count($matches) > 1) {
            throw new DomainException('REPORT_UDF_PNL_CONFLICT');
        }
        if ($matches) {
            $rule = $matches[0];
            $mapping = array_replace($mapping, ['pl_group' => $rule['group'], 'pl_sign' => $rule['sign'], 'basis' => 'movement']);
            // Trend keeps debit-positive expense / credit-positive income conventions.
            $mapping['sign'] ??= in_array($rule['group'], ['revenue', 'operating_income'], true) ? -1 : 1;
        }

        return $mapping;
    }

    public function cashReady(?array $definition): bool
    {
        if (! $definition) {
            return false;
        }
        $legacy = ($definition['method'] ?? null) === 'native_assignments';
        if (! $legacy && ($definition['method'] ?? null) !== 'direct') {
            throw new DomainException('REPORT_CASH_FLOW_METHOD_UNSUPPORTED');
        }
        if (! $legacy && ($definition['allocation'] ?? null) === 'counterpart_udt') {
            return ! empty($definition['evidence_reference']) && ! empty($definition['catalog_id']) && ! empty($definition['catalog_rows'])
                && (empty($definition['accounts_resolved']) || ! empty($definition['cash_accounts']));
        }
        if (! $legacy && ($definition['allocation'] ?? null) !== 'native_assignments') {
            throw new DomainException('REPORT_CASH_FLOW_ALLOCATION_UNSUPPORTED');
        }

        $ready = ! empty($definition['evidence_reference']) && ! empty($definition['cash_accounts'])
            && ! empty($definition['id_field']) && ! empty($definition['amount_field']) && ! empty($definition['items']);
        if ($ready) {
            if (! is_array($definition['cash_accounts']) || count(array_unique($definition['cash_accounts'])) !== count($definition['cash_accounts'])
                || ! in_array($definition['sign'] ?? 1, [1, -1], true)) {
                throw new DomainException('REPORT_CASH_FLOW_DEFINITION_INVALID');
            }
            foreach ($definition['items'] as $item) {
                if (! isset(ClosingReport::CF_GROUPS[$item['group'] ?? '']) || ! is_string($item['label'] ?? null) || $item['label'] === '') {
                    throw new DomainException('REPORT_CASH_FLOW_DEFINITION_INVALID');
                }
            }
        }

        return $ready;
    }

    public function labels(array $profile): array
    {
        $labels = [];
        if (! empty($profile['pl_name_policy'])) {
            $labels[] = 'P&L berdasarkan nama akun dan hierarki sumber; '.$profile['pl_name_policy']['finance_reference'];
        }
        if (Decimal::cmp($profile['journal_balance_rule']['maximum_difference'] ?? '0.0000', '0') > 0) {
            $labels[] = 'Toleransi keseimbangan jurnal maksimum '.$profile['journal_balance_rule']['maximum_difference'].' '.$profile['journal_balance_rule']['currency'].'; nominal SAP tetap utuh';
        }
        if (($profile['cash_flow']['allocation'] ?? null) === 'counterpart_udt') {
            $labels[] = 'Cash Flow: U_GROUP_CASHFLOW / U_AA_GROUP_CF; CashAccount=tYES; jurnal ambigu ke Unallocated';
        }
        foreach (empty($profile['pl_name_policy']) ? ($profile['pl_rules'] ?? []) : [] as $flag => $rule) {
            $field = config('closing.udf_fields.'.$flag);
            $labels[] = preg_replace('/^U_/', '', $field).'=Y → '.ClosingReport::PL_GROUPS[$rule['group']];
        }

        return $labels;
    }
}
