<?php

namespace Tests\Unit;

use App\Services\Closing\ClosingReport;
use App\Services\Closing\ClosingTrendValidation;
use Tests\TestCase;

class ClosingTrendValidationTest extends TestCase
{
    public function test_trend_validation_uses_display_sign_and_closing_basis_and_keeps_unknowns_unavailable(): void
    {
        $data = ['members' => [['company' => (object) ['id' => 901], 'accounts' => [
            'REVENUE' => ['code' => 'REVENUE', 'key' => 'source:901:REVENUE', 'basis' => 'movement', 'sign' => -1],
            'CASH' => ['code' => 'CASH', 'key' => 'source:901:CASH', 'basis' => 'closing', 'sign' => 1],
            'UNKNOWN' => ['code' => 'UNKNOWN', 'key' => 'source:901:UNKNOWN', 'basis' => null, 'sign' => null],
            'OLD' => ['code' => 'OLD', 'key' => 'source:901:OLD', 'basis' => 'closing', 'sign' => 1],
        ]]], 'issues' => []];
        $this->mock(ClosingReport::class)->shouldReceive('build')->once()->with($data, ['start' => '2026-11-01', 'end' => '2026-11-30',
            'coa' => ['source:901:REVENUE', 'source:901:CASH', 'source:901:OLD']])->andReturn(['series' => [
                'source:901:REVENUE' => [901 => ['2026-11' => '123.0001']], 'source:901:CASH' => [901 => ['2026-11' => '999.0002']], 'source:901:OLD' => [901 => ['2026-11' => null]],
            ]]);
        $result = app(ClosingTrendValidation::class)->rows($data, '2026-11-01', '2026-11-30', ['REVENUE', 'CASH', 'UNKNOWN', 'OLD']);
        $this->assertSame([['key' => 'coa:REVENUE', 'amount' => '123.0001'], ['key' => 'coa:CASH', 'amount' => '999.0002']], $result['rows']);
        $this->assertSame(['basis' => 'movement', 'sign' => -1], $result['basis']['coa:REVENUE']);
        $this->assertSame(['basis' => 'closing', 'sign' => 1], $result['basis']['coa:CASH']);
        $this->assertSame(['COA_BASIS_OR_SIGN_UNMAPPED', 'COA_HISTORY_OR_MOVEMENT_UNAVAILABLE'], array_column($result['unavailable'], 'reason'));
    }
}
