<?php

namespace Tests\Unit;

use App\Http\Controllers\InvoiceBankWorkspaceController;
use App\Models\User;
use App\Services\AccessControl;
use App\Services\Reconciliation\InvoiceBankWorkspace;
use Illuminate\Contracts\Routing\ResponseFactory;
use Illuminate\Contracts\Routing\UrlGenerator;
use Illuminate\Filesystem\Filesystem;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Validator;
use Illuminate\Translation\TranslationServiceProvider;
use Illuminate\Validation\ValidationServiceProvider;
use Mockery;
use Mockery\MockInterface;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\Support\IsolatedAlgorithmApplication;

class InvoiceBankProgressiveLoadingTest extends TestCase
{
    use IsolatedAlgorithmApplication { setUp as private createApplication;
        tearDown as private releaseApplication; }

    private array $viewData = [];

    protected function setUp(): void
    {
        $this->createApplication();
        app()->instance('files', new Filesystem);
        config(['app.locale' => 'en', 'app.fallback_locale' => 'en']);
        app()->register(TranslationServiceProvider::class);
        app()->register(ValidationServiceProvider::class);
        app()->instance('url', Mockery::mock(UrlGenerator::class)->shouldReceive('route')->andReturnUsing(
            fn ($name, $query) => '/workspace/ar-ap-bank?'.http_build_query($query))->getMock());
        $factory = Mockery::mock(ResponseFactory::class);
        $factory->shouldReceive('view')->andReturnUsing(function ($view, $data, $status, $headers) {
            $this->assertSame('workspace.pages.invoice-bank', $view);
            $this->assertSame('private, no-store', $headers['Cache-Control']);
            $this->viewData = $data;

            return new Response('native-shell', $status, $headers);
        });
        app()->instance(ResponseFactory::class, $factory);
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
            public function validate(array $rules, array $messages = []): array
            {
                return Validator::make($this->all(), $rules, $messages)->validate();
            }
        })::create('/workspace/ar-ap-bank', 'GET', $query);
        $request->setUserResolver(fn () => (new User)->forceFill(['id' => 1]));
        $request->attributes->set('faros.context', ['revision' => 'source-v1']);

        return $request;
    }

    private function reader(): MockInterface
    {
        $reader = Mockery::mock(InvoiceBankWorkspace::class);
        $reader->shouldReceive('options')->once()->andReturn([
            'filters' => ['period_start' => '2026-12-01', 'period_end' => '2026-12-29'],
            'sources' => collect(), 'source' => null, 'visible' => ['ar' => [1], 'ap' => [1]],
        ]);
        app()->instance(InvoiceBankWorkspace::class, $reader);

        return $reader;
    }

    public function test_shell_does_not_read_snapshots_or_pairs(): void
    {
        $this->reader()->shouldNotReceive('read');
        $response = (new InvoiceBankWorkspaceController)->page($this->request());
        $this->assertSame(200, $response->getStatusCode());
        $this->assertTrue($this->viewData['invoiceBankDeferred']);
        $this->assertNull($this->viewData['invoiceBank']);
        $this->assertStringContainsString('invoice_bank_revision=source-v1', $this->viewData['invoiceBankLoadUrl']);
    }

    public function test_content_rechecks_options_then_reads_once_and_removes_internal_flags(): void
    {
        $this->reader()->shouldReceive('read')->once()->andReturn(['rows' => []]);
        $request = $this->request(['invoice_bank_content' => 1, 'invoice_bank_revision' => 'source-v1']);
        (new InvoiceBankWorkspaceController)->page($request);
        $this->assertFalse($this->viewData['invoiceBankDeferred']);
        $this->assertNull($request->query('invoice_bank_content'));
        $this->assertSame(['rows' => []], $this->viewData['invoiceBank']);
    }

    public function test_stale_source_content_is_rejected_before_any_reader_is_reached(): void
    {
        app()->bind(InvoiceBankWorkspace::class, fn () => throw new \LogicException('READER_MUST_NOT_RUN'));
        try {
            (new InvoiceBankWorkspaceController)->page($this->request(['invoice_bank_content' => 1, 'invoice_bank_revision' => 'other-source']));
            $this->fail('Expected stale-source rejection');
        } catch (HttpException $e) {
            $this->assertSame(409, $e->getStatusCode());
        }
    }

    public function test_bank_and_invoice_permission_must_overlap_in_the_same_company(): void
    {
        $access = Mockery::mock(AccessControl::class);
        $access->shouldReceive('companyScopes')->once()->andReturn([
            'bank.match.view' => [1], 'ar.view' => [2], 'ap.view' => [],
        ]);
        app()->instance(AccessControl::class, $access);
        try {
            (new InvoiceBankWorkspace)->options((new User)->forceFill(['id' => 1]), [
                'period_start' => '2026-11-01', 'period_end' => '2026-11-30',
            ]);
            $this->fail('Cross-company rights must not allow source access');
        } catch (HttpException $e) {
            $this->assertSame(403, $e->getStatusCode());
        }
    }

    public function test_ar_permission_does_not_allow_the_ap_filter(): void
    {
        $access = Mockery::mock(AccessControl::class);
        $access->shouldReceive('companyScopes')->once()->andReturn([
            'bank.match.view' => [1], 'ar.view' => [1], 'ap.view' => [],
        ]);
        app()->instance(AccessControl::class, $access);
        try {
            (new InvoiceBankWorkspace)->options((new User)->forceFill(['id' => 1]), [
                'period_start' => '2026-11-01', 'period_end' => '2026-11-30', 'document_module' => 'ap',
            ]);
            $this->fail('AR rights must not reveal AP');
        } catch (HttpException $e) {
            $this->assertSame(403, $e->getStatusCode());
        }
    }
}
