<?php

// Isolated synthetic probe, never queries SAP or business data.
if (PHP_SAPI !== 'cli') { exit(1); }
putenv('APP_ENV=testing'); $_ENV['APP_ENV'] = $_SERVER['APP_ENV'] = 'testing';
require dirname(__DIR__).'/faros-app/vendor/autoload.php';
$app = require dirname(__DIR__).'/faros-app/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
App\Services\TestDatabaseGuard::assertSafe(app()->environment(), config('database.connections.mysql'), app()->configurationIsCached());
$baseline = memory_get_usage(true);
$buffer = new App\Services\Sap\SapSnapshotBuffer;
$buffer->beginObject('Invoices');
$row = ['DocEntry' => 1, 'DocTotal' => '9999999999999999.1234', 'Text' => 'SYNTHETIC_PRIVATE_'.str_repeat('x', 12000)];
for ($i = 0; $i < 4000; $i++) {
    $row['DocEntry'] = $i + 1;
    $buffer->append($row);
}
$handle = (new ReflectionProperty($buffer, 'stream'))->getValue($buffer);
$path = stream_get_meta_data($handle)['uri'];
rewind($handle);
$encrypted = !str_contains(fgets($handle), 'SYNTHETIC_PRIVATE_');
$count = 0; $exact = true;
foreach ($buffer->rows() as $item) {
    $count++;
    $exact = $exact && $item['row']['DocTotal'] === '9999999999999999.1234';
}
$buffer->close();
$extra = memory_get_peak_usage(true) - $baseline;
$guard = null;
try {
    App\Support\DecimalJson::decode('{"value":[{"Text":"'.str_repeat('a', 3 * 1024 * 1024).'"}]}');
} catch (DomainException $error) {
    $guard = $error->getMessage();
}
echo json_encode(['rows' => $count, 'encrypted_on_disk' => $encrypted, 'temp_deleted' => !is_file($path), 'decimal_exact' => $exact, 'additional_peak_bytes' => $extra, 'oversized_decode' => $guard], JSON_THROW_ON_ERROR);
