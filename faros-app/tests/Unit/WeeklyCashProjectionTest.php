<?php
namespace Tests\Unit;

use App\Services\WorkingCapital\WeeklyCashProjection;
use PHPUnit\Framework\TestCase;

class WeeklyCashProjectionTest extends TestCase
{
    private function plan(array $selections=[],array $expenses=[],?string $reserve='10.0000'):array{return ['minimum_cash'=>$reserve,'selections'=>$selections,'expenses'=>$expenses];}
    private function line(string $kind,string $date,string $amount,string $key='doc'):array{return ['id'=>$key,'invoice_key'=>$key,'module'=>$kind,'date'=>$date,'amount'=>$amount];}
    public function test_positive_sunday_preserves_monday_shortfall_and_negative_balance():void
    {
        $r=(new WeeklyCashProjection)->account('2026-12-21','100.0000',$this->plan([$this->line('ap','2026-12-21','150.1250'),$this->line('ar','2026-12-27','200.2500','ar')]));
        $this->assertCount(7,$r['days']);$this->assertSame('-50.1250',$r['days'][0]['ending']);$this->assertSame('150.1250',$r['days'][6]['ending']);$this->assertSame('60.1250',$r['need']);$this->assertSame('2026-12-21',$r['earliest']);$this->assertSame('0.0000',$r['surplus']);
    }
    public function test_missing_opening_plan_and_reserve_remain_unknown():void
    {
        $s=new WeeklyCashProjection;foreach([[null,$this->plan()],['10.0000',null],['10.0000',$this->plan(reserve:null)]] as [$opening,$plan]){$r=$s->account('2026-12-21',$opening,$plan);$this->assertFalse($r['complete']);$this->assertNull($r['need']);$this->assertNull($r['surplus']);}
        $this->assertNull($s->account('2026-12-21',null,$this->plan())['days'][6]['ending']);$this->assertNull($s->account('2026-12-21','10',null)['days'][0]['receipts']);$this->assertNull($s->combine([])['need']);
    }
    public function test_two_funding_legs_are_consolidated_cash_neutral_and_keep_pre_funding_need():void
    {
        $s=new WeeklyCashProjection;$week='2026-12-21';$contribution=['date'=>$week,'amount'=>'30.0000'];$distribution=['date'=>'2026-12-22','amount'=>'25.0000'];
        $a=$s->account($week,'100.0000',$this->plan(),[$contribution+['direction'=>'out']]);$h=$s->account($week,'10.0000',$this->plan(),[$contribution+['direction'=>'in'],$distribution+['direction'=>'out']]);$b=$s->account($week,'-20.0000',$this->plan(),[$distribution+['direction'=>'in']]);
        $group=$s->combine([$a,$h,$b]);$last=$group['days'][6];$this->assertSame('90.0000',$last['ending']);$this->assertSame('90.0000',$last['before_funding']);$this->assertSame('55.0000',\App\Support\Decimal::sum(array_column($group['days'],'funding_in')));$this->assertSame('55.0000',\App\Support\Decimal::sum(array_column($group['days'],'funding_out')));$this->assertSame('30.0000',$group['need']);$this->assertSame($week,$group['earliest']);$this->assertTrue($group['complete']);
    }
    public function test_partial_values_expenses_and_probability_do_not_silently_weight_receipts():void
    {
        $s=new WeeklyCashProjection;$line=$this->line('ar','2026-12-21','60.1250')+['probability'=>10];$r=$s->account('2026-12-21','100.0000',$this->plan([$line],[['id'=>'cost','category'=>'salary','description'=>'Synthetic salary','date'=>'2026-12-22','amount'=>'20.0250']]));
        $this->assertSame('160.1250',$r['days'][0]['ending']);$this->assertSame('140.1000',$r['days'][6]['ending']);$this->assertSame('20.0250',$r['categories']['salary']);$this->assertCount(2,$r['lines']);
        $partial=$s->combine([$r,$s->account('2026-12-21',null,$this->plan())]);$this->assertNull($partial['days'][6]['ending']);$this->assertNull($partial['surplus']);$this->assertFalse($partial['complete']);
    }
    public function test_restricted_cash_is_a_visible_portion_of_gross_reserve_without_double_deduction():void
    {
        $s=new WeeklyCashProjection;$plan=$this->plan(reserve:'20.0000')+['restricted_cash'=>'15.0000'];$p=$s->account('2026-12-21','100.0000',$plan);$this->assertSame('80.0000',$p['days'][0]['free']);$this->assertSame('15.0000',$p['days'][0]['restricted_cash']);$this->assertSame('80.0000',$p['surplus']);$unknown=$s->account('2026-12-21','100.0000',$this->plan(reserve:'20.0000'));$this->assertNull($unknown['days'][0]['restricted_cash']);$this->assertSame('80.0000',$unknown['surplus']);
    }
}
