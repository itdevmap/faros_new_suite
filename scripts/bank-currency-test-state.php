<?php
// Read-only diagnosis of this isolated testing connection's wait state; no SQL text.
require __DIR__.'/../faros-app/vendor/autoload.php';
$app=require __DIR__.'/../faros-app/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
App\Services\TestDatabaseGuard::assertSafe($app->environment(),config('database.connections.mysql'),$app->configurationIsCached());
Illuminate\Support\Facades\DB::statement('SET SESSION TRANSACTION READ ONLY');
echo json_encode(Illuminate\Support\Facades\DB::select('SELECT COMMAND AS command, STATE AS state, TIME AS seconds FROM information_schema.PROCESSLIST WHERE DB = DATABASE() AND ID <> CONNECTION_ID()'),JSON_PRETTY_PRINT).PHP_EOL;
