<?php

return [
    // Submission allowlist only. Findings and approvals use FAROS permissions.
    'enabled' => env('FAROS_Z_PAYMENTS_ENABLED', false),
    // Exact SAP CompanyDB names. The FAROS database connection is unchanged.
    'company_dbs' => array_values(array_filter(array_map('trim', explode(',', (string) env('FAROS_Z_PAYMENTS_COMPANY_DBS', ''))))),
    'api_urls' => [
        'ip' => env('FAROS_Z_PAYMENTS_IP_API_URL', ''),
        'op' => env('FAROS_Z_PAYMENTS_OP_API_URL', ''),
        'cash_flow' => env('FAROS_Z_PAYMENTS_CASH_FLOW_API_URL', ''),
    ],
    'incoming_type' => env('FAROS_Z_PAYMENTS_IP_TYPE', '2'),
];
