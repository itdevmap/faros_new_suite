<?php

// Explicit one-time development setup. Credentials never go to stdout or shell arguments.
$mode = $argv[1] ?? null;
if (PHP_SAPI !== 'cli' || count($argv) !== 2 || ! in_array($mode, ['--initialize-local', '--initialize-stabilization-qa', '--initialize-stabilization-e2e'], true)) {
    fwrite(STDERR, "Usage: php scripts/setup-faros-local.php --initialize-local|--initialize-stabilization-qa|--initialize-stabilization-e2e\n");
    exit(1);
}

$app = dirname(__DIR__).'/faros-app';
if (! is_file($app.'/vendor/autoload.php')) {
    fwrite(STDERR, "Install Composer dependencies in faros-app first.\n");
    exit(1);
}
$targets = match ($mode) {
    '--initialize-local' => [
        ['faros_phase01_local', 'faros_p01_local', '.env.example', '.env'],
        ['faros_phase01_testing', 'faros_p01_testing', '.env.testing.example', '.env.testing'],
    ],
    '--initialize-stabilization-qa' => [['faros_stabilization_testing', 'faros_stabilization_qa', '.env.testing.example', '.env.stabilization-qa']],
    '--initialize-stabilization-e2e' => [['faros_stabilization_e2e_testing', 'faros_stabilization_e2e', '.env.testing.example', '.env.stabilization-e2e']],
};

mysqli_report(MYSQLI_REPORT_OFF);
$db = @new mysqli('127.0.0.1', getenv('FAROS_SETUP_ADMIN_USER') ?: 'root', getenv('FAROS_SETUP_ADMIN_PASSWORD') ?: '', '', 3306);
if ($db->connect_errno || ! str_starts_with($db->server_info, '8.')) {
    fwrite(STDERR, "A local MySQL 8 administrator on 127.0.0.1:3306 is required; nothing initialized.\n");
    exit(1);
}

foreach ($targets as [$schema, $username, $template, $envFile]) {
    $exists = $db->query("SELECT SCHEMA_NAME FROM information_schema.SCHEMATA WHERE SCHEMA_NAME = '$schema'");
    $account = $db->query("SELECT User FROM mysql.user WHERE User = '$username'");
    if (! $exists || ! $account || $exists->num_rows || $account->num_rows || file_exists($app.'/'.$envFile)) {
        fwrite(STDERR, "Target FAROS schema, account, or configuration already exists or cannot be checked.\n");
        exit(1);
    }
}

$createdSchemas = [];
$createdUsers = [];
$createdFiles = [];
try {
    mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);
    foreach ($targets as [$schema, $username, $template, $envFile]) {
        $password = bin2hex(random_bytes(32));
        $db->query("CREATE DATABASE `$schema` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
        $createdSchemas[] = $schema;
        $db->query("CREATE USER '$username'@'127.0.0.1' IDENTIFIED BY '$password'");
        $createdUsers[] = $username;
        $db->query("GRANT SELECT, INSERT, UPDATE, DELETE ON `$schema`.* TO '$username'@'127.0.0.1'");
        $env = file_get_contents($app.'/'.$template);
        $values = ['APP_KEY' => 'base64:'.base64_encode(random_bytes(32)), 'DB_DATABASE' => $schema, 'DB_USERNAME' => $username, 'DB_PASSWORD' => $password];
        foreach ($values as $name => $value) {
            $env = preg_replace('/^'.preg_quote($name, '/').'=.*/m', $name.'='.$value, $env);
        }
        $path = $app.'/'.$envFile;
        $stream = fopen($path, 'xb');
        if ($stream === false) {
            throw new RuntimeException('Unable to create local configuration.');
        }
        $createdFiles[] = $path;
        try {
            chmod($path, 0600);
            if (fwrite($stream, $env) !== strlen($env)) {
                throw new RuntimeException('Unable to save local configuration.');
            }
        } finally {
            fclose($stream);
        }
    }
    echo "Created isolated FAROS development/testing databases and local configuration. No users or business data seeded.\n";
} catch (Throwable $error) {
    // These targets were absent at preflight and have not been used by the application yet.
    foreach (array_reverse($createdUsers) as $user) {
        $db->query("DROP USER IF EXISTS '$user'@'127.0.0.1'");
    }
    foreach (array_reverse($createdSchemas) as $schema) {
        $db->query("DROP DATABASE IF EXISTS `$schema`");
    }
    foreach ($createdFiles as $path) {
        unlink($path);
    }
    fwrite(STDERR, "Local initialization failed; newly created empty targets were rolled back. No credentials printed.\n");
    exit(1);
}
