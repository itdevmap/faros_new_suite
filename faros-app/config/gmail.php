<?php

return [
    'client_id' => env('FAROS_GMAIL_CLIENT_ID'),
    'client_secret' => env('FAROS_GMAIL_CLIENT_SECRET'),
    'redirect_uri' => env('FAROS_GMAIL_REDIRECT_URI', rtrim(env('APP_URL', 'http://127.0.0.1:8871'), '/').'/gmail/callback'),
    'scope' => 'https://www.googleapis.com/auth/gmail.readonly',
    'sync_enabled' => env('FAROS_GMAIL_SYNC_ENABLED', false),
    'sync_interval_minutes' => max(1, min(60, (int) env('FAROS_GMAIL_SYNC_INTERVAL_MINUTES', 5))),
    'initial_sync_days' => max(1, min(31, (int) env('FAROS_GMAIL_INITIAL_SYNC_DAYS', 30))),
    'job_timeout' => max(120, min(600, (int) env('FAROS_GMAIL_JOB_TIMEOUT', 600))),
    'max_messages' => 100,
    'max_attachments' => 100,
];
