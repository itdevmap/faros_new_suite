<?php

namespace Tests\Unit;

use App\Http\WorkspacePeriod;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Session\ArraySessionHandler;
use Illuminate\Session\Store;
use PHPUnit\Framework\TestCase;

class InvoiceBankWorkspacePeriodTest extends TestCase
{
    private function request(array $query = []): Request
    {
        $request = Request::create('/workspace/ar-ap-bank', 'GET', $query);
        $request->setLaravelSession(new Store('invoice-bank-test', new ArraySessionHandler(60)));
        $request->session()->start();
        $request->session()->put(WorkspacePeriod::DOCUMENT_SESSION_KEY, ['from' => '2026-11-01', 'to' => '2026-11-30']);

        return $request;
    }

    public function test_current_bank_month_does_not_inherit_or_change_the_old_ar_ap_invoice_period(): void
    {
        CarbonImmutable::setTestNow('2026-12-29T01:00:00+07:00');
        try {
            $request = $this->request();
            WorkspacePeriod::apply($request, 'ar-ap-bank', 'Invoice & Bank');
            $this->assertSame('2026-12-01', $request->query('period_start'));
            $this->assertSame('2026-12-29', $request->query('period_end'));
            $this->assertNull($request->query('date_from'));
            $this->assertSame('2026-11-01', $request->session()->get(WorkspacePeriod::DOCUMENT_SESSION_KEY)['from']);
        } finally {
            CarbonImmutable::setTestNow();
        }
    }

    public function test_explicit_mutation_dates_and_pinned_header_period_are_preserved(): void
    {
        $request = $this->request(['period_start' => '2026-10-01', 'period_end' => '2026-10-31']);
        $request->session()->put(WorkspacePeriod::SESSION_KEY, ['from' => '2026-12-01', 'to' => '2026-12-29', 'pinned' => true]);
        WorkspacePeriod::apply($request, 'ar-ap-bank', 'Invoice & Bank');
        $this->assertSame('2026-10-01', $request->query('period_start'));
        $this->assertSame('2026-11-01', $request->session()->get(WorkspacePeriod::DOCUMENT_SESSION_KEY)['from']);
        $request->query->remove('period_start');
        $request->query->remove('period_end');
        WorkspacePeriod::apply($request, 'ar-ap-bank', 'Invoice & Bank');
        $this->assertSame('2026-12-01', $request->query('period_start'));
        $this->assertSame('2026-12-29', $request->query('period_end'));
    }
}
