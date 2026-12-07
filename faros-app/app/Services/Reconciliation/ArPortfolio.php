<?php
namespace App\Services\Reconciliation;

use App\Support\Decimal as D;
use DomainException;

/** Operational invoice portfolio at extraction time. Never settlement evidence or a cash forecast. */
class ArPortfolio
{
    public const BUCKETS=['not_due','0_30','31_60','61_90','90_plus','unknown'];

    public function invoice(array $invoice,string $currency,?string $local,string $asOf):array
    {
        $p=['as_of'=>$asOf,'basis'=>'SAP_EXTRACT_INVOICE_BALANCE','total'=>null,'paid'=>null,'open'=>null,'due_date'=>$this->date($invoice['DocDueDate']??null),'days_overdue'=>null,'state'=>'UNKNOWN','reasons'=>[], 'aging'=>array_fill_keys(self::BUCKETS,'0.0000'),'buckets'=>[], 'overdue'=>'0.0000','due_today'=>'0.0000','due_soon'=>'0.0000','not_due'=>'0.0000','weekly_due'=>array_fill(0,4,'0.0000'),'installments'=>[]];
        if(($invoice['Cancelled']??null)==='tYES'||in_array($invoice['CancelStatus']??null,['csYes','csCancellation'],true)){$p['state']='CANCELED';$p['open']='0.0000';return $p;}
        try{
            if(!$local||!preg_match('/^[A-Z]{3}$/D',$local))throw new DomainException('AR_PORTFOLIO_LOCAL_CURRENCY_UNKNOWN');
            if(($invoice['DocCurrency']??null)!==$currency)throw new DomainException('AR_PORTFOLIO_CURRENCY');
            if(($invoice['Cancelled']??null)!=='tNO'&&($invoice['CancelStatus']??null)!=='csNo')throw new DomainException('AR_PORTFOLIO_CANCELLATION_UNKNOWN');
            $p['total']=D::of($invoice[$currency===$local?'DocTotal':'DocTotalFc']??null,'sap',false);
            $p['paid']=D::of($invoice[$currency===$local?'PaidToDate':'PaidToDateFC']??null,'sap',false);
            if(app(DocumentExposure::class)->hasDrawnAdvance($invoice))throw new DomainException('AR_PORTFOLIO_DP_CONTRACT');
            if(D::cmp($p['paid'],$p['total'])>0)throw new DomainException('AR_PORTFOLIO_PAID_OVER_TOTAL');
            $p['open']=D::sub($p['total'],$p['paid']);
            if(D::cmp($p['open'],'0')===0){$p['state']='SETTLED';return $p;}
            if(($invoice['DocumentStatus']??null)==='bost_Close')throw new DomainException('AR_PORTFOLIO_CLOSED_WITH_BALANCE');
        }catch(DomainException $e){$p['open']=null;$p['reasons'][]=$e->getMessage();return $p;}

        $lines=$invoice['DocumentInstallments']??null;$count=$invoice['NumberOfInstallments']??null;
        if(is_array($lines)&&count($lines)>1 || is_numeric($count)&&(int)$count>1){
            try{
                if(!is_array($lines)||count($lines)!==(int)$count)throw new DomainException('AR_PORTFOLIO_INSTALLMENTS_MISSING');
                $seen=[];$total=$paid='0.0000';$parts=[];
                foreach($lines as $line){$id=(string)($line['InstallmentId']??'');if($id===''||isset($seen[$id]))throw new DomainException('AR_PORTFOLIO_INSTALLMENTS_CONFLICT');$seen[$id]=true;
                    $t=D::of($line[$currency===$local?'Total':'TotalFC']??null,'sap',false);$a=D::of($line[$currency===$local?'PaidToDate':'PaidToDateFC']??null,'sap',false);if(D::cmp($a,$t)>0)throw new DomainException('AR_PORTFOLIO_INSTALLMENTS_CONFLICT');
                    $total=D::add($total,$t);$paid=D::add($paid,$a);$parts[]=['id'=>$id,'due_date'=>$this->date($line['DueDate']??null),'open'=>D::sub($t,$a)];
                }
                if(D::cmp($total,$p['total'])||D::cmp($paid,$p['paid']))throw new DomainException('AR_PORTFOLIO_INSTALLMENTS_CONFLICT');
                $p['installments']=$parts;
            }catch(DomainException $e){$p['reasons'][]=$e->getMessage();$p['aging']['unknown']=$p['open'];$p['buckets']=['unknown'];$p['state']='DUE_DATE_UNVERIFIED';return $p;}
        }else{
            if(($count===null&&!is_array($lines))||$count!==null&&(!is_numeric($count)||(int)$count!==1)||is_array($lines)&&count($lines)===1&&$this->date($lines[0]['DueDate']??null)!==$p['due_date']){
                $p['reasons'][]='AR_PORTFOLIO_INSTALLMENTS_MISSING';$p['aging']['unknown']=$p['open'];$p['buckets']=['unknown'];$p['state']='DUE_DATE_UNVERIFIED';return $p;
            }
            $p['installments']=[['id'=>'invoice','due_date'=>$p['due_date'],'open'=>$p['open']]];
        }
        $openDates=[];
        foreach($p['installments'] as $part){if(D::cmp($part['open'],'0')<=0)continue;$due=$part['due_date'];
            if(!$due){$p['aging']['unknown']=D::add($p['aging']['unknown'],$part['open']);$p['reasons'][]='AR_PORTFOLIO_DUE_DATE_MISSING';continue;}
            $openDates[]=$due;$days=(int)(new \DateTimeImmutable($due))->diff(new \DateTimeImmutable($asOf))->format('%r%a');$bucket=$days<0?'not_due':($days<=30?'0_30':($days<=60?'31_60':($days<=90?'61_90':'90_plus')));$p['aging'][$bucket]=D::add($p['aging'][$bucket],$part['open']);
            $field=$days>0?'overdue':($days===0?'due_today':'not_due');$p[$field]=D::add($p[$field],$part['open']);if($days<0&&$days>=-7)$p['due_soon']=D::add($p['due_soon'],$part['open']);if($days<=0&&$days>=-27){$week=intdiv(-$days,7);$p['weekly_due'][$week]=D::add($p['weekly_due'][$week],$part['open']);}
        }
        $p['buckets']=array_keys(array_filter($p['aging'],fn($v)=>D::cmp($v,'0')>0));$p['due_date']=$openDates?min($openDates):null;$p['days_overdue']=$p['due_date']?max(0,(int)(new \DateTimeImmutable($p['due_date']))->diff(new \DateTimeImmutable($asOf))->format('%r%a')):null;
        $p['state']=D::cmp($p['aging']['unknown'],'0')>0?'DUE_DATE_UNVERIFIED':(D::cmp($p['overdue'],'0')>0?'OVERDUE':(D::cmp($p['due_today'],'0')>0?'DUE_TODAY':(D::cmp($p['due_soon'],'0')>0?'DUE_SOON':'NOT_YET_DUE')));
        $p['reasons']=array_values(array_unique($p['reasons']));return $p;
    }

    private function date(mixed $v):?string
    {
        $s=is_string($v)?substr($v,0,10):'';$d=\DateTimeImmutable::createFromFormat('!Y-m-d',$s);return $d&&$d->format('Y-m-d')===$s?$s:null;
    }
}
