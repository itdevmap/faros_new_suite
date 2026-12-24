<?php

return [
    'max_bytes' => 10 * 1024 * 1024,
    'max_expanded_bytes' => 40 * 1024 * 1024,
    'scanner_enabled' => env('FAROS_MALWARE_SCAN_ENABLED', true),
    'scanner_binary' => env('FAROS_CLAMSCAN_BINARY'),
    'scanner_database' => env('FAROS_CLAMAV_DATABASE'),
    'signature_max_age_hours' => 72,
    'scan_timeout' => max(1, min(240, (int) env('FAROS_CLAMSCAN_TIMEOUT', 90))),
    'scan_lease_seconds' => 330,
    'auto_parse_after_scan' => env('FAROS_AUTO_PARSE_AFTER_SCAN', true),
    'account_hash_key' => env('FAROS_ACCOUNT_HASH_KEY') ?: env('APP_KEY'),
];
