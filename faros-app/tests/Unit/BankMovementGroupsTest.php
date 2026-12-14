<?php
namespace Tests\Unit;

use App\Services\Reconciliation\BankWorkspaceSummary;
use PHPUnit\Framework\TestCase;

class BankMovementGroupsTest extends TestCase
{
    private function row(?string $value, string $currency='IDR', array $window=['2026-12-01','2026-12-10'], bool $shared=false): array
    {
        return ['difference'=>$value,'currency'=>$currency,'window'=>$window,'shared_coa'=>$shared];
    }

    public function test_opposite_differences_retain_absolute_exposure(): void
    {
        $g=(new BankWorkspaceSummary)->movementGroups([$this->row('150000000'),$this->row('0'),$this->row('-300005000'),$this->row('150000000')]);
        $this->assertCount(1,$g);$this->assertSame('-5000.0000',$g[0]['net']);
        $this->assertSame('600005000.0000',$g[0]['absolute']);$this->assertTrue($g[0]['complete']);$this->assertSame(4,$g[0]['count']);
    }

    public function test_dates_currencies_missing_evidence_and_shared_coa_are_not_combined(): void
    {
        $g=(new BankWorkspaceSummary)->movementGroups([$this->row('10'),$this->row(null),$this->row('100','USD'),
            $this->row('20','IDR',['2026-11-01','2026-11-30']),$this->row('999','IDR',['2026-12-01','2026-12-10'],true)]);
        $this->assertCount(3,$g);$this->assertSame(['10.0000','100.0000','20.0000'],array_column($g,'net'));
        $this->assertFalse($g[0]['complete']);$this->assertTrue($g[1]['complete']);$this->assertFalse($g[2]['complete']);
    }

    public function test_all_unknown_remains_no_total_instead_of_zero(): void
    {
        $this->assertSame([],(new BankWorkspaceSummary)->movementGroups([$this->row(null),$this->row('99','IDR',['2026-12-01','2026-12-10'],true)]));
    }
}
