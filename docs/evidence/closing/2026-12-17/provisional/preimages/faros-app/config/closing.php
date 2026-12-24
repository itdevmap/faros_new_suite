<?php

return [
    // Exact source identity => verified report definition. Never infer UDF semantics.
    // See docs/guides/CLOSING.md before adding a profile. No illustrative live mappings.
    'profiles' => [],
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
];
