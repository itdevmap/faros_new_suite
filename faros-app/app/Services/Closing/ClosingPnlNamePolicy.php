<?php

namespace App\Services\Closing;

use App\Models\{AuditEvent, SapDataSource};
use App\Services\AuditTrailService;
use DomainException;

/** Explicitly authorized name semantics, isolated to the signed SAP source. */
class ClosingPnlNamePolicy
{
    public const ALGORITHM = 'account_names_v1';

    public function forSource(SapDataSource $source): ?array
    {
        $rules = config('closing.pnl_name_rules', []);
        if (! is_array($rules)) { throw new DomainException('CLOSING_PNL_NAME_POLICY_INVALID'); }
        $rule = $rules[$source->id] ?? null;
        if ($rule === null) { return $this->globalDefault($source); }
        if (! is_array($rule) || ! $source->is_active) { throw new DomainException('CLOSING_PNL_NAME_POLICY_INVALID'); }
        foreach (['sap_data_source_id' => $source->id, 'company_id' => $source->company_id, 'source_version' => $source->version,
            'environment' => $source->environment, 'company_db' => $source->company_db] as $key => $value) {
            if (($rule[$key] ?? null) !== $value) { throw new DomainException('CLOSING_PNL_NAME_POLICY_SOURCE_CHANGED'); }
        }
        if (($rule['algorithm'] ?? null) !== self::ALGORITHM || ! is_string($rule['finance_reference'] ?? null)
            || trim($rule['finance_reference']) === '') { throw new DomainException('CLOSING_PNL_NAME_POLICY_INVALID'); }
        $event = AuditEvent::find($rule['audit_id'] ?? '');
        $definition = array_diff_key($rule, ['audit_id' => true]);
        if (! $event || $event->action !== 'closing.pnl_name_rule_configured' || (string) $event->entity_id !== (string) $source->id
            || $event->company_id !== $source->company_id || ($event->after_data['source_id'] ?? null) !== $source->id
            || ($event->after_data['checksum'] ?? null) !== hash('sha256', json_encode($definition, JSON_THROW_ON_ERROR))
            || ! app(AuditTrailService::class)->authenticate($event->id)) {
            throw new DomainException('CLOSING_PNL_NAME_POLICY_UNVERIFIED');
        }

        return $rule;
    }

    /** Global authorization is dynamic; account data and identity never cross sources. */
    private function globalDefault(SapDataSource $source): ?array
    {
        $rule = config('closing.pnl_name_default', []);
        if (! is_array($rule)) { throw new DomainException('CLOSING_PNL_NAME_DEFAULT_INVALID'); }
        if ($rule === []) { return null; }
        if (! $source->is_active || ! $source->company_id || ! $source->id || $source->version < 1 || trim($source->company_db ?? '') === '') {
            throw new DomainException('CLOSING_PNL_NAME_POLICY_SOURCE_CHANGED');
        }
        if (($rule['algorithm'] ?? null) !== self::ALGORITHM || ($rule['scope'] ?? null) !== 'all_registered_and_future_companies'
            || ($rule['environments'] ?? null) !== ['Testing', 'Production']
            || ! in_array($source->environment, $rule['environments'], true)
            || ! is_string($rule['finance_reference'] ?? null) || trim($rule['finance_reference']) === '') {
            throw new DomainException('CLOSING_PNL_NAME_DEFAULT_INVALID');
        }
        $event = AuditEvent::find($rule['audit_id'] ?? '');
        $definition = array_diff_key($rule, ['audit_id' => true]);
        if (! $event || $event->action !== 'closing.pnl_name_default_configured' || $event->entity_id !== 'pnl_names'
            || $event->company_id !== null || ($event->after_data['checksum'] ?? null) !== hash('sha256', json_encode($definition, JSON_THROW_ON_ERROR))
            || ! app(AuditTrailService::class)->authenticate($event->id)) {
            throw new DomainException('CLOSING_PNL_NAME_DEFAULT_UNVERIFIED');
        }

        return ['sap_data_source_id' => $source->id, 'company_id' => $source->company_id, 'source_version' => $source->version,
            'environment' => $source->environment, 'company_db' => $source->company_db, 'algorithm' => self::ALGORITHM,
            'finance_reference' => $rule['finance_reference'], 'audit_id' => $rule['audit_id'], 'policy_origin' => 'global_default'];
    }

