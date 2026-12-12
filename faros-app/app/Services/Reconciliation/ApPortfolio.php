<?php
namespace App\Services\Reconciliation;

use App\Support\Decimal as D;

/** AP vocabulary over the shared currency/installment/native-balance algorithm. */
class ApPortfolio extends ArPortfolio
{
    public function invoice(array $invoice,string $currency,?string $local,string $asOf,bool $verifiedDraw=false):array
    {
        $p=parent::invoice($invoice,$currency,$local,$asOf,$verifiedDraw);
        // A drawn advance prevents reconstruction of gross/historical settlement.
        // It does not make an independently closed, exactly paid native residual unknown.
        // Parent has already validated currency, active cancellation and both native amounts.
        if($p['reasons']===['AR_PORTFOLIO_DP_CONTRACT']
            &&($invoice['DocumentStatus']??null)==='bost_Close'
            &&$p['total']!==null&&$p['paid']!==null&&D::cmp($p['total'],$p['paid'])===0){
            $p['open']='0.0000';$p['state']='SETTLED';$p['reasons']=[];
            $p['balance_evidence']=['contract'=>'SAP_CLOSED_EXACT_NATIVE_RESIDUAL','document_status'=>'bost_Close','total'=>$p['total'],'paid'=>$p['paid'],'open'=>'0.0000','drawn_advance_not_subtracted_again'=>true];
        }
        $p['reasons']=array_map(fn($reason)=>str_replace('AR_PORTFOLIO_','AP_PORTFOLIO_',$reason),$p['reasons']);
        return $p;
    }
}
