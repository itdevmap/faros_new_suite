<?php
namespace App\Services\WorkingCapital;
use App\Models\{ApprovedStatementSnapshot,BankTransaction,CashSnapshot,User};
use App\Services\AccessControl;
use App\Services\Reconciliation\{BankReconciliation,BankGlOpeningEvidence};
use App\Support\Decimal as D;
use Carbon\CarbonImmutable as C;
use DomainException;

/** Approved baseline and separately approved verified actual allocations. */
class WeeklyActual
{
    public function read(User $u,CashSnapshot $s):array
    {
        $planning=app(WeeklyPlanning::class);$w=$planning->read($u,$s->cash_workflow_id);$proof=app(CashEvidence::class)->snapshot($s);
        foreach(array_unique(array_column($proof['input']['data']['selections'],'module')) as $module)app(AccessControl::class)->authorize($u,$module.'.view',$s->company_id);
        foreach(['bank.statement.view','bank.match.view'] as $right)app(AccessControl::class)->authorize($u,$right,$s->company_id);
        $a=$planning->account($u,$s->bank_account_id);$end=C::parse($s->week_start)->addDays(6)->toDateString();$asof=C::now('Asia/Jakarta')->toDateString();$known=['ar'=>'0.0000','ap'=>'0.0000','expense'=>'0.0000','funding'=>'0.0000'];$matched=[];$used=[];$timing=[];
        $known['other_receipt']='0.0000';
        $plannedDates=[];foreach($proof['input']['data']['selections'] as $l)$plannedDates[$l['module'].'|'.$l['invoice_key']]=$l['date'];foreach($proof['input']['data']['expenses'] as $l)$plannedDates['expense:'.$l['id']]=$l['date'];foreach($proof['input']['data']['receipts']??[] as $l)$plannedDates['receipt:'.$l['id']]=$l['date'];
        $links=app(WeeklyActualLink::class)->approved($u,$a->id);
        foreach($links as $link){$d=$link->payload['input']['data'];$r=$link->payload['result'];$tx=BankTransaction::where('bank_account_id',$a->id)->findOrFail($d['transaction_id']);$sameWeek=$link->week_start===$s->week_start&&$link->cutoff===$s->cutoff;if(!$sameWeek&&($tx->transaction_date<$s->week_start||$tx->transaction_date>$end))continue;$bank=app(CashEvidence::class)->matched($tx,$asof);
            if($tx->transaction_date<=$link->cutoff||$r['transaction_id']!==$tx->id||$r['bank_amount']!==$bank['amount'])throw new DomainException('WEEKLY_ACTUAL_SCOPE');
            $key=$d['line_key'];$type=$r['type'];$value=$type==='funding'&&D::cmp($bank['signed'],'0')<0?D::sub('0',$d['amount']):$d['amount'];$inWeek=$tx->transaction_date>=$s->week_start&&$tx->transaction_date<=$end;if($inWeek)$known[$type]=D::add($known[$type],$value);$plannedDate=($sameWeek?$plannedDates[$key]??null:null)??$r['planned_date']??null;if(!$inWeek||($plannedDate!==null&&$plannedDate!==$tx->transaction_date))$timing[]=['transaction_id'=>$tx->id,'line_key'=>$key,'planned_date'=>$plannedDate,'date'=>$tx->transaction_date,'days'=>$plannedDate===null?null:(int)C::parse($plannedDate)->diffInDays(C::parse($tx->transaction_date),false),'amount'=>$value,'state'=>$inWeek?'DATE_VARIANCE':'OUTSIDE_PLANNED_WEEK'];
            if($link->week_start===$s->week_start&&$link->cutoff===$s->cutoff){$matched[$key]??=['amount'=>'0.0000','transactions'=>[]];$matched[$key]['amount']=D::add($matched[$key]['amount'],$d['amount']);$matched[$key]['transactions'][]=$tx->id;}$used[$tx->id]=D::add($used[$tx->id]??'0',$d['amount']);
        }
        $txs=BankTransaction::where('bank_account_id',$a->id)->where('company_id',$a->company_id)->where('environment',$a->environment)->where('currency_code',$a->currency_code)->whereBetween('transaction_date',[$s->week_start,min($end,$asof)])->orderBy('transaction_date')->limit(10001)->get();
        if($txs->count()>10000)throw new DomainException('REPORT_TRANSACTION_LIMIT');$unmatched=[];
        foreach($txs as $tx){$amount=D::abs(D::sub($tx->credit_amount,$tx->debit_amount));$remaining=D::sub($amount,$used[$tx->id]??'0');if(D::cmp($remaining,'0')<0)throw new DomainException('WEEKLY_ACTUAL_ALREADY_ALLOCATED');if(D::cmp($remaining,'0')>0)$unmatched[]=['id'=>$tx->id,'date'=>$tx->transaction_date,'amount'=>$remaining,'state'=>'ACTUAL_UNLINKED_OR_PARTIAL'];}
        $remaining=[];foreach($proof['input']['data']['selections'] as $l){$key=$l['module'].'|'.$l['invoice_key'];$value=$matched[$key]['amount']??'0';$remaining[]=['key'=>$key,'document'=>$l['doc_num'],'module'=>$l['module'],'planned'=>$l['amount'],'actual'=>$value,'remaining'=>D::sub($l['amount'],$value),'date'=>$l['date']];}
        foreach($proof['input']['data']['expenses'] as $i=>$l){$key='expense:'.$l['id'];$value=$matched[$key]['amount']??'0';$remaining[]=['key'=>$key,'document'=>$l['description'],'module'=>'expense','planned'=>$l['amount'],'actual'=>$value,'remaining'=>D::sub($l['amount'],$value),'date'=>$l['date']];}
        foreach($proof['result']['funding_snapshot_ids']??[] as $id){$leg=CashSnapshot::where('kind','holding_leg')->findOrFail($id);$p=app(CashEvidence::class)->snapshot($leg)['input']['data'];foreach([$leg->company_id,$p['target_company_id']] as $company)app(AccessControl::class)->authorize($u,'working_capital.view',$company);$key='funding:'.$id;$value=$matched[$key]['amount']??'0';$remaining[]=['key'=>$key,'document'=>'Leg '.($p['leg']==='contribution'?'A':'B').' #'.substr($id,0,8),'module'=>'funding','planned'=>$p['amount'],'actual'=>$value,'remaining'=>D::sub($p['amount'],$value),'date'=>$p['date']];}
        foreach($proof['input']['data']['receipts']??[] as $l){$key='receipt:'.$l['id'];$value=$matched[$key]['amount']??'0';$remaining[]=['key'=>$key,'document'=>$l['reference'],'module'=>'other_receipt','planned'=>$l['amount'],'actual'=>$value,'remaining'=>D::sub($l['amount'],$value),'date'=>$l['date']];}
        foreach($remaining as &$line){$line['overrun']=D::cmp($line['remaining'],'0')<0?D::abs($line['remaining']):'0.0000';if(D::cmp($line['remaining'],'0')<0)$line['remaining']='0.0000';}unset($line);
        $days=[];$statements=ApprovedStatementSnapshot::where('bank_account_id',$a->id)->where('period_start','<=',$end)->where('period_end','>=',$s->week_start)->limit(101)->get();if($statements->count()>100)throw new DomainException('CASH_STATEMENT_LIMIT');
        foreach($statements as $st){app(CashEvidence::class)->statement($st);for($date=C::parse(max($st->period_start,$s->week_start));$date->toDateString()<=min($st->period_end,$end,$asof);$date=$date->addDay())$days[$date->toDateString()]=true;}
        $closing=$planning->balance($u,$a->id,$end);$gl=null;$glReason=null;
        if($closing['balance']!==null&&$end<$asof){try{$source=app(CashEvidence::class)->latestSource($a->sap_data_source_id,$end,$end);if($source){$e=app(CashEvidence::class)->source($source->id,['JournalEntries','ChartOfAccounts'],$end);$lines=app(BankReconciliation::class)->lines($e,$a,$end);$gl=app(BankGlOpeningEvidence::class)->closing($e,$a,$lines,$end);}}catch(DomainException){$glReason='GL_CLOSING_NOT_VERIFIED';}}
        $complete=$end<$asof&&count($days)===7&&$unmatched===[]&&$closing['balance']!==null&&$gl!==null&&D::cmp($closing['balance'],$gl)===0;
        $f=$proof['result'];$plannedFunding=D::sub($f['funding_in'],$f['funding_out']);$variance=['ar'=>$complete?D::sub($known['ar'],$f['ar']):null,'ap'=>$complete?D::sub($f['ap'],$known['ap']):null,'expense'=>$complete?D::sub($f['expense'],$known['expense']):null,'funding'=>$complete?D::sub($known['funding'],$plannedFunding):null];
        $variance['other_receipt']=$complete?D::sub($known['other_receipt'],$f['other_receipt']??'0'):null;
        $accuracy=array_fill_keys(['ar','other_receipt','ap','expense','funding'],null);if($complete)foreach($accuracy as $category=>$_){$budget=$category==='funding'?$plannedFunding:($f[$category]??'0');$diff=D::abs(D::sub($known[$category],$budget));if(D::cmp($budget,'0')===0)$accuracy[$category]=D::cmp($diff,'0')===0?'100.0000':'0.0000';else{$percentage=D::sub('100',bcdiv(bcmul($diff,'100',8),D::abs($budget),4));$accuracy[$category]=D::cmp($percentage,'0')<0?'0.0000':$percentage;}}
        return ['snapshot_id'=>$s->id,'revision'=>$s->revision,'as_of'=>$asof,'week_end'=>$end,'complete'=>$complete,'covered_days'=>count($days),'known'=>$known,'actual'=>$complete?$known:null,'variance'=>$variance,'accuracy'=>$accuracy,'matched'=>$matched,'unmatched'=>$unmatched,'unfulfilled'=>$remaining,'timing'=>$timing,'closing'=>$closing,'gl_closing'=>$gl,'gl_reason'=>$glReason,'status'=>$complete?'COMPLETE':'PARTIAL_OR_NOT_YET_VERIFIED'];
    }
}
