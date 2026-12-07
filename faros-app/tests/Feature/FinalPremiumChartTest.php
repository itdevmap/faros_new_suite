<?php

namespace Tests\Feature;

use App\Support\FinancialPage;
use Illuminate\Support\Facades\Blade;
use Tests\TestCase;

class FinalPremiumChartTest extends TestCase
{
    public function test_working_capital_chart_keeps_baseline_separate_from_invoice_plans(): void
    {
        $group = ['week_start' => '2026-11-16', 'opening' => '100.0000', 'ending' => '110.0000',
            'planned_ar' => '30.0000', 'planned_ap' => '20.0000', 'budget_ar' => '90.0000', 'budget_ap' => '80.0000',
            'missing_company_ids' => []];
        $data = app(FinancialPage::class)->operational(['module' => 'working-capital', 'analysis' => ['group' => [$group], 'rows' => []]]);
        $week = $data['financialPage']['chart_weeks'][0];
        $this->assertSame('90.0000', $week['budget_ar']);
        $this->assertSame('30.0000', $week['planned_ar']);
        $this->assertNull($week['actual_ar']);
        $this->assertNull($week['actual_cash']);
    }

    public function test_chart_omits_unknown_future_actual_and_keeps_exact_values_in_accessible_titles(): void
    {
        $first = ['label' => '2026-W46', 'budget_ar' => '9007199254740.1234', 'budget_ap' => '80.0000',
            'actual_ar' => '0.0000', 'actual_ap' => '70.0000', 'forecast' => '110.0000', 'actual_cash' => '100.0000'];
        $future = array_replace($first, ['label' => '2026-W47', 'actual_ar' => null, 'actual_ap' => null, 'actual_cash' => null]);
        $html = Blade::render('<x-ui.budget-chart :weeks="$weeks"/>', ['weeks' => [$first, $future]]);
        $this->assertSame(1, substr_count($html, 'data-budget-series="actual_ar"'));
        $this->assertSame(1, substr_count($html, 'data-budget-series="actual_ap"'));
        $this->assertSame(2, substr_count($html, 'data-budget-series="budget_ar"'));
        $this->assertStringContainsString('9007199254740.1234', $html);
        $this->assertStringContainsString('data-cash-series="forecast"', $html);
        $this->assertStringNotContainsString('NaN', $html);
        $this->assertStringNotContainsString('Infinity', $html);
    }

    public function test_empty_chart_has_no_fabricated_points_or_bars(): void
    {
        $html = Blade::render('<x-ui.budget-chart :weeks="$weeks"/>', ['weeks' => []]);
        $this->assertStringContainsString('Belum tersedia', $html);
        $this->assertStringNotContainsString('<rect ', $html);
        $this->assertStringNotContainsString('<circle ', $html);
        $this->assertStringNotContainsString('data-cash-series=', $html);
    }
}
