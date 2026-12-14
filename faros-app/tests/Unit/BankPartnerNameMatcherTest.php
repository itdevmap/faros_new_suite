<?php
namespace Tests\Unit;

use App\Services\Reconciliation\BankPartnerNameMatcher;
use PHPUnit\Framework\TestCase;

class BankPartnerNameMatcherTest extends TestCase
{
    private function catalog(): array
    {
        return ['QA_VENDOR'=>['names'=>[['SYNTHETIC','NATURA','RESOURCES']],'types'=>['vendor']], 'QA_CUSTOMER'=>['names'=>[['ALPHA','MERCHANT','INDONESIA']],'types'=>['customer']]];
    }
    public function test_full_name_normalizes_case_punctuation_and_corporate_position(): void
    {
        $r=new BankPartnerNameMatcher();
        foreach(['BI-FAST DB TRANSFER KE 451 PT. Synthetic Natura Resources KBB','TRF synthetic natura resources, PT.','SYNTHETIC NATURA RESOURCES CV'] as $text){
            $v=$r->resolve($text,'',$this->catalog());$this->assertSame('matched',$v['status']);$this->assertSame('QA_VENDOR',$v['code']);
        }
    }
    public function test_terminal_shortened_name_requires_distinctive_unique_prefix():void
    {
        $r=new BankPartnerNameMatcher();$v=$r->resolve('BI-FAST DB TRANSFER KE 451 PT SYNTHETIC NATURA KBB','',$this->catalog());
        $this->assertSame('QA_VENDOR',$v['code']);$this->assertSame('unique_terminal_name_prefix',$v['method']);
        foreach(['TRF SYNTHETIC','TRF NATURA','TRF NATURA RESOURCES','TRF SYNTHETIC NATURA OTHER','TRF SYNTHETICNATURA'] as $text)$this->assertSame('unproven',$r->resolve($text,'',$this->catalog())['status']);
    }
    public function test_full_or_short_name_collisions_across_codes_are_ambiguous():void
    {
        $r=new BankPartnerNameMatcher();$c=$this->catalog();$c['OTHER']=['names'=>[['SYNTHETIC','NATURA','TRADING']],'types'=>['vendor']];
        $this->assertSame('ambiguous',$r->resolve('TRF SYNTHETIC NATURA KBB','',$c)['status']);
        $c['OTHER']=$c['QA_VENDOR'];$this->assertSame('ambiguous',$r->resolve('SYNTHETIC NATURA RESOURCES','',$c)['status']);
    }
    public function test_multiple_named_parties_are_not_selected_arbitrarily():void
    {
        $r=new BankPartnerNameMatcher();$this->assertSame('ambiguous',$r->resolve('SYNTHETIC NATURA RESOURCES ALPHA MERCHANT INDONESIA','',$this->catalog())['status']);
    }
    public function test_exact_native_code_uses_whole_token_boundaries_and_can_appear_in_reference():void
    {
        $r=new BankPartnerNameMatcher();$c=['VL-Q0035'=>['names'=>[],'types'=>['vendor']]];
        $this->assertSame('VL-Q0035',$r->resolve('TRF','VL-Q0035',$c)['code']);
        foreach(['XVL-Q0035','VL-Q00351'] as $text)$this->assertSame('unproven',$r->resolve($text,'',$c)['status']);
    }
    public function test_native_code_and_another_named_partner_conflict():void
    {
        $r=new BankPartnerNameMatcher();$c=$this->catalog();$c['VL-Q0035']=$c['QA_VENDOR'];unset($c['QA_VENDOR']);
        $this->assertSame('ambiguous',$r->resolve('ALPHA MERCHANT INDONESIA','VL-Q0035',$c)['status']);
    }
    public function test_generic_short_names_and_unbounded_descriptions_are_unproved():void
    {
        $r=new BankPartnerNameMatcher();
        foreach(['JAYA','RESOURCES','ABADI','ABC'] as $token)$this->assertSame('unproven',$r->resolve($token,'',['CODE'=>['names'=>[[$token]],'types'=>['vendor']]])['status']);
        $this->assertSame('unproven',$r->resolve(str_repeat('x',2001),'',$this->catalog())['status']);
    }
    public function test_wrong_partner_gl_account_and_historical_name_conflict_cannot_gain_points():void
    {
        $r=new BankPartnerNameMatcher();$v=$r->resolve('SYNTHETIC NATURA RESOURCES','',$this->catalog());
        foreach([['code'=>'OTHER','type'=>'vendor'],['code'=>null,'type'=>'account'],['code'=>'QA_VENDOR','type'=>'vendor','name_conflict'=>true]] as $bp){$x=$r->verify($v,$bp);$this->assertFalse($x['matched']);$this->assertFalse($x['compatible']);}
        $this->assertTrue($r->verify($v,['code'=>'QA_VENDOR','type'=>'vendor'])['matched']);
        $this->assertTrue($r->verify(null,[])['compatible']);
    }
}
