<?php

namespace Tests\Unit;

use App\Jobs\WarmClosingDisplay;
use App\Models\User;
use App\Services\AccessControl;
use App\Services\Closing\ClosingAccess;
use App\Services\Closing\ClosingDisplay;
use App\Services\Closing\ClosingSelection;
use App\Services\Closing\ClosingSource;
use App\Services\Reconciliation\DisplayRuntime;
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
        $selection = \Mockery::mock(ClosingSelection::class);
        $selection->shouldReceive('load')->andReturn(['members' => [['metadata_only' => true]], 'issues' => []])->byDefault();
        app()->instance(ClosingSelection::class, $selection);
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

    public function test_known_missing_prerequisite_returns_incomplete_without_payload_queue_or_worker(): void
    {
        $selection = \Mockery::mock(ClosingSelection::class);
        $selection->shouldReceive('load')->once()->andReturn(['members' => [], 'issues' => [['company' => 'SYNTHETIC', 'code' => 'REPORT_CASH_FLOW_MAPPING_REQUIRED']]]);
        app()->instance(ClosingSelection::class, $selection);
        $source = \Mockery::mock(ClosingSource::class);
        $source->shouldNotReceive('load');
        app()->instance(ClosingSource::class, $source);
        $runtime = \Mockery::mock(DisplayRuntime::class);
        $runtime->shouldNotReceive('ensure');
        app()->instance(DisplayRuntime::class, $runtime);
        $r = app(ClosingDisplay::class)->read($this->actor, array_replace($this->input, ['tab' => 'cash-flow']), $this->scope);
        $this->assertSame('READY', $r['status']);
        $this->assertTrue($r['prerequisites_incomplete']);
        $this->assertFalse($r['value']['cfReady']);
        $this->assertNull($r['value']['netCash']);
        Queue::assertNothingPushed();
    }

    public function test_partial_trend_remains_async_while_incomplete_statement_skips_the_queue(): void
    {
        $selection = \Mockery::mock(ClosingSelection::class);
        $selection->shouldReceive('load')->andReturn(['members' => [['metadata_only' => true]], 'issues' => [['company' => 'SYNTHETIC_OTHER', 'code' => 'SOURCE_MISSING']]]);
        app()->instance(ClosingSelection::class, $selection);
        $r = app(ClosingDisplay::class)->read($this->actor, $this->input, $this->scope);
        $this->assertSame('READY', $r['status']);
        $this->assertNull($r['value']['metrics']['revenue']);
        Queue::assertNothingPushed();
        $input = array_replace($this->input, ['tab' => 'coa-trend']);
        $this->assertSame('PREPARING', app(ClosingDisplay::class)->read($this->actor, $input, $this->scope)['status']);
        Queue::assertPushed(WarmClosingDisplay::class);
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

    public function test_company_report_reuse_outlasts_fifteen_minutes_but_expires_at_four_hours(): void
    {
        $v = $this->version(); $key = 'faros:closing:display:'.$v;
        $value = ['version' => $v, 'status' => 'READY', 'value' => ['fixture' => 'Synthetic company report'], 'verified_at' => time() - 3600];
        Cache::store('file')->put($key, Crypt::encryptString(json_encode($value)), 900);
        $this->assertSame($value, app(ClosingDisplay::class)->read($this->actor, $this->input, $this->scope));
        Queue::assertNothingPushed();
        $value['verified_at'] = time() - 14401;
        Cache::store('file')->put($key, Crypt::encryptString(json_encode($value)), 900);
        $this->assertSame('PREPARING', app(ClosingDisplay::class)->read($this->actor, $this->input, $this->scope)['status']);
        Queue::assertPushed(WarmClosingDisplay::class);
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

    public function test_trend_selection_and_mode_reuse_verified_series_without_reading_source_or_queueing(): void
    {
        $this->input = array_replace($this->input, ['tab' => 'coa-trend', 'coa' => ['A'], 'trend_mode' => 'consolidated']);
        $v = $this->version(); $display = app(ClosingDisplay::class);
        $other = array_replace($this->input, ['coa' => ['B'], 'trend_mode' => 'sbu']);
        $this->assertSame($v, $display->version($this->actor, $other, $this->scope, 'report', []));
        $this->assertNotSame($display->version($this->actor, $this->input, $this->scope, 'detail', ['target' => 'A']), $display->version($this->actor, $other, $this->scope, 'detail', ['target' => 'A']));
        $this->assertNotSame($v, $display->version($this->actor, array_replace($other, ['currency' => 'USD']), $this->scope, 'report', []));
        $report = ['catalog' => ['A' => ['name' => 'Synthetic A'], 'B' => ['name' => 'Synthetic B']], 'issues' => [],
            'series' => ['A' => [1 => ['2026-11' => '12.3456']], 'B' => [1 => ['2026-11' => '-0.000001']]],
            'matrix' => [1 => ['A' => ['amount' => '12.3456'], 'B' => ['amount' => '-0.000001']]]];
        $cache = Cache::store('file'); $key = 'faros:closing:display:'.$v;
        $cache->put($key, Crypt::encryptString(json_encode(['version' => $v, 'status' => 'READY', 'value' => $report, 'verified_at' => time()])), 900);
        $this->mock(ClosingSource::class)->shouldNotReceive('load');
        $r = $display->read($this->actor, $other, $this->scope);
        $this->assertSame('READY', $r['status']);
        $this->assertSame(['B' => $report['series']['B']], $r['value']['series']);
        $this->assertSame(['B' => $report['matrix'][1]['B']], $r['value']['matrix'][1]);
        $this->assertCount(2, $r['value']['catalog']);
        $this->assertSame($report, json_decode(Crypt::decryptString($cache->get($key)), true)['value']);
        Queue::assertNothingPushed();
        try { $display->read($this->actor, array_replace($other, ['coa' => ['FOREIGN']]), $this->scope); $this->fail('Foreign COA accepted'); }
        catch (\DomainException $e) { $this->assertSame('COA_SELECTION_UNAVAILABLE', $e->getMessage()); }
        $this->assertSame('READY', $display->read($this->actor, $this->input, $this->scope)['status']);
        $acl = \Mockery::mock(ClosingAccess::class);
        $acl->shouldReceive('authorize')->once()->andThrow(new AuthorizationException('Revoked synthetic trend access'));
        app()->instance(ClosingAccess::class, $acl);
        $this->expectException(AuthorizationException::class);
        $display->read($this->actor, $other, $this->scope);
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
