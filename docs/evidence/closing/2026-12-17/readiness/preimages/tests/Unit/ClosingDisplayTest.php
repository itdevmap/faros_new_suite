<?php

namespace Tests\Unit;

use App\Jobs\WarmClosingDisplay;
use App\Models\User;
use App\Services\AccessControl;
use App\Services\Closing\ClosingAccess;
use App\Services\Closing\ClosingDisplay;
use App\Services\Closing\ClosingSource;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

/** Disposable-cache contracts; no user, permission, audit or source rows are written. */
class ClosingDisplayTest extends TestCase
{
    private User $actor;

    private array $input;

    private array $scope;

    private array $keys = [];

    protected function setUp(): void
    {
        parent::setUp();
        Queue::fake();
        config(['closing.async_display' => true, 'queue.default' => 'database']);
        $this->actor = (new User)->forceFill(['id' => 2147483000]);
        $this->scope = ['ids' => [2147483000], 'environment' => 'Testing', 'source_id' => null];
        $this->input = ['tab' => 'profit-loss', 'company_ids' => $this->scope['ids'], 'start' => '2026-11-01', 'end' => '2026-11-30', 'currency' => 'IDR', 'coa' => [], 'fixture_nonce' => bin2hex(random_bytes(8))];
        $acl = \Mockery::mock(ClosingAccess::class);
        $acl->shouldReceive('authorize')->byDefault();
        app()->instance(ClosingAccess::class, $acl);
        $access = \Mockery::mock(AccessControl::class);
        $access->shouldReceive('permissionCodes')->andReturn(['closing.view', 'closing.profit_loss.view']);
        app()->instance(AccessControl::class, $access);
    }

    protected function tearDown(): void
    {
        foreach ($this->keys as $version) {
            Cache::store('file')->forget('faros:closing:display:'.$version);
            Cache::store('file')->forget('laravel_unique_job:App\\Jobs\\WarmClosingDisplay:'.$version);
        }
        parent::tearDown();
    }

    private function version(): string
    {
        $v = app(ClosingDisplay::class)->version($this->actor, $this->input, $this->scope, 'report', []);
        $this->keys[] = $v;

        return $v;
    }

    public function test_cold_read_is_lightweight_and_dispatches_only_exact_scope(): void
    {
        $reader = \Mockery::mock(ClosingSource::class);
        $reader->shouldNotReceive('load');
        app()->instance(ClosingSource::class, $reader);
        $version = $this->version();
        $r = app(ClosingDisplay::class)->read($this->actor, $this->input, $this->scope);
        $this->assertSame('PREPARING', $r['status']);
        Queue::assertPushed(WarmClosingDisplay::class, fn ($job) => $job->scope === $this->scope && $job->actorId === $this->actor->id && $job->input === $this->input && $job->version === $version);
        $this->assertSame('SUPERSEDED', app(ClosingDisplay::class)->read($this->actor, $this->input, $this->scope, 'report', [], true, str_repeat('0', 64))['status']);
        config(['queue.default' => 'sync']);
        $this->assertSame('WORKER_REQUIRED', app(ClosingDisplay::class)->read($this->actor, $this->input, $this->scope)['status']);
    }

    public function test_encrypted_cache_requires_exact_version_and_fresh_clock(): void
    {
        $v = $this->version();
        $key = 'faros:closing:display:'.$v;
        $value = ['version' => $v, 'status' => 'READY', 'value' => ['fixture' => 'Synthetic aggregate'], 'verified_at' => time()];
        Cache::store('file')->put($key, Crypt::encryptString(json_encode($value)), 900);
        $this->assertSame($value, app(ClosingDisplay::class)->read($this->actor, $this->input, $this->scope));
        $this->assertStringNotContainsString('Synthetic aggregate', Cache::store('file')->get($key));
        $value['verified_at'] = time() + 20;
        Cache::store('file')->put($key, Crypt::encryptString(json_encode($value)), 900);
        $this->assertSame('PREPARING', app(ClosingDisplay::class)->read($this->actor, $this->input, $this->scope)['status']);
        Cache::store('file')->put($key, 'tampered encrypted cache', 900);
        $this->assertSame('PREPARING', app(ClosingDisplay::class)->read($this->actor, $this->input, $this->scope)['status']);
    }

    public function test_actor_source_currency_and_mapping_bind_separate_versions(): void
    {
        $v = $this->version();
        $s = app(ClosingDisplay::class);
        $other = (new User)->forceFill(['id' => 2147482999]);
        $this->assertNotSame($v, $s->version($other, $this->input, $this->scope, 'report', []));
        $this->assertNotSame($v, $s->version($this->actor, $this->input, array_replace($this->scope, ['environment' => 'Production']), 'report', []));
        $this->assertNotSame($v, $s->version($this->actor, array_replace($this->input, ['currency' => 'USD']), $this->scope, 'report', []));
        config(['closing.profiles' => ['synthetic_profile_change' => ['evidence_reference' => 'SYNTHETIC']]]);
        $this->assertNotSame($v, $this->version());
        $rulesVersion = $this->version();
        config(['closing.defaults.pl_rules.pl_cost.group' => 'operating_expense']);
        $this->assertNotSame($rulesVersion, $this->version());
        $methodVersion = $this->version();
        config(['closing.defaults.cash_flow.method' => 'indirect']);
        $this->assertNotSame($methodVersion, $this->version());
    }

    public function test_revoked_access_is_checked_before_cached_bytes_are_read(): void
    {
        $v = $this->version();
        Cache::store('file')->put('faros:closing:display:'.$v, Crypt::encryptString(json_encode(['version' => $v, 'status' => 'READY', 'value' => ['fixture' => 'secret aggregate'], 'verified_at' => time()])), 900);
        $acl = \Mockery::mock(ClosingAccess::class);
        $acl->shouldReceive('authorize')->once()->andThrow(new AuthorizationException('Revoked synthetic access'));
        app()->instance(ClosingAccess::class, $acl);
        $this->expectException(AuthorizationException::class);
        app(ClosingDisplay::class)->read($this->actor, $this->input, $this->scope);
    }
}
