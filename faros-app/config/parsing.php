<?php

return [
    // Finance policy confirmed for all companies on 14 December 2026. ISO/Excel dates retain their native meaning.
    'default_date_order' => 'dmy',
    'auto_submit_on_valid' => env('FAROS_AUTO_SUBMIT_ON_VALID', true),
    'max_rows' => 10000,
    'max_pages' => 50,
    'max_text_bytes' => 2 * 1024 * 1024,
    'ocr_language' => env('FAROS_OCR_LANGUAGE', 'en-US'),
    'powershell' => env('FAROS_OCR_POWERSHELL') ?: (PHP_OS_FAMILY === 'Windows' ? getenv('SystemRoot').'/System32/WindowsPowerShell/v1.0/powershell.exe' : null),
    'ocr_script' => dirname(base_path()).'/scripts/faros-native-ocr.ps1',
];
