<?php

namespace Tests\Feature;

use App\Http\WorkspacePeriod;
use Carbon\CarbonImmutable;
use Dom\HTMLDocument;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\Request;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\ReconciliationFixture;
use Tests\TestCase;

class BankCurrentMonthPeriodTest extends TestCase
{
    use DatabaseTransactions, ReconciliationFixture;

    public function test_bank_gl_header_and_reader_use_current_month_before_snapshot_clamping(): void
    {
        config(['v2.matching' => true, 'v2.matching_workbench' => true, 'v2.automatic_matching' => false]);
        $this->travelTo(CarbonImmutable::parse('2026-11-22 12:00:00', 'Asia/Jakarta'));
        $this->financeFixture();
        $response = $this->actingAs($this->maker)->get(route('workspace.show', [
            'module' => 'bank', 'tab' => 'Bank-to-GL', 'mode' => 'operational', 'environment' => 'Testing', 'account_id' => $this->account->id,
        ]))->assertOk()->assertViewHas('bankGlRange', ['2026-11-01', '2026-11-22']);
        $html = HTMLDocument::createFromString($response->getContent(), LIBXML_NOERROR, 'UTF-8');
        $this->assertSame('month', $html->querySelector('header [name="period_mode"]:checked')->getAttribute('value'));
        $this->assertSame('2026-11-01', $html->querySelector('header [name="from"]')->getAttribute('value'));
        $this->assertSame('2026-11-22', $html->querySelector('header [name="to"]')->getAttribute('value'));
        $this->assertSame(['2026-11-01', '2026-11-02'], $response->viewData('bankGlAnalysis')['comparison']['window']);
        if ($directory = getenv('FAROS_CURRENT_MONTH_VISUAL_DIR')) {
            file_put_contents($directory.'/bank.html', $response->getContent());
        }
    }

    public static function tabs(): array
    {
        return [['Matching'], ['Bank-to-GL'], ['Selisih & Issue']];
    }

    private function resolve(string $tab, array $query = [], ?array $saved = null): Request
    {
        $session = app('session')->driver('array');
        $session->flush();
        if ($saved !== null) {
            $session->put(WorkspacePeriod::SESSION_KEY, $saved);
        }
        $request = Request::create('/workspace/bank', 'GET', $query);
        $request->setLaravelSession($session);
        WorkspacePeriod::apply($request, 'bank', $tab);

        return $request;
    }

    #[DataProvider('tabs')]
    public function test_default_is_current_jakarta_month_and_rolls_over(string $tab): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-12-22 12:00:00', 'Asia/Jakarta'));
        $request = $this->resolve($tab);
        $this->assertSame('2026-12-01', $request->query('period_start'));
        $this->assertSame('2026-12-22', $request->query('period_end'));
        $this->travelTo(CarbonImmutable::parse('2026-12-31 17:30:00', 'UTC'));
        $request = $this->resolve($tab, [], ['pinned' => false]);
        $this->assertSame('2027-01-01', $request->query('period_start'));
        $this->assertSame('2027-01-01', $request->query('period_end'));
    }

    #[DataProvider('tabs')]
    public function test_manual_period_and_pinned_choice_are_preserved(string $tab): void
    {
        $range = ['period_start' => '2026-11-01', 'period_end' => '2026-11-20'];
        $request = $this->resolve($tab, $range);
        $this->assertSame($range, $request->query());
        $request = $this->resolve($tab, [], ['mode' => 'range', 'from' => '2026-11-01', 'to' => '2026-11-20', 'pinned' => true]);
        $this->assertSame($range, $request->query());
    }

    public function test_evidence_links_and_available_period_action_keep_their_context(): void
    {
        foreach (['Matching', 'Bank-to-GL'] as $tab) {
            foreach (['snapshot_id', 'cutoff', 'bank_transaction_id', 'case_id', 'gl_key'] as $field) {
                $request = $this->resolve($tab, [$field => 'explicit-context']);
                $this->assertFalse($request->query->has('period_start'));
                $this->assertFalse($request->query->has('period_end'));
            }
        }
        $request = $this->resolve('Selisih & Issue', ['document_period' => 'latest']);
        $this->assertSame(['document_period' => 'latest'], $request->query());
    }
}
