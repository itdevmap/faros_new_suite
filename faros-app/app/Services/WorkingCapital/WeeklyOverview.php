<?php
namespace App\Services\WorkingCapital;
use App\Models\User;
use App\Support\Decimal as D;
use DomainException;

class WeeklyOverview
{
    public function read(User $u,array $consolidation):array
    {
        $service=app(WeeklyPlanning::class);$week=$consolidation['next_week'];$rows=[];$statuses=[];
        foreach($consolidation['companies'] as $company){$accounts=$company['rows'];$values=[];
            foreach($accounts as $a){$p=null;try{$w=$service->current($a['account_id'],$week);}catch(DomainException){$w=null;$statuses['source_review']=($statuses['source_review']??0)+1;}if($w&&$w->cutoff===$consolidation['cutoff']){try{$p=app(AccountLiquidity::class)->forecast($service->forecast($u,$w),$a['liquidity_type']??'operating');$statuses[$w->status]=($statuses[$w->status]??0)+1;}catch(DomainException){$statuses['source_review']=($statuses['source_review']??0)+1;}}$values[]=$p;}
            $r=['company_id'=>$company['id'],'company'=>$company['code'],'accounts'=>count($accounts),'planned_accounts'=>count(array_filter($values))];
            foreach(['ar','receipts','other_receipt','ap','expense','before_funding','funding_in','funding_out','ending','reserve','free_cash'] as $key){$items=array_map(fn($v)=>$v[match($key){'ending'=>'cash_ending','before_funding'=>'cash_before_funding','free_cash'=>'cash_free',default=>$key}]??null,$values);$r[$key]=$items&&!in_array(null,$items,true)?D::sum($items):null;}$rows[]=$r;
        }
        $totals=[];foreach(['ar','receipts','other_receipt','ap','expense','ending','free_cash'] as $key){$v=array_column($rows,$key);$totals[$key]=$v&&!in_array(null,$v,true)?D::sum($v):null;}
        return ['week'=>$week,'cutoff'=>$consolidation['cutoff'],'rows'=>$rows,'totals'=>$totals,'workflow'=>$statuses];
    }
}
