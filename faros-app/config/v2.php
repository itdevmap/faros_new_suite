<?php

return [
    'ar_automatic_approval' => env('FAROS_AR_AUTOMATIC_APPROVAL', env('APP_ENV') === 'local'),
    'ar_approval_batch_groups' => 30,
    'report_async_display' => env('FAROS_REPORT_ASYNC_DISPLAY', env('APP_ENV') === 'local'),
    'dashboard_async_display' => env('FAROS_DASHBOARD_ASYNC_DISPLAY', env('APP_ENV') === 'local'),
    'automatic_approval' => env('FAROS_BANK_AUTOMATIC_APPROVAL', env('APP_ENV') === 'local'),
    'confidence_match_thresholds' => json_decode(env('FAROS_BANK_CONFIDENCE_MATCH_THRESHOLDS', '{}'), true, flags: JSON_THROW_ON_ERROR),
    'bank_async_display' => env('FAROS_BANK_ASYNC_DISPLAY', env('APP_ENV') === 'production'),
    'bank_reference_score_preview' => env('FAROS_BANK_REFERENCE_SCORE_PREVIEW', false),
    'ap_workspace' => true,
    'ar_workspace' => true,
    'inventory' => env('FAROS_V2_ROW_INVENTORY', true),
    'matching' => env('FAROS_V2_MATCHING', true),
    'command_center' => env('FAROS_V2_COMMAND_CENTER', true),
    'batch_actions' => env('FAROS_V2_BATCH_ACTIONS', true),
    'matching_workbench' => env('FAROS_BANK_WORKBENCH', true),
    'automatic_matching' => env('FAROS_BANK_AUTOMATIC_MATCHING', true),
    'matching_queue' => env('FAROS_BANK_MATCHING_QUEUE', 'bank_matching'),
    'batch_queue' => env('FAROS_BANK_BATCH_QUEUE', 'reconciliation_batches'),
    'date_tolerance_days' => 7,
    'chunk_size' => 250,
];
