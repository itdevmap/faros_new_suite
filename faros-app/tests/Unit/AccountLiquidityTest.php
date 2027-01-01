<?php
namespace Tests\Unit;

use App\Services\WorkingCapital\{AccountLiquidity,WeeklyCashProjection};
use App\Support\Decimal as D;
use PHPUnit\Framework\TestCase;

class AccountLiquidityTest extends TestCase
{
    public function test_only_explicit_kmk_is_split_and_signed_identity_is_preserved():void
    {
        $s=new AccountLiquidity;
        foreach(['-9000000000.1250','0.0000','125000.0001',null] as $value){
            $kmk=$s->split($value,'kmk');$ordinary=$s->split($value,'operating');
            $this->assertSame($value,$ordinary['cash_balance']);$this->assertNull($kmk['facility_available']);
            $this->assertSame($value,$value===null?null:D::sub($kmk['cash_balance'],$kmk['kmk_used']));
        }
        $this->assertSame('9000000000.1250',$s->split('-9000000000.1250','kmk')['kmk_used']);
        $this->assertNull($s->split(null,'kmk')['kmk_used']);
        $this->expectException(\DomainException::class);$s->split('1.0000','unknown');
    }

    private function projection(?string $opening,array $receipts=[],array $expenses=[],string $type='kmk'):array
    {
        $raw=(new WeeklyCashProjection)->account('2026-12-21',$opening,['selections'=>[],'receipts'=>$receipts,'expenses'=>$expenses,'minimum_cash'=>'0.0000']);
        return (new AccountLiquidity)->daily($raw,$opening,$type);
    }
    private function receipt(string $amount):array{return ['id'=>'receipt','date'=>'2026-12-21','amount'=>$amount,'category'=>'other_receipt','payee'=>'Fixture','reference'=>'QA'];}
    private function expense(string $amount):array{return ['id'=>'expense','date'=>'2026-12-22','amount'=>$amount,'category'=>'operational','description'=>'Fixture'];}

    public function test_existing_utilization_is_not_an_automatic_holding_shortfall():void
    {
        $p=$this->projection('-9000000000.0000');
        $this->assertSame('0.0000',$p['need']);$this->assertSame('0.0000',$p['surplus']);
        $this->assertSame('9000000000.0000',$p['days'][6]['kmk_used']);$this->assertSame('0.0000',$p['kmk_additional']);
        $this->assertSame('-9000000000.0000',$p['days'][6]['signed_ending']);
    }
    public function test_receipts_repay_used_kmk_before_becoming_cash():void
    {
        $p=$this->projection('-100.0000',[$this->receipt('60.1250')]);
        $this->assertSame('0.0000',$p['days'][0]['ending']);$this->assertSame('39.8750',$p['days'][0]['kmk_used']);
        $this->assertSame('-60.1250',$p['days'][0]['kmk_change']);
        $p=$this->projection('-100.0000',[$this->receipt('150.1250')]);
        $this->assertSame('50.1250',$p['days'][0]['ending']);$this->assertSame('0.0000',$p['days'][0]['kmk_used']);
    }
    public function test_new_utilization_is_disclosed_without_inventing_drawable_limit_or_holding_need():void
    {
        $p=$this->projection('-100.0000',[],[$this->expense('50.1250')]);
        $this->assertSame('50.1250',$p['kmk_additional']);$this->assertSame('UNVERIFIED_LIMIT',$p['facility_feasibility']);
        $this->assertSame('0.0000',$p['need']);$this->assertSame('150.1250',$p['days'][6]['kmk_used']);
        $this->assertSame('50.1250',$p['days'][1]['kmk_change']);
    }
    public function test_non_kmk_negative_and_missing_balances_are_never_zeroed():void
    {
        $p=$this->projection('-100.0000',[],[],'operating');$this->assertSame('-100.0000',$p['days'][0]['ending']);$this->assertSame('100.0000',$p['need']);
        $p=$this->projection(null);$this->assertNull($p['days'][0]['ending']);$this->assertNull($p['days'][0]['kmk_used']);$this->assertNull($p['need']);
    }
    public function test_absent_plan_does_not_claim_zero_additional_kmk_or_known_future_cash():void
    {
        $raw=(new WeeklyCashProjection)->account('2026-12-21','-100.0000',null);
        $p=(new AccountLiquidity)->daily($raw,'-100.0000','kmk');
        $this->assertNull($p['kmk_additional']);$this->assertNull($p['days'][0]['ending']);$this->assertFalse($p['complete']);
    }
    public function test_daily_cash_bridge_and_combined_accounts_are_exact_without_cross_netting_debt():void
    {
        $a=$this->projection('-100.0000',[$this->receipt('150.1250')],[$this->expense('75.2500')]);
        foreach($a['days'] as $d)$this->assertSame($d['ending'],D::add(D::sub(D::add($d['opening'],$d['receipts']),$d['payments']),$d['kmk_change']));
        $b=$this->projection('1000.0000',[],[],'operating');$p=(new WeeklyCashProjection)->combine([$a,$b]);
        $this->assertSame('1000.0000',$p['days'][6]['ending']);$this->assertSame('25.1250',$p['days'][6]['kmk_used']);
        $this->assertSame('974.8750',$p['days'][6]['signed_ending']);
    }
}
