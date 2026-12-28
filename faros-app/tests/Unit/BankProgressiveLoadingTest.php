<?php

namespace Tests\Unit;

use App\Http\BankMatchingPeriod;
use App\Http\Controllers\BankReconciliationController;
use App\Http\Middleware\RecoverableStartSession;
use App\Models\BankAccount;
use App\Models\SapSnapshot;
use App\Models\User;
use App\Services\AccessControl;
use App\Services\Reconciliation\BankDisplayReadScope;
use Illuminate\Contracts\Cache\Lock;
use Illuminate\Contracts\Routing\ResponseFactory;
use Illuminate\Contracts\Routing\UrlGenerator;
use Illuminate\Filesystem\Filesystem;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Routing\Route;
use Illuminate\Session\ArraySessionHandler;
use Illuminate\Session\Store;
use Illuminate\Support\Facades\Validator;
use Illuminate\Translation\TranslationServiceProvider;
use Illuminate\Validation\ValidationServiceProvider;
use Mockery;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\Support\IsolatedAlgorithmApplication;

class BankProgressiveLoadingTest extends TestCase
{
    use IsolatedAlgorithmApplication {
        setUp as private createApplication;
        tearDown as private releaseApplication;
    }

    private array $data = [];

    protected function setUp(): void
    {
        $this->createApplication();
        app()->instance('files', new Filesystem);
        config(['app.locale' => 'en', 'app.fallback_locale' => 'en', 'faros.data_partition' => 'Production',
            'v2.matching' => true, 'v2.matching_workbench' => true]);
        app()->register(TranslationServiceProvider::class);
        app()->register(ValidationServiceProvider::class);
        app()->instance('url', Mockery::mock(UrlGenerator::class)->shouldReceive('route')
            ->andReturnUsing(fn ($name, $query) => '/workspace/bank?'.http_build_query($query))->getMock());
        $response = Mockery::mock(ResponseFactory::class);
        $response->shouldReceive('view')->andReturnUsing(function ($view, $data, $status, $headers) {
            $this->assertSame('workspace.pages.bank', $view);
            $this->assertSame('private, no-store', $headers['Cache-Control']);
            $this->data = $data;

            return new Response('native-bank-loading', $status, $headers);
        });
        app()->instance(ResponseFactory::class, $response);
    }

    protected function tearDown(): void
    {
        Mockery::close();
        $this->releaseApplication();
    }

    private function request(array $query = [], string $module = 'bank'): Request
    {
        $request = (new class extends Request
        {
            public function validate(array $rules): array
            {
                return Validator::make($this->all(), $rules)->validate();
            }
        })::create('/workspace/'.$module, 'GET', $query);
        $route = (new Route('GET', 'workspace/{module}', fn () => null))->name('workspace.show');
        $route->bind($request);
        $request->setRouteResolver(fn () => $route);
        $request->setUserResolver(fn () => (new User)->setRawAttributes(['id' => 9]));
        $request->attributes->set('faros.context', ['revision' => 'source-current']);
        $session = new Store('unit', new ArraySessionHandler(120));
        $session->start();
        $request->setLaravelSession($session);
        app()->instance('request', $request);

        return $request;
    }

    private function loading(Request $request, string $tab = 'Matching'): void
    {
        $account = (new BankAccount)->setRawAttributes(['id' => 3]);
        $snapshot = (new SapSnapshot)->setRawAttributes(['id' => 'selected-snapshot', 'period_start' => '2026-11-01', 'period_end' => '2026-12-22']);
        (new ReflectionMethod(BankReconciliationController::class, 'loadingPage'))->invoke(new BankReconciliationController,
            $request, [], $tab, $account, $snapshot, '2026-11-01', '2026-12-18', 'Production',
            ['period_start' => '2026-11-01', 'period_end' => '2026-12-18']);
    }

    public function test_loading_keeps_filters_and_remembers_only_the_authorized_ui_selection(): void
    {
        $request = $this->request(['q' => '2500', 'matching_status' => 'NEEDS_REVIEW', 'bank_content' => 0]);
        $this->loading($request);
        $this->assertTrue($this->data['bankDeferred']);
        $this->assertTrue($this->data['transactions']->isEmpty());
        $this->assertSame([], $this->data['consumedAmounts']);
        $this->assertArrayNotHasKey('workbench', $this->data);
        $this->assertSame('selected-snapshot', BankMatchingPeriod::previous($request)['snapshot_id']);
        parse_str(parse_url($this->data['bankLoadUrl'], PHP_URL_QUERY), $query);
        $this->assertSame('1', $query['bank_content']);
        $this->assertSame('source-current', $query['bank_source_revision']);
        $this->assertSame('2500', $query['q']);
        $this->assertSame('NEEDS_REVIEW', $query['matching_status']);
        $request->attributes->set('faros.context', ['revision' => 'other-source']);
        $this->assertSame([], BankMatchingPeriod::previous($request));
    }

    public function test_bank_gl_loading_does_not_replace_the_saved_matching_context(): void
    {
        $request = $this->request();
        BankMatchingPeriod::remember($request, ['account_id' => 7]);
        $this->loading($request, 'Bank-to-GL');
        $this->assertSame(['account_id' => 7], BankMatchingPeriod::previous($request));
    }

    public function test_stale_content_is_rejected_before_resolving_any_bank_evidence(): void
    {
        $request = $this->request(['bank_content' => 1, 'bank_source_revision' => 'old-source']);
        $access = Mockery::mock(AccessControl::class);
        $access->shouldReceive('companyIds')->once()->andReturn([1]);
        app()->instance(AccessControl::class, $access);
        $scope = Mockery::mock(BankDisplayReadScope::class);
        $scope->shouldReceive('run')->once()->andReturnUsing(fn ($read) => $read());
        app()->instance(BankDisplayReadScope::class, $scope);
        $this->expectException(HttpException::class);
        try {
            (new BankReconciliationController)->page($request, [], 'Matching');
        } catch (HttpException $error) {
            $this->assertSame(409, $error->getStatusCode());
            throw $error;
        }
    }

    public function test_authorized_content_read_releases_its_session_without_allowing_late_session_save(): void
    {
        $request = $this->request();
        $lock = Mockery::mock(Lock::class);
        $lock->shouldReceive('release')->once();
        $request->attributes->set('faros.session_read_owner', $lock);
        $request->attributes->set('faros.session_read_id', $request->session()->getId());
        $request->attributes->set('faros.bank_content_read', true);
        RecoverableStartSession::releaseForDisplayRead($request);
        $this->assertTrue($request->attributes->get('faros.session_read_detached'));
    }

    public function test_initial_navigation_and_other_modules_cannot_detach_the_session(): void
    {
        foreach (['bank', 'ar'] as $module) {
            $request = $this->request(module: $module);
            $lock = Mockery::mock(Lock::class);
            $lock->shouldNotReceive('release');
            $request->attributes->set('faros.session_read_owner', $lock);
            $request->attributes->set('faros.session_read_id', $request->session()->getId());
            $request->attributes->set('faros.bank_content_read', $module === 'ar');
            RecoverableStartSession::releaseForDisplayRead($request);
            $this->assertNull($request->attributes->get('faros.session_read_detached'));
        }
    }
}
