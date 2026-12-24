<?php
namespace App\Services\WorkingCapital;

use App\Models\{BankAccount,CashSnapshot,Company,User};
use App\Services\AccessControl;
use App\Support\Decimal as D;
use DomainException;

/** Frozen approved scope export; missing accounts remain explicit, never draft baselines. */
class WeeklyScopeReport
{
    public function rows(User $u,array $f):array
    {
        $access=app(AccessControl::class);$ids=$f['company_ids'];foreach($ids as $id){$access->authorize($u,'working_capital.view',$id);$access->authorize($u,'working_capital.export',$id);}
        $accounts=BankAccount::whereIn('company_id',$ids)->where('environment',$f['environment'])->where('currency_code',$f['currency'])->where('is_active',true)->orderBy('company_id')->orderBy('id')->limit(1001)->get();if($accounts->count()>1000)throw new DomainException('CASH_ACCOUNT_LIMIT');
        $snapshots=CashSnapshot::where('kind','weekly_plan')->whereIn('bank_account_id',$accounts->modelKeys())->where('week_start',$f['week_start'])->where('cutoff',$f['cutoff'])->where('currency_code',$f['currency'])->where('environment',$f['environment'])->orderBy('revision',($f['baseline']??'first')==='latest'?'desc':'asc')->limit(10001)->get();if($snapshots->count()>10000)throw new DomainException('CASH_PLAN_VERSION_LIMIT');
        $rows=[];$fundingIds=[];$group=[];$approved=0;
        foreach($accounts as $a){$s=$snapshots->firstWhere('bank_account_id',$a->id);$prefix=[$a->company_id,$a->id,$f['week_start'],$f['cutoff'],$f['currency'],$s?->revision??'UNKNOWN',$s?->id??'UNKNOWN'];
            if(!$s){$rows[]=[...$prefix,'missing_baseline','','','UNKNOWN','No approved weekly plan'];$group[$a->company_id][]=null;continue;}
            $p=app(CashEvidence::class)->snapshot($s);$d=$p['input']['data'];foreach(array_unique(array_column($d['selections'],'module')) as $module)$access->authorize($u,$module.'.view',$s->company_id);$approved++;$group[$a->company_id][]=$p['result'];
            if(app(AccountLiquidity::class)->designation($a)==='kmk'){
                foreach(['opening'=>$p['result']['opening']['balance']??null,'ending'=>$p['result']['ending']??null] as $point=>$signed){
                    $split=app(AccountLiquidity::class)->split($signed,'kmk');
                    foreach(['cash_balance','kmk_used','signed_balance'] as $key)$rows[]=[...$prefix,'liquidity_current',$point.'_'.$key,'',$split[$key]??'UNKNOWN','Current KMK designation v'.$a->liquidity_version.' applied to frozen signed baseline; no source rewrite'];
                }
            }
            foreach($d['selections'] as $l)$rows[]=[...$prefix,$l['module'],$l['doc_num'],$l['date'],$l['amount'],'source '.$l['snapshot_id'].' / '.$l['note']];
            foreach($d['expenses'] as $l)$rows[]=[...$prefix,'non_ap',$l['category'],$l['date'],$l['amount'],$l['description']];
            foreach($d['receipts']??[] as $l)$rows[]=[...$prefix,'non_ar',$l['reference'],$l['date'],$l['amount'],$l['description']];
            foreach(['ar','other_receipt','ap','expense','before_funding','funding_in','funding_out','ending','reserve','restricted_cash','free_cash'] as $key)$rows[]=[...$prefix,'frozen_forecast',$key,'',$p['result'][$key]??($key==='other_receipt'?'0.0000':'UNKNOWN'),'Approved at '.$s->approved_at];
            $fundingIds=array_merge($fundingIds,$p['result']['funding_snapshot_ids']??[]);
            if(($f['section']??'plan')==='actual'){$actual=app(WeeklyActual::class)->read($u,$s);foreach(['ar','other_receipt','ap','expense','funding'] as $key){$rows[]=[...$prefix,'actual_final',$key,$actual['as_of'],$actual['actual'][$key]??'UNKNOWN',$actual['status']];$rows[]=[...$prefix,'actual_verified_subset',$key,$actual['as_of'],$actual['known'][$key],'Not a final total'];$rows[]=[...$prefix,'variance_final',$key,$actual['as_of'],$actual['variance'][$key]??'UNKNOWN',$actual['status']];}foreach($actual['unmatched'] as $l)$rows[]=[...$prefix,'actual_unmatched',$l['id'],$l['date'],$l['amount'],$l['state']];foreach($actual['unfulfilled'] as $l)$rows[]=[...$prefix,'unfulfilled',$l['key'],$l['date'],$l['remaining'],'overrun '.$l['overrun']];foreach($actual['timing'] as $l)$rows[]=[...$prefix,'timing',$l['line_key'],$l['date'],$l['amount'],$l['state']];}
        }
        foreach($ids as $id){$positions=$group[$id]??[];if(!$positions){$rows[]=[$id,'UNKNOWN',$f['week_start'],$f['cutoff'],$f['currency'],'UNKNOWN','UNKNOWN','missing_accounts','','','UNKNOWN','No active account in selected currency'];continue;}foreach(['ar','other_receipt','ap','expense','before_funding','funding_in','funding_out','ending','reserve','restricted_cash','free_cash'] as $key){$values=array_map(fn($p)=>$p===null?null:($p[$key]??($key==='other_receipt'?'0.0000':null)),$positions);$value=in_array(null,$values,true)?null:D::sum($values);$rows[]=[$id,'ALL',$f['week_start'],$f['cutoff'],$f['currency'],'SELECTED','MULTIPLE','company_forecast',$key,'',$value??'UNKNOWN','Approved signed per-account baselines; see liquidity_current for cash/KMK separation'];}}
        if(($f['section']??'plan')==='funding')$legs=app(WeeklyPlanning::class)->funding($u,$f['environment'],$f['currency'],$f['week_start'],$f['cutoff'])->filter(fn($s)=>in_array($s->company_id,$ids,true)||in_array($s->counterparty_company_id,$ids,true));
        else $legs=CashSnapshot::where('kind','holding_leg')->whereIn('id',array_unique($fundingIds))->get();
        foreach($legs as $leg){$d=app(CashEvidence::class)->snapshot($leg)['input']['data'];foreach($d['company_ids'] as $id){$access->authorize($u,'working_capital.view',$id);$access->authorize($u,'working_capital.export',$id);}$rows[]=[$leg->company_id,$leg->bank_account_id,$leg->week_start,$leg->cutoff,$leg->currency_code,$leg->revision,$leg->id,($f['section']??'plan')==='funding'?'funding_approved_asof':'frozen_funding',$d['leg'],$d['date'],$d['amount'],'target company '.$d['target_company_id'].' / account '.$d['target_account_id'].' / pool '.($d['pool_id']??'contribution').' / '.$d['mechanism']];}
        return ['rows'=>$rows,'accounts'=>$accounts->count(),'approved'=>$approved,'companies'=>count($ids),'as_of'=>now('Asia/Jakarta')->toIso8601String()];
    }
}
