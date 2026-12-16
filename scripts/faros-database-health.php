<?php

/** Local startup probe. Never print credentials, SQL, provider messages or tokens. */
if (PHP_SAPI !== 'cli') { exit(2); }
$mode = null;
foreach ($argv as $arg) { if (preg_match('/^--environment=(local|testing)$/D', $arg, $m)) { $mode = $m[1]; } }
if ($mode === null) { echo json_encode(['status'=>'FAILED','reason'=>'EXPLICIT_ENVIRONMENT_REQUIRED']).PHP_EOL; exit(2); }
putenv('APP_ENV='.$mode); $_ENV['APP_ENV'] = $_SERVER['APP_ENV'] = $mode;
try {
    require __DIR__.'/../faros-app/vendor/autoload.php';
    $app = require __DIR__.'/../faros-app/bootstrap/app.php';
    $app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
    $c = config('database.connections.mysql');
    if ($app->configurationIsCached() || $app->environment() !== $mode || config('database.default') !== 'mysql'
        || $c['host'] !== '127.0.0.1' || (int) $c['port'] !== 3307 || !empty($c['url']) || !empty($c['unix_socket'])
        || $c['database'] !== 'faros_phase01_'.$mode || $c['username'] !== 'faros_p01_'.$mode) {
        throw new DomainException('EXACT_LOCAL_DATABASE_REQUIRED');
    }
    if (in_array('--configuration-only', $argv, true)) {
        echo json_encode(['status'=>'CONFIGURED','environment'=>$mode,'port'=>3307]).PHP_EOL; exit(0);
    }
    $pdo = new PDO('mysql:host=127.0.0.1;port=3307;dbname='.$c['database'].';charset=utf8mb4', $c['username'], $c['password'],
        [PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION, PDO::ATTR_TIMEOUT=>2]);
    $row = $pdo->query('SELECT VERSION() AS version, DATABASE() AS db')->fetch(PDO::FETCH_ASSOC);
    if (!str_starts_with($row['version'], '8.') || $row['db'] !== $c['database']) { throw new DomainException('MYSQL8_SCHEMA_REQUIRED'); }
    echo json_encode(['status'=>'READY','environment'=>$mode,'port'=>3307,'mysql_major'=>8]).PHP_EOL;
} catch (Throwable $error) {
    $reason = $error instanceof DomainException ? $error->getMessage() : 'DATABASE_CONFIGURATION_UNAVAILABLE';
    if ($error instanceof PDOException) {
        $code = (int) ($error->errorInfo[1] ?? $error->getCode());
        $reason = in_array($code, [1044,1045], true) ? 'DATABASE_AUTHENTICATION_FAILED'
            : ($code === 1049 ? 'DATABASE_SCHEMA_UNAVAILABLE' : 'DATABASE_CONNECTION_UNAVAILABLE');
    }
    echo json_encode(['status'=>'FAILED','reason'=>$reason]).PHP_EOL; exit(1);
}
