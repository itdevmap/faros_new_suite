<?php

namespace Tests\Support;

use Illuminate\Config\Repository;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Encryption\Encrypter;
use Illuminate\Foundation\Application;
use Illuminate\Support\Facades\Facade;

/** Pure algorithm tests: no Laravel bootstrap, database, HTTP or queue. */
trait IsolatedAlgorithmApplication
{
    protected function setUp(): void
    {
        $app = new Application(dirname(__DIR__, 2));
        $app->instance('env', 'unit');
        $app->instance('config', new Repository([
            'bank_matching' => require dirname(__DIR__, 2).'/config/bank_matching.php',
        ]));
        $app->instance('encrypter', new Encrypter(str_repeat('x', 32), 'AES-256-CBC'));
        Facade::clearResolvedInstances();
        Facade::setFacadeApplication($app);
    }

    protected function tearDown(): void
    {
        Model::encryptUsing(null);
        Facade::clearResolvedInstances();
        Facade::setFacadeApplication(null);
        Application::setInstance(null);
    }
}
