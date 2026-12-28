<?php

namespace Tests\Unit;

use App\Models\User;
use App\Services\AccessControl;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Container\Container;
use Illuminate\Database\DatabaseManager;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Facade;
use Mockery;
use PHPUnit\Framework\TestCase;

class ReadPublicationLockTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $app = new Container;
        Container::setInstance($app);
        Facade::setFacadeApplication($app);
        Facade::clearResolvedInstances();
        DB::swap(Mockery::mock(DatabaseManager::class));
    }

    protected function tearDown(): void
    {
        Mockery::close();
        Facade::clearResolvedInstances();
        Facade::setFacadeApplication(null);
        Container::setInstance(null);
        parent::tearDown();
    }

    private function expectSharedAccessLocks(): void
    {
        DB::shouldReceive('transactionLevel')->once()->andReturn(1);
        foreach (['users', 'user_roles', 'roles', 'companies', 'user_company_access'] as $table) {
            $query = Mockery::mock(Builder::class);
            DB::shouldReceive('table')->once()->with($table)->andReturn($query);
            $query->shouldReceive('where', 'whereIn', 'orderBy')->andReturnSelf();
            $query->shouldReceive('sharedLock')->once()->andReturnSelf();
            $query->shouldNotReceive('lockForUpdate');
            $query->shouldReceive('first')->andReturn((object) ['id' => 4]);
            $query->shouldReceive('pluck')->with('role_id')->andReturn(collect([9]));
            $query->shouldReceive('get')->andReturn(collect());
        }
    }

    private function access(bool $allowed): AccessControl
    {
        return new class($allowed) extends AccessControl
        {
            public array $checked = [];

            public function __construct(private bool $allowed) {}

            public function allows(User $user, string $code, ?int $companyId = null): bool
            {
                $this->checked = [$user->id, $code, $companyId];

                return $this->allowed;
            }
        };
    }

    public function test_derived_publication_holds_shared_locks_and_rechecks_exact_permission(): void
    {
        $this->expectSharedAccessLocks();
        $access = $this->access(true);
        $access->lockForReadPublication((new User)->forceFill(['id' => 4]), 'ar.reconcile', 1);
        $this->assertSame([4, 'ar.reconcile', 1], $access->checked);
    }

    public function test_revoked_permission_still_cancels_publication(): void
    {
        $this->expectSharedAccessLocks();
        $this->expectException(AuthorizationException::class);
        $this->access(false)->lockForReadPublication((new User)->forceFill(['id' => 4]), 'ap.reconcile', 1);
    }

    public function test_publication_lock_cannot_run_outside_a_transaction(): void
    {
        DB::shouldReceive('transactionLevel')->once()->andReturn(0);
        DB::shouldNotReceive('table');
        $this->expectException(\LogicException::class);
        $this->access(true)->lockForReadPublication((new User)->forceFill(['id' => 4]), 'ar.reconcile', 1);
    }
}
