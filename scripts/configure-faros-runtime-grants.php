<?php

if (PHP_SAPI !== 'cli' || ! in_array('--local-only', $argv, true)) {
    fwrite(STDERR, "Explicit --local-only required.\n");
    exit(1);
}
mysqli_report(MYSQLI_REPORT_OFF);
$db = @new mysqli('127.0.0.1', getenv('FAROS_SETUP_ADMIN_USER') ?: 'root', getenv('FAROS_SETUP_ADMIN_PASSWORD') ?: '', '', 3306);
if ($db->connect_errno || ! str_starts_with($db->server_info, '8.')) {
    fwrite(STDERR, "Dedicated loopback MySQL8 administrator unavailable.\n");
    exit(1);
}
$targets = ['local', 'testing'];
foreach ($targets as $mode) {
    $schema = 'faros_phase01_'.$mode;
    $user = 'faros_p01_'.$mode;
    $owned = $db->query("SELECT COUNT(*) FROM information_schema.TRIGGERS WHERE TRIGGER_SCHEMA='$schema' AND SUBSTRING_INDEX(DEFINER,'@',1)='$user'");
    if (! $owned || (int) $owned->fetch_row()[0] !== 0) {
        fwrite(STDERR, "Runtime-owned triggers must be moved to a separate verified definer before any grant is revoked.\n");
        exit(1);
    }
}
foreach ($targets as $mode) {
    $schema = 'faros_phase01_'.$mode;
    $user = 'faros_p01_'.$mode;
    $result = $db->query("SELECT PRIVILEGE_TYPE FROM information_schema.SCHEMA_PRIVILEGES WHERE TABLE_SCHEMA='$schema' AND GRANTEE=CONCAT(CHAR(39),'$user',CHAR(39),'@',CHAR(39),'127.0.0.1',CHAR(39))");
    if (! $result) {
        exit(1);
    }
    while ($row = $result->fetch_assoc()) {
        $privilege = $row['PRIVILEGE_TYPE'];
        if (in_array($privilege, ['CREATE', 'ALTER', 'DROP', 'INDEX', 'REFERENCES', 'TRIGGER'], true) && ! $db->query("REVOKE $privilege ON `$schema`.* FROM '$user'@'127.0.0.1'")) {
            fwrite(STDERR, "Unable to revoke a runtime DDL privilege.\n");
            exit(1);
        }
    }
}
echo "FAROS runtime local/testing DDL privileges removed; use scripts/migrate-faros-local.php for migrations.\n";
