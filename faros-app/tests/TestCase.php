<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    public function createApplication()
    {
        $app = parent::createApplication();
        // Unconditional: cached local config must be rejected even if it masks APP_ENV=testing.
        \App\Services\TestDatabaseGuard::assertSafe(
            $app->environment(),
            config('database.connections.'.config('database.default')),
            $app->configurationIsCached(),
        );

        // Historical test fixtures occupy the isolated QA partition only.
        $app['config']->set('faros.data_partition', 'Testing');

        return $app;
    }
}
