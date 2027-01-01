<?php

namespace Tests\Unit;

use App\Models\User;
use App\Services\Closing\ClosingAccess;
use App\Services\Closing\ClosingDisplay;
use App\Services\Reconciliation\BankDisplayReadScope;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Cache\CacheManager;
use Illuminate\Config\Repository;
use Illuminate\Container\Container;
use Illuminate\Encryption\Encrypter;
use Illuminate\Foundation\Application;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Facade;
use PHPUnit\Framework\TestCase;

class ClosingPendingPollTest extends TestCase
{
    private User $actor;

    private array $input = ['tab' => 'cash-flow', 'start_month' => '2026-11', 'end_month' => '2026-11', 'currency' => 'IDR'];

    private array $scope = ['ids' => [1], 'environment' => 'Production', 'source_id' => 2];

    private ClosingAccess $access;

    private ClosingDisplay $display;

    protected function setUp(): void
    {
        parent::setUp();
        $app = new Application(dirname(__DIR__, 2));
        $app->instance('env', 'testing');
        $app->instance('config', new Repository(['cache' => ['stores' => ['file' => ['driver' => 'array']]]]));
        Facade::setFacadeApplication($app);
        Facade::clearResolvedInstances();
        Cache::swap(new CacheManager($app));
        Crypt::swap(new Encrypter(str_repeat('x', 32), 'AES-256-CBC'));
        $this->actor = (new User)->forceFill(['id' => 4]);
        $this->access = new class extends ClosingAccess
        {
            public bool $denied = false;

            public int $checks = 0;

            public function authorize(User $actor, string $tab, array $ids, bool $detail = false): void
            {
                $this->checks++;
                if ($this->denied) {
                    throw new AuthorizationException;
                }
            }
        };
        $app->instance(ClosingAccess::class, $this->access);
        $this->display = new class extends ClosingDisplay
        {
            public int $freshReads = 0;

            public function remember(User $actor, array $input, array $scope): void
            {
                $this->rememberPending($actor, $input, $scope, str_repeat('a', 64));
            }

            public function read(User $actor, array $input, array $scope, string $kind = 'report', array $filter = [], bool $prepare = false, ?string $expected = null): array
            {
                $this->freshReads++;

                return ['status' => 'FRESH_SOURCE_CHECK'];
            }
        };
        $this->display->remember($this->actor, $this->input, $this->scope);
    }

    protected function tearDown(): void
    {
        Facade::clearResolvedInstances();
        Facade::setFacadeApplication(null);
        Container::setInstance(null);
        parent::tearDown();
    }

    public function test_active_pending_work_returns_only_progress_after_fresh_authorization(): void
    {
        Cache::store('file')->put('faros:closing:display:'.str_repeat('a', 64).':progress', Crypt::encryptString(json_encode([
            'phase' => 'SOURCE_PREPARATION', 'progress' => ['ready' => 8, 'total' => 80],
        ])), 60);
        $result = $this->display->poll($this->actor, $this->input, $this->scope);
        $this->assertSame('PREPARING', $result['status']);
        $this->assertNull($result['value']);
        $this->assertSame(8, $result['progress']['ready']);
        $this->assertSame(0, $this->display->freshReads);
        $this->assertSame(1, $this->access->checks);
    }

    public function test_terminal_cache_presence_always_rechecks_full_source_before_returning_data(): void
    {
        Cache::store('file')->put('faros:closing:display:'.str_repeat('a', 64), 'old report bytes', 60);
        $this->assertSame('FRESH_SOURCE_CHECK', $this->display->poll($this->actor, $this->input, $this->scope)['status']);
        $this->assertSame(1, $this->display->freshReads);
    }

    public function test_other_actor_source_or_period_cannot_reuse_pending_hint(): void
    {
        $other = (new User)->forceFill(['id' => 5]);
        $this->display->poll($other, $this->input, $this->scope);
        $this->display->poll($this->actor, $this->input, array_replace($this->scope, ['source_id' => 3]));
        $this->display->poll($this->actor, array_replace($this->input, ['end_month' => '2026-10']), $this->scope);
        config(['database.connections.mysql.database' => 'another_synthetic_database']);
        $this->display->poll($this->actor, $this->input, $this->scope);
        $this->assertSame(4, $this->display->freshReads);
    }

    public function test_expired_or_tampered_hint_falls_back_to_source_read(): void
    {
        $method = new \ReflectionMethod(ClosingDisplay::class, 'pendingKey');
        $key = $method->invoke($this->display, $this->actor, $this->input, $this->scope);
        foreach ([Crypt::encryptString(json_encode(['key' => $key, 'version' => str_repeat('a', 64), 'at' => time() - 61])), 'tampered'] as $raw) {
            Cache::store('file')->put($key, $raw, 60);
            $this->assertSame('FRESH_SOURCE_CHECK', $this->display->poll($this->actor, $this->input, $this->scope)['status']);
        }
    }

    public function test_permission_revocation_is_checked_before_pending_cache(): void
    {
        $this->access->denied = true;
        $this->expectException(AuthorizationException::class);
        $this->display->poll($this->actor, $this->input, $this->scope);
    }

    private function preparationReader(string $mode): ClosingDisplay
    {
        config(['closing.async_display' => true, 'closing.publication_preparation' => true]);

        return new class($mode) extends ClosingDisplay
        {
            public function __construct(private string $mode) {}

            protected function preparePublications(User $actor, array $input, array $scope, string $kind, array $filter, string $version): ?array
            {
                if ($this->mode === 'failed') {
                    throw new \DomainException('SYNTHETIC_PREPARATION_FAILED');
                }

                return $this->mode === 'pending' ? ['phase' => 'SOURCE_PREPARATION', 'progress' => ['ready' => 24, 'total' => 80]] : null;
            }
        };
    }

    public function test_pending_source_preparation_does_not_scan_complete_report_metadata_or_return_values(): void
    {
        $result = $this->preparationReader('pending')->read($this->actor, $this->input, $this->scope, 'report', [], true, str_repeat('b', 64));
        $this->assertSame('PREPARING', $result['status']);
        $this->assertNull($result['value']);
        $this->assertSame(['ready' => 24, 'total' => 80], $result['progress']);
    }

    public function test_advisory_ready_and_failure_both_require_canonical_source_checks(): void
    {
        app()->instance(BankDisplayReadScope::class, new class extends BankDisplayReadScope
        {
            public function run(callable $read, int $attempts = 3): mixed
            {
                throw new \LogicException('CANONICAL_SOURCE_CHECK_REQUIRED');
            }
        });
        foreach (['ready', 'failed'] as $mode) {
            try {
                $this->preparationReader($mode)->read($this->actor, $this->input, $this->scope, 'report', [], true, str_repeat('b', 64));
                $this->fail('Advisory state bypassed canonical validation.');
            } catch (\LogicException $error) {
                $this->assertSame('CANONICAL_SOURCE_CHECK_REQUIRED', $error->getMessage());
            }
        }
    }
}
