<?php

return [
    'bank_async_display' => env('FAROS_BANK_ASYNC_DISPLAY', false),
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
