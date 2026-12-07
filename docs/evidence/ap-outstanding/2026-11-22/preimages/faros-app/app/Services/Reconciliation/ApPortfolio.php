<?php
namespace App\Services\Reconciliation;

/** AP vocabulary over the shared currency/installment/native-balance algorithm. */
class ApPortfolio extends ArPortfolio
{
    public function invoice(array $invoice,string $currency,?string $local,string $asOf):array
    {
        $p=parent::invoice($invoice,$currency,$local,$asOf);
        $p['reasons']=array_map(fn($reason)=>str_replace('AR_PORTFOLIO_','AP_PORTFOLIO_',$reason),$p['reasons']);
        return $p;
    }
}
