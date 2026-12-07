<?php

// Explicit one-time development setup. Credentials never go to stdout or shell arguments.
if (PHP_SAPI !== 'cli' || ! in_array('--initialize-local', $argv, true)) {
    fwrite(STDERR, "Run: php scripts/setup-faros-local.php --initialize-local\n");
    exit(1);
}

$app = dirname(__DIR__).'/faros-app';
if (! is_file($app.'/vendor/autoload.php')) {
    fwrite(STDERR, "Install Composer dependencies in faros-app first.\n");
    exit(1);
}
if (is_file($app.'/.env') || is_file($app.'/.env.testing')) {
    fwrite(STDERR, "Refusing to overwrite existing local configuration. See the foundation guide.\n");
    exit(1);
}

mysqli_report(MYSQLI_REPORT_OFF);
$db = @new mysqli('127.0.0.1', getenv('FAROS_SETUP_ADMIN_USER') ?: 'root', getenv('FAROS_SETUP_ADMIN_PASSWORD') ?: '', '', 3307);
if ($db->connect_errno || ! str_starts_with($db->server_info, '8.')) {
    fwrite(STDERR, "A local MySQL 8 administrator on 127.0.0.1:3307 is required; nothing initialized.\n");
    exit(1);
}

$targets = ['local' => 'faros_phase01_local', 'testing' => 'faros_phase01_testing'];
$users = ['local' => 'faros_p01_local', 'testing' => 'faros_p01_testing'];
foreach ($targets as $mode => $schema) {
    $exists = $db->query("SELECT SCHEMA_NAME FROM information_schema.SCHEMATA WHERE SCHEMA_NAME = '$schema'");
    $account = $db->query("SELECT User FROM mysql.user WHERE User = '{$users[$mode]}'");
    if (! $exists || ! $account || $exists->num_rows || $account->num_rows) {
        fwrite(STDERR, "Target FAROS schema/account already exists or cannot be checked; refusing changes.\n");
        exit(1);
    }
}

$createdSchemas = [];
$createdUsers = [];
try {
    mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);
    foreach ($targets as $mode => $schema) {
        $password = bin2hex(random_bytes(32));
        $username = $users[$mode];
        $db->query("CREATE DATABASE `$schema` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
        $createdSchemas[] = $schema;
        $db->query("CREATE USER '$username'@'127.0.0.1' IDENTIFIED BY '$password'");
        $createdUsers[] = $username;
        $db->query("GRANT SELECT, INSERT, UPDATE, DELETE, CREATE, ALTER, DROP, INDEX, REFERENCES ON `$schema`.* TO '$username'@'127.0.0.1'");
        $env = file_get_contents($app.($mode === 'local' ? '/.env.example' : '/.env.testing.example'));
        $values = ['APP_KEY' => 'base64:'.base64_encode(random_bytes(32)), 'DB_USERNAME' => $username, 'DB_PASSWORD' => $password];
        foreach ($values as $name => $value) {
            $env = preg_replace('/^'.preg_quote($name, '/').'=.*/m', $name.'='.$value, $env);
        }
        $path = $app.($mode === 'local' ? '/.env' : '/.env.testing');
        if (file_put_contents($path, $env, LOCK_EX) === false) {
            throw new RuntimeException('Unable to save local configuration.');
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
    foreach (['/.env', '/.env.testing'] as $suffix) {
        if (is_file($app.$suffix)) {
            unlink($app.$suffix);
        }
    }
    fwrite(STDERR, "Local initialization failed; newly created empty targets were rolled back. No credentials printed.\n");
    exit(1);
}
