<?php

// Add only the required trigger privilege to the two existing dedicated local schemas.
if (PHP_SAPI !== 'cli' || ! in_array('--local-only', $argv, true)) {
    fwrite(STDERR, "Explicit --local-only required.\n");
    exit(1);
}
mysqli_report(MYSQLI_REPORT_OFF);
$db = @new mysqli('127.0.0.1', getenv('FAROS_SETUP_ADMIN_USER') ?: 'root', getenv('FAROS_SETUP_ADMIN_PASSWORD') ?: '', '', 3307);
if ($db->connect_errno || ! str_starts_with($db->server_info, '8.')) {
    fwrite(STDERR, "Dedicated loopback MySQL8 administrator unavailable. No grants changed.\n");
    exit(1);
}
foreach (['local', 'testing'] as $mode) {
    $schema = 'faros_phase01_'.$mode;
    $user = 'faros_p01_'.$mode;
    $check = $db->query("SELECT SCHEMA_NAME FROM information_schema.SCHEMATA WHERE SCHEMA_NAME='$schema'");
    if (! $check || $check->num_rows !== 1 || ! $db->query("GRANT TRIGGER ON `$schema`.* TO '$user'@'127.0.0.1'")) {
        fwrite(STDERR, "Schema trigger grant failed. No global/legacy/SAP permission requested.\n");
        exit(1);
    }
}
echo "Schema-scoped TRIGGER granted to existing FAROS local/testing accounts only.\n";
