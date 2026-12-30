<?php

namespace Tests\Unit;

use App\Models\SapDataSource;
use App\Models\User;
use App\Services\Reconciliation\BankDisplayReadScope;
use App\Services\Reconciliation\BankDisplayResultCache;
use App\Services\Reconciliation\InvoiceBankDisplayCache;
use App\Services\Reconciliation\InvoiceBankWorkspace;
use Illuminate\Cache\CacheManager;
use Illuminate\Contracts\Routing\UrlGenerator;
use Illuminate\Support\Facades\Cache;
use Mockery;
use PHPUnit\Framework\TestCase;
use Tests\Support\IsolatedAlgorithmApplication;

class InvoiceBankDisplayCacheTest extends TestCase
{
    use IsolatedAlgorithmApplication { setUp as private createApplication;
        tearDown as private releaseApplication; }

    protected function setUp(): void
    {
        $this->createApplication();
        config(['cache.stores.file' => ['driver' => 'array']]);
        Cache::swap(new CacheManager(app()));
        $scope = Mockery::mock(BankDisplayReadScope::class);
        $scope->shouldReceive('run')->andReturnUsing(fn ($read) => $read());
        app()->instance(BankDisplayReadScope::class, $scope);
        app()->instance('url', Mockery::mock(UrlGenerator::class)->shouldReceive('route')->andReturn('/workspace/ar-ap-bank')->getMock());
        app()->instance(InvoiceBankDisplayCache::class, new class extends InvoiceBankDisplayCache
        {
            public int $stamp = 1;

            protected function dependencies(SapDataSource $source): array
            {
                return ['mutable_data_and_generations' => $this->stamp];
            }
        });
    }

    protected function tearDown(): void
    {
        Mockery::close();
        $this->releaseApplication();
    }

    private function options(): array
    {
        return ['source' => (new SapDataSource)->forceFill(['id' => 1, 'company_id' => 1, 'version' => 1]),
            'visible' => ['ar' => [1], 'ap' => [1]], 'filters' => ['period_start' => '2026-12-01', 'period_end' => '2026-12-29',
                'document_module' => 'all', 'bank_status' => 'ALL', 'resolution' => 'ALL', 'page' => 1, 'per_page' => 15]];
    }

    public function test_pagination_and_list_filters_reuse_the_same_encrypted_result_but_data_changes_rebuild(): void
    {
        $reader = new class extends InvoiceBankWorkspace
        {
            public int $builds = 0;

            protected function dataset(User $actor, array $options): array
            {
                $this->builds++;

                return ['rows' => array_map(fn ($i) => ['module' => $i <= 20 ? 'ar' : 'ap', 'key' => (string) $i, 'number' => (string) (1000 + $i), 'partner' => 'Partner',
                    'currency' => 'IDR', 'status' => 'HAS_BANK', 'links' => [], 'outside' => [], 'suspected' => [], 'resolution' => ['state' => 'SOLVED']], range(1, 30)),
                    'issues' => [], 'publications' => []];
            }
        };
        $actor = (new User)->forceFill(['id' => 1]);
        $options = $this->options();
        $first = $reader->read($actor, $options);
        $this->assertFalse($first['cache_hit']);
        $this->assertFalse($first['page_cache_hit']);
        $nativeCache = new BankDisplayResultCache;
        $pagesOnly = Mockery::mock(BankDisplayResultCache::class)->makePartial();
        $pagesOnly->shouldReceive('read')->andReturnUsing(function ($identity) use ($nativeCache) {
            if (! str_starts_with($identity[0], 'faros:invoice-bank:page:')) {
                throw new \LogicException('Prepared page must not read the full result.');
            }

            return $nativeCache->read($identity);
        });
        app()->instance(BankDisplayResultCache::class, $pagesOnly);
        $options['filters']['page'] = 2;
        $second = $reader->read($actor, $options);
        $this->assertTrue($second['cache_hit']);
        $this->assertTrue($second['page_cache_hit']);
        $this->assertNotSame($first['rows']->items()[0]['key'], $second['rows']->items()[0]['key']);
        app()->instance(BankDisplayResultCache::class, $nativeCache);
        $options['filters'] = array_replace($options['filters'], ['page' => 1, 'document_module' => 'ap', 'resolution' => 'SOLVED', 'q' => 'Partner']);
        $third = $reader->read($actor, $options);
        $this->assertTrue($third['cache_hit']);
        $this->assertSame(10, $third['rows']->total());
        $this->assertSame(1, $reader->builds);
        app(InvoiceBankDisplayCache::class)->stamp++;
        $this->assertFalse($reader->read($actor, $options)['cache_hit']);
        $this->assertSame(2, $reader->builds);
    }

    public function test_cache_is_separate_for_actor_source_permissions_and_period(): void
    {
        $cache = app(InvoiceBankDisplayCache::class);
        $actor = (new User)->forceFill(['id' => 1]);
        $options = $this->options();
        $original = $cache->identity($actor, $options);
        $this->assertNotSame($original, $cache->identity((new User)->forceFill(['id' => 2]), $options));
        $options['visible']['ap'] = [];
        $this->assertNotSame($original, $cache->identity($actor, $options));
        $options = $this->options();
        $options['source']->version = 2;
        $this->assertNotSame($original, $cache->identity($actor, $options));
        $options = $this->options();
        $options['filters']['period_start'] = '2026-11-01';
        $this->assertNotSame($original, $cache->identity($actor, $options));
    }

    public function test_bank_period_scope_applies_to_kpis_and_list_while_other_statuses_remain_accessible(): void
    {
        $rows = [];
        foreach (['HAS_BANK', 'HAS_BANK', 'OUTSIDE', 'NO_BANK', 'CANCELED'] as $i => $status) {
            $rows[] = ['module' => 'ar', 'key' => (string) $i, 'number' => (string) (1000 + $i), 'partner' => 'Partner',
                'currency' => 'IDR', 'status' => $status, 'links' => [], 'outside' => [], 'suspected' => [],
                'resolution' => ['state' => $i === 0 ? 'SOLVED' : ($status === 'CANCELED' ? 'CANCELED' : 'OPEN_BALANCE')]];
        }
        $data = ['rows' => $rows, 'issues' => [], 'publications' => []];
        $filters = array_replace($this->options()['filters'], ['bank_status' => 'HAS_BANK']);
        $reader = new InvoiceBankWorkspace;
        $period = $reader->present($data, $filters);
        $this->assertSame(2, $period['rows']->total());
        $this->assertSame(2, array_sum($period['counts']));
        $this->assertSame(1, $period['resolutions']['SOLVED']);
        $this->assertSame(1, $period['resolutions']['OPEN_BALANCE']);

        $all = $reader->present($data, array_replace($filters, ['bank_status' => 'ALL']));
        $this->assertSame(4, $all['rows']->total());
        $this->assertSame(4, array_sum($all['counts']));
        foreach (['OUTSIDE', 'NO_BANK', 'CANCELED'] as $status) {
            $result = $reader->present($data, array_replace($filters, ['bank_status' => $status]));
            $this->assertSame(1, $result['rows']->total());
            $this->assertSame($status, $result['rows']->items()[0]['status']);
            $this->assertSame(1, $result['counts'][$status]);
        }
    }
}