    /** Existing explicit per-account decisions win over source-wide name semantics. */
    public function resolve(array $accounts, array $profile): array
    {
        foreach ($accounts as $code => &$a) {
            if (array_key_exists('pl_group', $profile['accounts'][$code] ?? [])
                || ! in_array($a['type'], ['at_Revenues', 'at_Expenses'], true)) { continue; }
            $names = [$a['name']]; $parent = $a['parent']; $seen = [$code => true];
            while ($parent !== null && $parent !== '') {
                if (isset($seen[$parent])) { throw new DomainException('COA_HIERARCHY_CYCLE'); }
                if (! isset($accounts[$parent])) { throw new DomainException('COA_PARENT_UNAVAILABLE'); }
                $seen[$parent] = true; $names[] = $accounts[$parent]['name']; $parent = $accounts[$parent]['parent'];
            }
            $group = $this->classify($names);
            if ($group === null) { continue; }
            $sign = in_array($group, ['revenue', 'operating_income'], true) || $group === 'nonoperating' && $a['type'] === 'at_Revenues' ? -1 : 1;
            $profile['accounts'][$code] = array_replace($profile['accounts'][$code] ?? [],
                ['pl_group' => $group, 'pl_sign' => -1, 'basis' => 'movement', 'sign' => $sign,
                    'mapping_method' => self::ALGORITHM, 'mapping_reference' => $profile['pl_name_policy']['finance_reference']]);
            $a['group'] = $group; $a['basis'] = 'movement'; $a['sign'] = $sign;
        }
        unset($a);

        return [$accounts, $profile];
    }

    /** Priority prevents HPP/contra-sales and payroll/local taxes being misclassified. */
    public function classify(array $names): ?string
    {
        $names = array_map(fn ($name) => trim(preg_replace('/[^\pL\pN]+/u', ' ', mb_strtoupper($name))), $names);
        $leaf = $names[0];
        $context = implode(' / ', $names);
        if (preg_match('/PAJAK PENGHASILAN|INCOME TAX|PAJAK KINI|PAJAK TANGGUHAN|PPH BADAN/u', $context)) { return 'tax'; }
        if (preg_match('/HARGA POKOK|COST OF (?:GOODS|SALES)|\bHPP\b/u', $leaf)) { return 'cogs'; }
        if (preg_match('/PENDAPATAN OPERASIONAL LAIN|OTHER OPERATING INCOME/u', $leaf)) { return 'operating_income'; }
        if (preg_match('/NON ?OPERASIONAL|NON ?OPERATING|SELISIH KURS|SELISIH PEMBULATAN|\bBUNGA\b|\bINTEREST\b|JASA GIRO|(?:ADMIN|ADMINISTRASI|PROVISI) BANK|LABA (?:RUGI )?(?:PENJUALAN|PELEPASAN)|RUGI PENJUALAN/u', $leaf)) { return 'nonoperating'; }
        foreach ($names as $name) {
            if (preg_match('/^(?:PENDAPATAN|BEBAN|BIAYA)(?: DAN (?:PENDAPATAN|BEBAN))? LAIN ?(?:LAIN)?$|NON ?OPERASIONAL|NON ?OPERATING|OTHER (?:INCOME|EXPENSE)/u', $name)) { return 'nonoperating'; }
        }
        if (preg_match('/HARGA POKOK|COST OF (?:GOODS|SALES)|\bHPP\b/u', $context)) { return 'cogs'; }
        if (preg_match('/PENDAPATAN OPERASIONAL LAIN|OTHER OPERATING INCOME/u', $context)) { return 'operating_income'; }
        if (preg_match('/PENJUALAN|^PENDAPATAN |\bSALES\b|\bREVENUE\b/u', $leaf)
            && ! preg_match('/\bBEBAN\b|\bBIAYA\b|\bEXPENSE/u', $leaf)) { return 'revenue'; }
        if (preg_match('/\bBEBAN\b|\bBIAYA\b|\bEXPENSE/u', $leaf)) { return 'operating_expense'; }
        if (preg_match('/BEBAN OPERASIONAL|BEBAN USAHA|OPERATING EXPENSE/u', $context)) { return 'operating_expense'; }
        if (preg_match('/^PENJUALAN$|^PENDAPATAN(?: USAHA)?$|^REVENUE$|^SALES$/u', $names[count($names) > 1 ? 1 : 0])) { return 'revenue'; }

        return null;
    }
}
