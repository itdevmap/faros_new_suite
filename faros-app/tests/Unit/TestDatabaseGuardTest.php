<?php

namespace Tests\Unit;

use App\Services\TestDatabaseGuard;
use LogicException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class TestDatabaseGuardTest extends TestCase
{
    private static function safe(): array
    {
        return ['driver' => 'mysql', 'host' => '127.0.0.1', 'port' => 3306, 'database' => 'faros_phase01_testing', 'username' => 'faros_p01_testing', 'url' => null];
    }

    public function test_accepts_only_the_dedicated_mysql_target(): void
    {
        TestDatabaseGuard::assertSafe('testing', self::safe(), false);
        $this->addToAssertionCount(1);
        TestDatabaseGuard::assertSafe('testing', array_replace(self::safe(), ['database' => 'faros_stabilization_testing', 'username' => 'faros_stabilization_qa']), false);
        $this->addToAssertionCount(1);
    }

    public static function unsafeTargets(): array
    {
        return [
            'development database' => ['database', 'faros_phase01_local'],
            'unexpected database' => ['database', 'production'],
            'mismatched QA runtime account' => ['database', 'faros_stabilization_e2e_testing'],
            'admin credential' => ['username', 'root'],
            'other server' => ['host', '192.0.2.1'],
            'wrong mysql port' => ['port', 3307],
            'sqlite fallback' => ['driver', 'sqlite'],
            'url override' => ['url', 'mysql://example.invalid/testing'],
            'socket override' => ['unix_socket', '/tmp/other-mysql.sock'],
        ];
    }

    #[DataProvider('unsafeTargets')]
    public function test_rejects_unsafe_database_configuration(string $field, mixed $value): void
    {
        $connection = self::safe();
        $connection[$field] = $value;
        $this->expectException(LogicException::class);
        TestDatabaseGuard::assertSafe('testing', $connection, false);
    }

    public function test_refuses_cached_configuration(): void
    {
        $this->expectException(LogicException::class);
        TestDatabaseGuard::assertSafe('testing', self::safe(), true);
    }

    public function test_refuses_a_non_testing_environment(): void
    {
        $this->expectException(LogicException::class);
        TestDatabaseGuard::assertSafe('local', self::safe(), false);
    }
}
