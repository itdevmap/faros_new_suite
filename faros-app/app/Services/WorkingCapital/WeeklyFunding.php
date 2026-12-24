<?php
namespace App\Services\WorkingCapital;
use App\Models\{CashWorkflow,CashSnapshot,User};
use App\Support\Decimal as D;
use DomainException;

/** Feasibility of approved conditional cash planning; never executes either leg. */
class WeeklyFunding
{
    private ?CashWorkflow $replacement=null;
    /** Revisions must preserve every approved outgoing/incoming dependency. */
    public function validatePlanCommitments(User $u,CashWorkflow $plan):void
    {
        $legs=app(WeeklyPlanning::class)->funding($u,$plan->environment,$plan->currency_code,$plan->week_start,null);
        $previous=$this->replacement;$this->replacement=$plan;
        try{foreach($legs as $s){$d=$s->payload['input']['data'];if($s->company_id!==$plan->company_id&&$d['target_company_id']!==$plan->company_id)continue;if($s->cutoff!==$plan->cutoff)throw new DomainException('WEEKLY_FUNDING_CUTOFF_LOCKED');$this->validate($u,CashWorkflow::findOrFail($s->cash_workflow_id));}}finally{$this->replacement=$previous;}
    }
    public function validate(User $u,CashWorkflow $w):array
    {
        $service=app(WeeklyPlanning::class);$d=$w->payload['data'];$a=$service->account($u,$w->bank_account_id);$b=$service->account($u,$d['target_account_id']);
        $service->holdingScope($a,$b,$d);
        if(app(AccountLiquidity::class)->designation($a)==='kmk'||app(AccountLiquidity::class)->designation($b)==='kmk')throw new DomainException('WEEKLY_KMK_FUNDING_POLICY_REQUIRED');
        $targetSource=\App\Models\SapDataSource::findOrFail($b->sap_data_source_id);
        if($b->version!==$d['target_account_version']||$targetSource->version!==$d['target_source_version']||$targetSource->id!==$d['target_source_id']||$targetSource->company_db!==$d['target_company_db']||$b->environment!==$d['target_environment'])throw new DomainException('CASH_MASTER_CHANGED');
        $ancestors=[];$ancestorTargets=[];$parent=$w->revision_of_id;
        while($parent){if(count($ancestors)>100)throw new DomainException('CASH_PLAN_VERSION_LIMIT');$old=app(WeeklyPlanning::class)->read($u,$parent);if($old->kind!=='holding_leg'||$old->bank_account_id!==$w->bank_account_id)throw new DomainException('CASH_NAMESPACE_INTEGRITY');$ancestors[]=$old->id;$ancestorTargets[]=$old->payload['data']['target_account_id'];$parent=$old->revision_of_id;}
        if($ancestors){$oldSnapshots=CashSnapshot::where('kind','holding_leg')->whereIn('cash_workflow_id',$ancestors)->pluck('id')->all();foreach(app(WeeklyPlanning::class)->funding($u,$w->environment,$w->currency_code,null,null) as $existing)if(in_array($existing->payload['input']['data']['pool_id'],$oldSnapshots,true))throw new DomainException('WEEKLY_FUNDING_REVISION_HAS_DEPENDENTS');foreach(array_unique([$a->id,$b->id,...$ancestorTargets]) as $bank)foreach(app(WeeklyActualLink::class)->approved($u,$bank) as $entry)if(in_array(substr($entry->payload['input']['data']['line_key'],8),$oldSnapshots,true)&&str_starts_with($entry->payload['input']['data']['line_key'],'funding:'))throw new DomainException('WEEKLY_FUNDING_REVISION_HAS_ACTUAL');}
        $source=$this->plan($u,$a->id,$w);$target=$this->plan($u,$b->id,$w);$p=$source->payload['input']['data'];
        $balance=$service->balance($u,$a->id,$w->cutoff)['balance'];$targetBalance=$service->balance($u,$b->id,$w->cutoff)['balance'];
        if($balance===null||$targetBalance===null||($p['minimum_cash']??null)===null)throw new DomainException('WEEKLY_FUNDING_OPENING_UNKNOWN');
        $capacity=D::sub($balance,$p['minimum_cash']);foreach($p['selections'] as $l){if($l['module']==='ap')$capacity=D::sub($capacity,$l['amount']);}foreach($p['expenses'] as $l)$capacity=D::sub($capacity,$l['amount']);
        $capacity=D::add($capacity,$this->actualAdjustment($u,$a->id,$w,$p));
        $legs=$service->funding($u,$w->environment,$w->currency_code,null,null);$pool=null;$poolUsed='0.0000';
        $realized=app(WeeklyActualLink::class)->approved($u,$a->id);$released=[];foreach($realized as $actual){$v=$actual->payload['input']['data'];if(str_starts_with($v['line_key'],'funding:')&&$actual->payload['result']['date']<=$w->cutoff){$key=substr($v['line_key'],8);$released[$key]=D::add($released[$key]??'0',$v['amount']);}}
        $companyCapacity=$this->company($u,$a->company_id,$w)['capacity'];$targetNeed=$this->company($u,$b->company_id,$w)['need'];
        $legacy=CashSnapshot::where('kind','funding')->where('company_id',$a->company_id)->where('environment',$w->environment)->where('currency_code',$w->currency_code)->limit(1001)->get();if($legacy->count()>1000)throw new DomainException('CASH_FUNDING_LIMIT');
        foreach($legacy as $old){foreach([$old->company_id,$old->counterparty_company_id] as $company)app(\App\Services\AccessControl::class)->authorize($u,'working_capital.view',$company);$original=app(CashEvidence::class)->snapshot($old)['input']['data'];$closed=app(CashReportService::class)->closures($w->environment,$w->currency_code,now('Asia/Jakarta')->toDateString(),app(\App\Services\AccessControl::class)->companyIds($u,'working_capital.view'),$old->bank_account_id);$remaining=$original['amount'];foreach($closed as $claim)if($claim['funding_snapshot_id']===$old->id&&($claim['kind']==='funding_cancel'||$claim['expected_date']<=$w->cutoff))$remaining=D::sub($remaining,$claim['amount']);if(D::cmp($remaining,'0')<0)throw new DomainException('CASH_FUNDING_CLOSURE_CAPACITY');if($old->bank_account_id===$a->id)$capacity=D::sub($capacity,$remaining);$companyCapacity=D::sub($companyCapacity,$remaining);}
        foreach($legs as $s){if($s->cash_workflow_id===$w->id||in_array($s->cash_workflow_id,$ancestors,true))continue;$l=$s->payload['input']['data'];$remaining=D::sub($l['amount'],$released[$s->id]??'0');if(D::cmp($remaining,'0')<0)throw new DomainException('WEEKLY_ACTUAL_ALREADY_ALLOCATED');if($s->bank_account_id===$a->id)$capacity=D::sub($capacity,$remaining);if($s->company_id===$a->company_id)$companyCapacity=D::sub($companyCapacity,$remaining);if($l['date']<=$d['date']&&$s->cutoff===$w->cutoff&&$s->week_start===$w->week_start){if($l['target_account_id']===$a->id)$capacity=D::add($capacity,$remaining);if($l['target_company_id']===$a->company_id)$companyCapacity=D::add($companyCapacity,$remaining);if($l['target_company_id']===$b->company_id)$targetNeed=D::sub($targetNeed,$l['amount']);if($s->company_id===$b->company_id)$targetNeed=D::add($targetNeed,$l['amount']);}
            if(($l['pool_id']??null)===$d['pool_id']&&$d['pool_id']!==null)$poolUsed=D::add($poolUsed,$l['amount']);if($s->id===$d['pool_id'])$pool=$s;
        }
        if($d['leg']==='distribution'){
            if(!$pool)throw new DomainException('WEEKLY_APPROVED_POOL_REQUIRED');$pd=$pool->payload['input']['data'];
            if($pd['leg']!=='contribution'||$pd['target_account_id']!==$a->id||$pd['date']>$d['date']||$pool->week_start!==$w->week_start||$pool->cutoff!==$w->cutoff||D::cmp(D::add($poolUsed,$d['amount']),$pd['amount'])>0)throw new DomainException('WEEKLY_POOL_CAPACITY_OR_TIMING');
            if(D::cmp($targetNeed,$d['amount'])<0)throw new DomainException('WEEKLY_FUNDING_EXCEEDS_NEED');
        }elseif($d['pool_id']!==null)throw new DomainException('WEEKLY_CONTRIBUTION_POOL_INVALID');
        if(D::cmp($capacity,$d['amount'])<0||D::cmp($companyCapacity,$d['amount'])<0)throw new DomainException('CASH_FUNDING_CAPACITY_EXCEEDED');
        // Future AR estimates cannot fund a guaranteed outgoing contribution.
        return ['capacity'=>$capacity,'pool_id'=>$pool?->id,'planning_only'=>true,'conditional_on_contribution'=>$d['leg']==='distribution'];
    }
    private function plan(User $u,int $account,CashWorkflow $leg):CashSnapshot
    {
        if($this->replacement&&$this->replacement->bank_account_id===$account&&$this->replacement->week_start===$leg->week_start&&$this->replacement->cutoff===$leg->cutoff)return new CashSnapshot(['payload'=>['input'=>$this->replacement->payload]]);
        $s=CashSnapshot::where('kind','weekly_plan')->where('bank_account_id',$account)->where('week_start',$leg->week_start)->where('cutoff',$leg->cutoff)->orderByDesc('revision')->first();
        if(!$s)throw new DomainException('WEEKLY_APPROVED_PLAN_REQUIRED');app(WeeklyPlanning::class)->read($u,$s->cash_workflow_id);app(CashEvidence::class)->snapshot($s);return $s;
    }
    private function company(User $u,int $company,CashWorkflow $leg):array
    {
        $accounts=\App\Models\BankAccount::where('company_id',$company)->where('environment',$leg->environment)->where('currency_code',$leg->currency_code)->where('is_active',true)->get();$capacity=$need='0.0000';
        if($accounts->isEmpty())throw new DomainException('WEEKLY_FUNDING_OPENING_UNKNOWN');
        foreach($accounts as $a){$snapshot=$this->plan($u,$a->id,$leg);$p=$snapshot->payload['input']['data'];$opening=app(WeeklyPlanning::class)->balance($u,$a->id,$leg->cutoff)['balance'];if($opening===null||$p['minimum_cash']===null)throw new DomainException('WEEKLY_FUNDING_OPENING_UNKNOWN');$openingCash=app(AccountLiquidity::class)->split($opening,app(AccountLiquidity::class)->designation($a))['cash_balance'];$cash=D::sub($openingCash,$p['minimum_cash']);$ending=$opening;
            foreach($p['selections'] as $l){if($l['module']==='ar')$ending=D::add($ending,$l['amount']);else{$ending=D::sub($ending,$l['amount']);$cash=D::sub($cash,$l['amount']);}}
            foreach($p['expenses'] as $l){$ending=D::sub($ending,$l['amount']);$cash=D::sub($cash,$l['amount']);}$adjustment=$this->actualAdjustment($u,$a->id,$leg,$p);$capacity=D::add($capacity,D::add($cash,$adjustment));$daily=app(WeeklyCashProjection::class)->account($leg->week_start,D::add($opening,$adjustment),$p);$daily=app(AccountLiquidity::class)->daily($daily,D::add($opening,$adjustment),app(AccountLiquidity::class)->designation($a));$need=D::add($need,$daily['need']);
        }return compact('capacity','need');
    }
    /** Deduct unplanned/overrun bank outflows after opening, without deducting planned costs twice. */
    private function actualAdjustment(User $u,int $account,CashWorkflow $leg,array $plan):string
    {
        $until=min($leg->payload['data']['date'],now('Asia/Jakarta')->toDateString());
        $txs=\App\Models\BankTransaction::where('bank_account_id',$account)->where('environment',$leg->environment)->where('currency_code',$leg->currency_code)->where('transaction_date','>',$leg->cutoff)->where('transaction_date','<=',$until)->limit(10001)->get();if($txs->count()>10000)throw new DomainException('REPORT_TRANSACTION_LIMIT');if($txs->isEmpty())return '0.0000';
        foreach(['bank.statement.view','bank.match.view'] as $right)app(\App\Services\AccessControl::class)->authorize($u,$right,\App\Models\BankAccount::findOrFail($account)->company_id);
        foreach($txs->pluck('approved_statement_snapshot_id')->unique() as $id)app(CashEvidence::class)->statement(\App\Models\ApprovedStatementSnapshot::findOrFail($id));
        $out='0.0000';foreach($txs as $tx){$signed=D::sub($tx->credit_amount,$tx->debit_amount);if(D::cmp($signed,'0')<0)$out=D::add($out,D::abs($signed));}
        $planned=[];foreach($plan['selections'] as $l)if($l['module']==='ap')$planned['ap|'.$l['invoice_key']]=$l['amount'];foreach($plan['expenses'] as $l)$planned['expense:'.$l['id']]=$l['amount'];
        $used=[];$fundingCovered='0.0000';foreach(app(WeeklyActualLink::class)->approved($u,$account) as $s){$d=$s->payload['input']['data'];if(!$txs->contains('id',$d['transaction_id'])||D::cmp($s->payload['result']['signed'],'0')>=0)continue;app(CashEvidence::class)->matched($txs->firstWhere('id',$d['transaction_id']),now('Asia/Jakarta')->toDateString());if(str_starts_with($d['line_key'],'funding:'))$fundingCovered=D::add($fundingCovered,$d['amount']);elseif($s->week_start===$leg->week_start&&$s->cutoff===$leg->cutoff)$used[$d['line_key']]=D::add($used[$d['line_key']]??'0',$d['amount']);}
        $covered=$fundingCovered;foreach($used as $key=>$value){$limit=$planned[$key]??'0';$covered=D::add($covered,D::cmp($value,$limit)<0?$value:$limit);}if(D::cmp($covered,$out)>0)throw new DomainException('WEEKLY_ACTUAL_ALREADY_ALLOCATED');return D::sub('0',D::sub($out,$covered));
    }

}
