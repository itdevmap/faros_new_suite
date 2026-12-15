<?php

return [
    'ar_automatic_approval' => env('FAROS_AR_AUTOMATIC_APPROVAL', env('APP_ENV') === 'local'),
    'ar_approval_batch_groups' => 30,
    'report_async_display' => env('FAROS_REPORT_ASYNC_DISPLAY', env('APP_ENV') === 'local'),
    'dashboard_async_display' => env('FAROS_DASHBOARD_ASYNC_DISPLAY', env('APP_ENV') === 'local'),
    'bank_async_display' => env('FAROS_BANK_ASYNC_DISPLAY', env('APP_ENV') === 'local'),
    'ap_workspace' => env('FAROS_AP_WORKSPACE', env('APP_ENV') === 'local'),
    'ar_workspace' => env('FAROS_AR_WORKSPACE', false),
    'inventory' => env('FAROS_V2_ROW_INVENTORY', in_array(env('APP_ENV'), ['local', 'testing'], true)),
    'matching' => env('FAROS_V2_MATCHING', env('APP_ENV') === 'local'),
    'command_center' => env('FAROS_V2_COMMAND_CENTER', env('APP_ENV') === 'local'),
    'batch_actions' => env('FAROS_V2_BATCH_ACTIONS', env('APP_ENV') === 'local'),
    'matching_workbench' => env('FAROS_BANK_WORKBENCH', env('APP_ENV') === 'local'),
    'automatic_approval' => env('FAROS_BANK_AUTOMATIC_APPROVAL', env('APP_ENV') === 'local'),
    'confidence_match_thresholds' => json_decode(env('FAROS_BANK_CONFIDENCE_MATCH_THRESHOLDS', '{}'), true, flags: JSON_THROW_ON_ERROR),
    'matching_queue' => env('FAROS_BANK_MATCHING_QUEUE', 'bank_matching'),
    'batch_queue' => env('FAROS_BANK_BATCH_QUEUE', 'reconciliation_batches'),
    'date_tolerance_days' => 7,
    'chunk_size' => 250,
];
