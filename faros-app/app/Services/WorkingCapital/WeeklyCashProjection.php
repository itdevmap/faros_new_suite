<?php

namespace App\Services\WorkingCapital;

use App\Support\Decimal as D;
use Carbon\CarbonImmutable as C;

/** Derived exclusively from authenticated weekly plans and approved funding. No financial writes. */
class WeeklyCashProjection
{
    public function account(string $week, ?string $opening, ?array $plan, array $funding = []): array
    {
        $days=[];$lines=[];$categories=[];$balance=$opening;$before=$opening;
        $reserve=$plan['minimum_cash']??null;$earliest=null;$need=$reserve===null||$opening===null||$plan===null?null:'0.0000';$surplus=$need;
        foreach(range(0,6) as $offset){
            $date=C::parse($week)->addDays($offset)->toDateString();
            $receipts=$payments=$expense=$incoming=$outgoing='0.0000';$keys=[];
            foreach($plan['selections']??[] as $line){
                if($line['date']!==$date)continue;
                $kind=$line['module']==='ar'?'receipt':'payment';
                if($kind==='receipt')$receipts=D::add($receipts,$line['amount']);else{$payments=D::add($payments,$line['amount']);$categories['ap']=D::add($categories['ap']??'0',$line['amount']);}
                $key=$line['module'].'|'.$line['invoice_key'];$keys[]=$key;
                $lines[]=$line+['key'=>$key,'direction'=>$kind,'category'=>$line['module'],'source_status'=>'OPEN','actual_status'=>'Belum diperiksa di panel ini'];
            }
            foreach($plan['receipts']??[] as $line){
                if($line['date']!==$date)continue;$receipts=D::add($receipts,$line['amount']);$key='receipt:'.$line['id'];$keys[]=$key;$lines[]=$line+['key'=>$key,'direction'=>'receipt','partner'=>$line['payee'],'doc_num'=>$line['reference'],'source_status'=>'NON_AR','actual_status'=>'Belum diperiksa di panel ini'];
            }
            foreach($plan['expenses']??[] as $line){
                if($line['date']!==$date)continue;
                $expense=D::add($expense,$line['amount']);$categories[$line['category']]=D::add($categories[$line['category']]??'0',$line['amount']);
                $key='expense:'.$line['id'];$keys[]=$key;$lines[]=$line+['key'=>$key,'direction'=>'payment','partner'=>$line['payee']??'','doc_num'=>$line['description'],'source_status'=>'NON_AP','actual_status'=>'Belum diperiksa di panel ini'];
            }
            foreach($funding as $leg){if($leg['date']!==$date)continue;if($leg['direction']==='in')$incoming=D::add($incoming,$leg['amount']);else$outgoing=D::add($outgoing,$leg['amount']);}
            // An absent draft means unplanned, not zero planned activity.
            $paid=$plan===null?null:D::add($payments,$expense);$received=$plan===null?null:$receipts;
            $start=$balance;
            $before=$before===null||$paid===null?null:D::sub(D::add($before,$receipts),$paid);
            $balance=$balance===null||$paid===null?null:D::sub(D::add(D::sub(D::add($balance,$receipts),$paid),$incoming),$outgoing);
            $free=$balance===null||$reserve===null?null:D::sub($balance,$reserve);
            $preFree=$before===null||$reserve===null?null:D::sub($before,$reserve);
            $shortfall=$preFree===null?null:(D::cmp($preFree,'0')<0?D::abs($preFree):'0.0000');
            if($shortfall!==null&&D::cmp($shortfall,'0')>0){$earliest??=$date;if(D::cmp($shortfall,$need)>0)$need=$shortfall;}
            if($preFree!==null){$available=D::cmp($preFree,'0')>0?$preFree:'0.0000';if($offset===0||D::cmp($available,$surplus)<0)$surplus=$available;}
            $days[]=['date'=>$date,'opening'=>$start,'receipts'=>$received,'payments'=>$paid,'ap'=>$plan===null?null:$payments,'expense'=>$plan===null?null:$expense,'funding_in'=>$incoming,'funding_out'=>$outgoing,'before_funding'=>$before,'ending'=>$balance,'reserve'=>$reserve,'restricted_cash'=>$plan['restricted_cash']??null,'free'=>$free,'need'=>$shortfall,'keys'=>$keys];
        }
        return ['days'=>$days,'lines'=>$lines,'categories'=>$categories,'earliest'=>$earliest,'need'=>$need,'surplus'=>$surplus,'complete'=>$plan!==null&&$opening!==null&&$reserve!==null];
    }

    /** Same currency only. Unknown members keep official totals unknown. */
    public function combine(array $accounts):array
    {
        $out=['days'=>[],'lines'=>[],'categories'=>[],'earliest'=>null,'complete'=>(bool)$accounts&&!in_array(false,array_column($accounts,'complete'),true)];
        foreach(range(0,6) as $i){$day=['date'=>$accounts[0]['days'][$i]['date']??null];foreach(['opening','receipts','payments','ap','expense','funding_in','funding_out','before_funding','ending','reserve','restricted_cash','free','signed_opening','signed_before_funding','signed_ending','kmk_used','kmk_change'] as $key){$values=array_map(fn($a)=>$a['days'][$i][$key]??null,$accounts);$day[$key]=$values&&!in_array(null,$values,true)?D::sum($values):null;}$out['days'][]=$day;}
        // Preserve account-level needs: surplus in another account does not execute a transfer.
        foreach(['need','surplus','kmk_additional'] as $key){$values=array_column($accounts,$key);$out[$key]=$values&&!in_array(null,$values,true)?D::sum($values):null;}
        foreach($accounts as $account){if($account['earliest']&&(!$out['earliest']||$account['earliest']<$out['earliest']))$out['earliest']=$account['earliest'];$out['lines']=array_merge($out['lines'],$account['lines']);foreach($account['categories'] as $key=>$value)$out['categories'][$key]=D::add($out['categories'][$key]??'0',$value);}
        return $out;
    }
}
