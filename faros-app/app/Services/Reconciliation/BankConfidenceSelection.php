<?php
namespace App\Services\Reconciliation;

use DomainException;

/** Provisional matching only. Financial autoapproval still requires a unique exact candidate. */
class BankConfidenceSelection
{
    public const VERSION = 'bank-confidence-v1';

    public function threshold(int $sourceId): ?int
    {
        $thresholds=config('v2.confidence_match_thresholds',[]);
        if(!is_array($thresholds))throw new DomainException('BANK_CONFIDENCE_POLICY_INVALID');
        if(!array_key_exists($sourceId,$thresholds))return null;
        $score=$thresholds[$sourceId];
        if(!is_int($score)||$score<90||$score>100)throw new DomainException('BANK_CONFIDENCE_POLICY_INVALID');
        return $score;
    }

    public function choose(array $candidates, ?int $minimum): ?array
    {
        if($minimum===null)return null;
        $eligible = $this->meetsThreshold($candidates, $minimum);
        if(!$eligible)return null;
        $highest=max(array_column(array_column($eligible,'confidence'),'score'));
        $best=array_values(array_filter($eligible,fn($c)=>$c['confidence']['score']===$highest));
        return count($best)===1?$best[0]:null;
    }

    public function meetsThreshold(array $candidates, ?int $minimum): array
    {
        if ($minimum === null) { return $candidates; }
        if($minimum<90||$minimum>100)throw new DomainException('BANK_CONFIDENCE_POLICY_INVALID');
        return array_values(array_filter($candidates,function($c)use($minimum){
            if(($c['eligible']??false)!==true||!is_int($c['confidence']['score']??null)||$c['confidence']['score']<$minimum||$c['confidence']['score']>100)return false;
            foreach(['namespace_currency','direction','within_seven_days_and_cutoff','positive_capacity','exact_residual_amount','strong_reference','verified_relationship','search_coverage_complete'] as $gate){if(($c['hard_constraints'][$gate]??false)!==true)return false;}
            return !in_array(false,$c['hard_constraints'],true);
        }));
    }

    public function provisional(string $reason): bool
    {
        return in_array($reason,['UNIQUE_EXACT_PROVISIONAL','CONFIDENCE_SCORE_PROVISIONAL','CAPACITY_EXACT_PROVISIONAL','GROUP_EXACT_PROVISIONAL','INVOICE_PAYEE_EXACT_PROVISIONAL','ACCOUNT_NARRATIVE_EXACT_PROVISIONAL'],true);
    }
}
