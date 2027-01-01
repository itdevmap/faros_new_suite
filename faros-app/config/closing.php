<?php

return [
    'queue' => env('FAROS_CLOSING_QUEUE', 'closing_display'),
    'landing_company' => env('FAROS_CLOSING_LANDING_COMPANY'),
    // Deployment settings. Source profiles override defaults; no sample Production COA.
    // See docs/guides/CLOSING.md for revision, evidence and safe change procedure.
    'defaults' => [
        'revision' => '2026-12-17-provisional-2',
        'status' => 'provisional',
        'evidence_reference' => 'USER_CLOSING_RULES_20261217',
        'pl_reference' => 'USER_CLOSING_RULES_20261217',
        'pl_rules' => [
            'pl_profit' => ['group' => 'revenue', 'sign' => -1],
            'pl_cost' => ['group' => 'cogs', 'sign' => -1],
        ],
        // User-confirmed SAP P&L basis; never apply this exclusion to GL trends or cash balances.
        'pl_journals' => [
            'excluded_original_types' => ['ttClosingBalance'],
            'evidence_reference' => 'USER_CLOSING_FILTER_20261217',
        ],
        'cash_flow' => [
            'method' => 'direct',
            'allocation' => 'native_assignments',
            'method_reference' => 'USER_CLOSING_RULES_20261217',
            // Direct method alone does not establish assignment IDs/amounts/accounts.
            'evidence_reference' => null,
            'cash_accounts' => [],
            'items' => [],
        ],
    ],
    'profiles' => [],
    // One audited deployment default covers existing and future company/source rows.
    'pnl_name_default' => json_decode(env('APP_ENV') === 'testing' ? '[]' : env('FAROS_CLOSING_PNL_NAME_DEFAULT', '[]'), true),
    // Explicit user/Finance authorization, authenticated and bound to one SAP source.
    'pnl_name_rules' => json_decode(env('APP_ENV') === 'testing' ? '[]' : env('FAROS_CLOSING_PNL_NAME_RULES', '[]'), true),
    // Signed exact-journal local confirmations; never a blanket unknown-type exclusion.
    'confirmed_closing_journals' => json_decode(env('APP_ENV') === 'testing' ? '[]' : env('FAROS_CLOSING_CONFIRMED_JOURNALS', '[]'), true),
    // Private deployment configuration, with signed exact-source Finance evidence.
    // Empty means exact six-decimal balance for every source.
    'journal_balance_rules' => json_decode(env('APP_ENV') === 'testing' ? '[]' : env('FAROS_CLOSING_JOURNAL_BALANCE_RULES', '[]'), true),
    // Reviewed existing SAP query contracts only. No SQL/query creation or name-based mapping.
    'official_queries' => [],
    'automatic_min_free_bytes' => 2 * 1024 * 1024 * 1024,
    'automatic_cash_flow' => [
        'enabled' => true,
        'evidence_reference' => 'USER_FINANCE_UDT_CASHFLOW_20261217',
        'group_field' => 'U_AA_GROUP_CF',
        'groups' => ['O' => 'operating', 'I' => 'investing', 'P' => 'financing'],
    ],
    // Alias identity provided by user 17 Dec 2026; properties independently found in retained COA.
    // AACT/OACT are SAP table identities, not invented Service Layer resource paths.
    'udf_origins' => ['AACT', 'OACT'],
    'udf_fields' => [
        'cash_operating' => 'U_AA_CF_OPERASIONAL',
        'cash_investing' => 'U_AA_CF_INVESTASI',
        'cash_financing' => 'U_AA_CF_PENDANAAN',
        'pl_profit' => 'U_AA_LB_PROFIT',
        'pl_cost' => 'U_AA_LB_COST',
    ],
    'max_months' => 24,
    'detail_page_size' => 20,
    'async_display' => env('FAROS_CLOSING_ASYNC_DISPLAY', true),
    'balance_journal_index' => true,
    'integrity_cache' => true,
    // Scheduling hints never replace original publication authentication.
    'publication_preparation' => true,
    'preparation_batch' => 8,
];
