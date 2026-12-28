<?php

namespace Tests\Unit;

use App\Http\Controllers\ManagementReportController;
use App\Models\User;
use App\Services\AccessControl;
use App\Services\AuditTrailService;
use App\Services\Reconciliation\DashboardBankDifference;
use App\Services\Reconciliation\DashboardDocumentPortfolio;
use App\Services\Reporting\DashboardDisplayProjection;
use App\Services\Reporting\ManagementReports;
use App\Services\Reporting\OperationalFindings;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\Routing\ResponseFactory;
use Illuminate\Contracts\Routing\UrlGenerator;
use Illuminate\Filesystem\Filesystem;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Validator;
use Illuminate\Translation\TranslationServiceProvider;
use Illuminate\Validation\ValidationException;
use Illuminate\Validation\ValidationServiceProvider;
use Mockery;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\Support\IsolatedAlgorithmApplication;

/** No application bootstrap, database, queue or financial processing. */
class DashboardProgressiveLoadingTest extends TestCase
{
    use IsolatedAlgorithmApplication {
        setUp as private createApplication;
        tearDown as private releaseApplication;
    }

    private array $viewData = [];

    protected function setUp(): void
    {
        $this->createApplication();
        app()->instance('files', new Filesystem);
        config(['app.locale' => 'en', 'app.fallback_locale' => 'en']);
        config(['faros.data_partition' => 'Production', 'v2.ar_workspace' => true, 'v2.ap_workspace' => true]);
        app()->register(TranslationServiceProvider::class);
        app()->register(ValidationServiceProvider::class);
        app()->instance('url', Mockery::mock(UrlGenerator::class)->shouldReceive('route')
            ->andReturnUsing(fn ($name, $query) => '/'.$name.'?'.http_build_query($query))->getMock());
        $factory = Mockery::mock(ResponseFactory::class);
        $factory->shouldReceive('view')->andReturnUsing(function ($view, $data, $status, $headers) {
            $this->assertSame('workspace.pages.dashboard', $view);
            $this->assertSame('private, no-store', $headers['Cache-Control']);
            $this->viewData = $data;

            return new Response('native-shell', $status, $headers);
        });
        app()->instance(ResponseFactory::class, $factory);
        $access = Mockery::mock(AccessControl::class);
        $access->shouldReceive('companyIds')->andReturn([1]);
        app()->instance(AccessControl::class, $access);
        $reports = Mockery::mock(ManagementReports::class);
        $reports->shouldReceive('parameters')->andReturnUsing(fn ($actor, $input) => $input);
        $reports->shouldNotReceive('calculate', 'open', 'rejected');
        app()->instance(ManagementReports::class, $reports);
        foreach ([DashboardDisplayProjection::class,
            OperationalFindings::class,
            DashboardDocumentPortfolio::class,
            DashboardBankDifference::class,
            AuditTrailService::class] as $service) {
            app()->bind($service, fn () => throw new \LogicException('FINANCIAL_READER_MUST_NOT_RUN'));
        }
    }

    protected function tearDown(): void
    {
        Mockery::close();
        $this->releaseApplication();
    }

    private function request(array $query = []): Request
    {
        $request = (new class extends Request
        {
            public function validate(array $rules): array
            {
                return Validator::make($this->all(), $rules)->validate();
            }
        })::create('/dashboard', 'GET', $query);
        $request->setUserResolver(fn () => new User);
        $request->attributes->set('faros.context', ['revision' => 'current-source']);
        app()->instance('request', $request);

        return $request;
    }

    public function test_initial_page_does_not_read_financial_data_or_turn_unknown_values_into_zero(): void
    {
        $request = $this->request();
        $response = (new ManagementReportController)->page($request);
        $this->assertSame(200, $response->getStatusCode());
        $this->assertTrue($this->viewData['dashboardDeferred']);
        $this->assertNull($this->viewData['dashboardPage']['metrics']['ar']);
        $this->assertNull($this->viewData['dashboardPage']['metrics']['ap']);
        $this->assertSame('Memuat…', $this->viewData['dashboardPage']['meta']['bank_card']['value']);
        parse_str(parse_url($this->viewData['dashboardLoadUrl'], PHP_URL_QUERY), $query);
        $this->assertSame(['dashboard_content' => '1', 'source_revision' => 'current-source'], $query);
        $this->assertNull($request->attributes->get('faros.session_readonly_detached'));
    }

    public function test_explicit_scope_and_period_survive_deferred_loading(): void
    {
        $scope = ['company_ids' => [1], 'source_id' => 4, 'currency' => 'USD', 'environment' => 'Production',
            'period_start' => '2026-11-01', 'cutoff' => '2026-12-18'];
        (new ManagementReportController)->page($this->request($scope + ['rows_page' => 3]));
        parse_str(parse_url($this->viewData['dashboardLoadUrl'], PHP_URL_QUERY), $query);
        foreach ($scope as $key => $value) {
            $this->assertEquals($value, $query[$key]);
        }
        $this->assertArrayNotHasKey('rows_page', $query);
    }

    public function test_stale_source_is_rejected_before_financial_reads(): void
    {
        $this->expectException(HttpException::class);
        $this->expectExceptionMessage('');
        try {
            (new ManagementReportController)->page($this->request(['dashboard_content' => 1, 'source_revision' => 'old-source']));
        } catch (HttpException $error) {
            $this->assertSame(409, $error->getStatusCode());
            throw $error;
        }
    }

    public function test_invalid_load_flag_is_rejected(): void
    {
        $this->expectException(ValidationException::class);
        (new ManagementReportController)->page($this->request(['dashboard_content' => 'invalid']));
    }

    public function test_load_request_cannot_omit_source_revision(): void
    {
        $this->expectException(HttpException::class);
        (new ManagementReportController)->page($this->request(['dashboard_content' => 1]));
    }

    public function test_current_source_load_reaches_only_the_existing_financial_reader(): void
    {
        $this->expectException(\LogicException::class);
        $this->expectExceptionMessage('FINANCIAL_READER_MUST_NOT_RUN');
        (new ManagementReportController)->page($this->request(['dashboard_content' => 1,
            'source_revision' => 'current-source', 'period_start' => '2026-12-01', 'cutoff' => '2026-12-18']));
    }

    public function test_report_permission_is_checked_before_rendering_shell(): void
    {
        $access = Mockery::mock(AccessControl::class);
        $access->shouldReceive('companyIds')->once()->andReturn([]);
        $access->shouldReceive('authorize')->once()->andThrow(AuthorizationException::class);
        app()->instance(AccessControl::class, $access);
        $this->expectException(AuthorizationException::class);
        (new ManagementReportController)->page($this->request());
    }
}
