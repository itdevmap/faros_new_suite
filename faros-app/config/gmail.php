<?php

return [
    'client_id' => env('FAROS_GMAIL_CLIENT_ID'),
    'client_secret' => env('FAROS_GMAIL_CLIENT_SECRET'),
    'redirect_uri' => env('FAROS_GMAIL_REDIRECT_URI', rtrim(env('APP_URL', 'http://127.0.0.1:8871'), '/').'/gmail/callback'),
    'scope' => 'https://www.googleapis.com/auth/gmail.readonly',
    'max_messages' => 100,
    'max_attachments' => 100,
];
