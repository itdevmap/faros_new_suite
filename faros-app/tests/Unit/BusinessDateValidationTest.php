<?php

namespace Tests\Unit;

use App\Http\BankMatchingPeriod;
use App\Models\User;
use App\Services\AccessControl;
use App\Services\Reconciliation\DashboardBankDifference;
use App\Services\Reconciliation\DashboardBankProgress;
use App\Services\Reconciliation\DashboardDocumentPortfolio;
use Carbon\CarbonImmutable;
use Illuminate\Database\DatabaseManager;
use Illuminate\Filesystem\Filesystem;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Translation\TranslationServiceProvider;
use Illuminate\Validation\ValidationException;
use Illuminate\Validation\ValidationServiceProvider;
use Mockery;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Tests\Support\IsolatedAlgorithmApplication;

/** The actual page/read validators, frozen across UTC/WIB date boundaries; no database. */
class BusinessDateValidationTest extends TestCase
{
    use IsolatedAlgorithmApplication {
        setUp as private createApplication;
        tearDown as private releaseApplication;
    }

    private string $originalTimezone;

    protected function setUp(): void
    {
        $this->createApplication();
        app()->instance('files', new Filesystem);
        app()->instance('request', Request::create('/workspace/closing'));
        $this->originalTimezone = date_default_timezone_get();
        date_default_timezone_set('UTC');
        config(['app.timezone' => 'UTC', 'app.locale' => 'en', 'app.fallback_locale' => 'en',
            'v2.ar_workspace' => true, 'v2.ap_workspace' => true, 'v2.dashboard_async_display' => false]);
        app()->register(TranslationServiceProvider::class);
        app()->register(ValidationServiceProvider::class);
        $access = Mockery::mock(AccessControl::class);
        $access->shouldReceive('allows')->andReturn(false);
        app()->instance(AccessControl::class, $access);
        $database = Mockery::mock(DatabaseManager::class);
        $database->shouldReceive('transaction')->andReturnUsing(fn ($read) => $read());
        $database->shouldReceive('afterCommit')->andReturnNull();
        DB::swap($database);
    }

    protected function tearDown(): void
    {
        CarbonImmutable::setTestNow();
        Carbon::setTestNow();
        date_default_timezone_set($this->originalTimezone);
        Mockery::close();
        $this->releaseApplication();
    }

    private function freeze(string $instant): void
    {
        CarbonImmutable::setTestNow($instant);
        Carbon::setTestNow($instant);
    }

    private function request(array $query): Request
    {
        return (new class extends Request
        {
            public function validate(array $rules, array $messages = []): array
            {
                return Validator::make($this->all(), $rules, $messages)->validate();
            }
        })::create('/workspace/bank', 'GET', $query);
    }

    public static function calendarBoundaries(): array
    {
        return [
            'WIB midnight' => ['2026-12-28T17:00:00+00:00', '2026-12-29'],
            'before UTC midnight' => ['2026-12-28T23:59:59+00:00', '2026-12-29'],
            'after UTC midnight' => ['2026-12-29T00:00:00+00:00', '2026-12-29'],
            'year boundary' => ['2026-12-31T17:00:00+00:00', '2027-01-01'],
            'month boundary' => ['2027-01-31T17:00:00+00:00', '2027-02-01'],
        ];
    }

    #[DataProvider('calendarBoundaries')]
    public function test_bank_filter_accepts_the_same_today_as_the_wib_header(string $instant, string $today): void
    {
        $this->freeze($instant);
        $period = ['period_start' => substr($today, 0, 7).'-01', 'period_end' => $today];
        $this->assertSame($period, BankMatchingPeriod::filters($this->request($period)));
        $this->assertSame('UTC', date_default_timezone_get());
    }

    #[DataProvider('calendarBoundaries')]
    public function test_bank_filter_still_rejects_tomorrow_in_wib(string $instant, string $today): void
    {
        $this->freeze($instant);
        $tomorrow = CarbonImmutable::parse($today, 'Asia/Jakarta')->addDay()->toDateString();
        $this->expectException(ValidationException::class);
        BankMatchingPeriod::filters($this->request(['period_end' => $tomorrow]));
    }

    public function test_bank_filter_keeps_date_format_and_range_checks(): void
    {
        $this->freeze('2026-12-28T23:00:00+00:00');
        foreach ([['period_end' => '29/12/2026'], ['period_start' => '2026-12-29', 'period_end' => '2026-12-28']] as $query) {
            try {
                BankMatchingPeriod::filters($this->request($query));
                $this->fail('Invalid period accepted.');
            } catch (ValidationException $error) {
                $this->assertArrayHasKey('period_end', $error->errors());
            }
        }
    }

    public static function closingReaders(): array
    {
        return [
            'Bank Difference' => [DashboardBankDifference::class],
            'Bank progress' => [DashboardBankProgress::class],
            'AR/AP portfolio used by Closing' => [DashboardDocumentPortfolio::class],
        ];
    }

    private function closingInput(string $cutoff): array
    {
        return ['company_ids' => [1], 'environment' => 'Production', 'currency' => 'IDR',
            'period_start' => '2026-12-01', 'cutoff' => $cutoff];
    }

    #[DataProvider('closingReaders')]
    public function test_closing_readers_accept_wib_today_and_preserve_authorization(string $reader): void
    {
        $this->freeze('2026-12-28T23:00:00+00:00');
        $result = app($reader)->read(new User, $this->closingInput('2026-12-29'));
        if ($reader === DashboardBankProgress::class) {
            $this->assertNull($result['done']);
            $this->assertNull($result['total']);
        } elseif ($reader === DashboardDocumentPortfolio::class) {
            $this->assertSame('NOT_AUTHORIZED', $result['ar']['status']);
            $this->assertSame('NOT_AUTHORIZED', $result['ap']['status']);
        } else {
            $this->assertSame('NOT_AUTHORIZED', $result['status']);
            $this->assertNull($result['value']);
        }
    }

    #[DataProvider('closingReaders')]
    public function test_closing_readers_continue_to_reject_future_cutoffs(string $reader): void
    {
        $this->freeze('2026-12-28T23:00:00+00:00');
        $this->expectException(ValidationException::class);
        app($reader)->read(new User, $this->closingInput('2026-12-30'));
    }
}
