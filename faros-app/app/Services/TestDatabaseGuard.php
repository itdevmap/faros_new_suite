<?php

namespace App\Services;

use LogicException;

final class TestDatabaseGuard
{
    public static function assertSafe(string $environment, array $connection, bool $configurationCached): void
    {
        if ($environment !== 'testing'
            || $configurationCached
            || ($connection['driver'] ?? '') !== 'mysql'
            || ($connection['host'] ?? '') !== '127.0.0.1'
            || (int) ($connection['port'] ?? 0) !== 3307
            || ($connection['database'] ?? '') !== 'faros_phase01_testing'
            || ($connection['username'] ?? '') !== 'faros_p01_testing'
            || ! empty($connection['url'])) {
            throw new LogicException('Unsafe test database target. Use the isolated FAROS MySQL testing configuration without cached config or DB_URL.');
        }
    }
}
