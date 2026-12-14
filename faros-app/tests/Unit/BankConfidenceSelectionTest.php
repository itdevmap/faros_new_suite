<?php
namespace Tests\Unit;

use App\Services\Reconciliation\BankConfidenceSelection;
use DomainException;
use Tests\TestCase;

class BankConfidenceSelectionTest extends TestCase
{
    private function candidate(int $score=90,string $key='one'):array
    {
        return ['key'=>$key,'economic_key'=>$key,'eligible'=>true,'confidence'=>['score'=>$score],
            'hard_constraints'=>array_fill_keys(['namespace_currency','direction','within_seven_days_and_cutoff','positive_capacity','exact_residual_amount','strong_reference','verified_relationship','search_coverage_complete'],true)];
    }
    public function test_inclusive_ninety_and_higher_with_a_unique_best_candidate():void
    {
        foreach([90,91,100] as $score)$this->assertSame('one',app(BankConfidenceSelection::class)->choose([$this->candidate(89,'other'),$this->candidate($score)],90)['key']);
        $this->assertNull(app(BankConfidenceSelection::class)->choose([$this->candidate(89)],90));
    }
    public function test_equal_high_scores_never_use_order_or_key_to_break_the_tie():void
    {
        foreach([90,100] as $score){$a=$this->candidate($score,'one');$b=$this->candidate($score,'two');
            $this->assertNull(app(BankConfidenceSelection::class)->choose([$a,$b],90));
            $this->assertNull(app(BankConfidenceSelection::class)->choose([$b,$a],90));}
    }
    public function test_score_one_hundred_cannot_bypass_any_hard_gate_or_missing_proof():void
    {
        $valid=$this->candidate(100);
        foreach(array_keys($valid['hard_constraints']) as $gate){$c=$valid;$c['hard_constraints'][$gate]=false;$this->assertNull(app(BankConfidenceSelection::class)->choose([$c],90));unset($c['hard_constraints'][$gate]);$this->assertNull(app(BankConfidenceSelection::class)->choose([$c],90));}
        $valid['hard_constraints']['bank_partner_consistent']=false;
        $this->assertNull(app(BankConfidenceSelection::class)->choose([$valid],90));
    }
    public function test_ineligible_and_invalid_scores_are_never_selected():void
    {
        $c=$this->candidate(100);$c['eligible']=false;$this->assertNull(app(BankConfidenceSelection::class)->choose([$c],90));
        $c=$this->candidate(101);$this->assertNull(app(BankConfidenceSelection::class)->choose([$c],90));
    }
    public function test_threshold_is_source_scoped_and_disabled_by_default():void
    {
        config(['v2.confidence_match_thresholds'=>[3=>90]]);$p=app(BankConfidenceSelection::class);
        $this->assertSame(90,$p->threshold(3));$this->assertNull($p->threshold(2));$this->assertNull($p->choose([$this->candidate()],null));
    }
    public function test_invalid_threshold_fails_closed():void
    {
        config(['v2.confidence_match_thresholds'=>[3=>89]]);$this->expectException(DomainException::class);app(BankConfidenceSelection::class)->threshold(3);
    }
}
