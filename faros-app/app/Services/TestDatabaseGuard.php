<?php

namespace App\Services;

use LogicException;

final class TestDatabaseGuard
{
    private const TARGETS = [
        'faros_phase01_testing' => 'faros_p01_testing',
        'faros_stabilization_testing' => 'faros_stabilization_qa',
        'faros_stabilization_e2e_testing' => 'faros_stabilization_e2e',
    ];

    public static function isIsolatedDatabase(?string $name): bool
    {
        return $name !== null && isset(self::TARGETS[$name]);
    }

    public static function assertSafe(string $environment, array $connection, bool $configurationCached): void
    {
        $expectedUser = self::TARGETS[$connection['database'] ?? ''] ?? null;
        if ($environment !== 'testing'
            || $configurationCached
            || ($connection['driver'] ?? '') !== 'mysql'
            || ($connection['host'] ?? '') !== '127.0.0.1'
            || (int) ($connection['port'] ?? 0) !== 3306
            || $expectedUser === null
            || ($connection['username'] ?? '') !== $expectedUser
            || ! empty($connection['url'])
            || ! empty($connection['unix_socket'])) {
            throw new LogicException('Unsafe test database target. Use the isolated FAROS MySQL testing configuration without cached config or DB_URL.');
        }
    }
}
