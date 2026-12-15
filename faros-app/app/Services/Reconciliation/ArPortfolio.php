<?php
namespace App\Services\Reconciliation;

use App\Support\Decimal as D;
use DomainException;

/** Operational invoice portfolio at extraction time. Never settlement evidence or a cash forecast. */
class ArPortfolio
{
    public const BUCKETS=['not_due','0_30','31_60','61_90','90_plus','unknown'];

    public function invoice(array $invoice,string $currency,?string $local,string $asOf,bool $verifiedDraw=false):array
    {
        $p=['as_of'=>$asOf,'basis'=>'SAP_EXTRACT_INVOICE_BALANCE','total'=>null,'paid'=>null,'open'=>null,'due_date'=>$this->date($invoice['DocDueDate']??null),'days_overdue'=>null,'state'=>'UNKNOWN','reasons'=>[], 'aging'=>array_fill_keys(self::BUCKETS,'0.0000'),'buckets'=>[], 'overdue'=>'0.0000','due_today'=>'0.0000','due_soon'=>'0.0000','not_due'=>'0.0000','weekly_due'=>array_fill(0,4,'0.0000'),'installments'=>[]];
        if(app(DocumentSourceFacts::class)->excluded($invoice)){$p['total']=app(DocumentSourceFacts::class)->invoice($invoice,$currency,$local)['total'];$p['state']='CANCELED';$p['open']='0.0000';return $p;}
        try{
            if(!$local||!preg_match('/^[A-Z]{3}$/D',$local))throw new DomainException('AR_PORTFOLIO_LOCAL_CURRENCY_UNKNOWN');
            if(($invoice['DocCurrency']??null)!==$currency)throw new DomainException('AR_PORTFOLIO_CURRENCY');
            if(app(DocumentSourceFacts::class)->cancellation($invoice)!=='ACTIVE')throw new DomainException('AR_PORTFOLIO_CANCELLATION_UNKNOWN');
            $p['total']=D::of($invoice[$currency===$local?'DocTotal':'DocTotalFc']??null,'sap');
            $p['paid']=D::of($invoice[$currency===$local?'PaidToDate':'PaidToDateFC']??null,'sap');
            $drawn=app(DocumentExposure::class)->hasDrawnAdvance($invoice);
            if(D::cmp($p['total'],'0')<0||D::cmp($p['paid'],'0')<0){
                if($drawn&&($invoice['DocumentStatus']??null)==='bost_Close'&&D::cmp($p['total'],$p['paid'])===0&&$this->singleNativeInstallment($invoice,$p['total'],$p['paid'],$currency,$local)){
                    $p['open']='0.0000';$p['state']='SETTLED';
                    $p['balance_evidence']=['contract'=>'SAP_SIGNED_CLOSED_NATIVE_RESIDUAL','total'=>$p['total'],'paid'=>$p['paid'],'open'=>'0.0000','drawn_advance_not_subtracted_again'=>true];return $p;
                }
                throw new DomainException('DECIMAL_NEGATIVE_NOT_ALLOWED');
            }
            if(D::cmp($p['paid'],$p['total'])>0)throw new DomainException('AR_PORTFOLIO_PAID_OVER_TOTAL');
            if($drawn&&!$verifiedDraw){
                if(($invoice['DocumentStatus']??null)==='bost_Close'&&D::cmp($p['total'],$p['paid'])===0){
                    $p['open']='0.0000';$p['state']='SETTLED';
                    $p['balance_evidence']=['contract'=>'SAP_CLOSED_EXACT_NATIVE_RESIDUAL','document_status'=>'bost_Close','total'=>$p['total'],'paid'=>$p['paid'],'open'=>'0.0000','drawn_advance_not_subtracted_again'=>true];
                    return $p;
                }
                if(($invoice['DocumentStatus']??null)!=='bost_Open'||!$this->singleNativeInstallment($invoice,$p['total'],$p['paid'],$currency,$local))throw new DomainException('AR_PORTFOLIO_DP_CONTRACT');
                $p['balance_evidence']=['contract'=>'SAP_SINGLE_INSTALLMENT_NATIVE_RESIDUAL','total'=>$p['total'],'paid'=>$p['paid'],'open'=>D::sub($p['total'],$p['paid']),'drawn_advance_not_subtracted_again'=>true,'gross_settlement_unverified'=>true];
            }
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

    private function singleNativeInstallment(array $invoice,string $total,string $paid,string $currency,string $local):bool
    {
        $lines=$invoice['DocumentInstallments']??null;
        if(!in_array($invoice['NumberOfInstallments']??null,[1,'1'],true)||!is_array($lines)||count($lines)!==1)return false;
        $line=$lines[0];if(!is_array($line)||!isset($line['InstallmentId'])||!ctype_digit((string)$line['InstallmentId']))return false;
        try{
            if(D::cmp(D::of($line[$currency===$local?'Total':'TotalFC']??null,'sap'),$total)!==0)return false;
            $paidField=$currency===$local?'PaidToDate':'PaidToDateFC';
            return !array_key_exists($paidField,$line)||D::cmp(D::of($line[$paidField],'sap'),$paid)===0;
        }catch(DomainException){return false;}
    }
}
