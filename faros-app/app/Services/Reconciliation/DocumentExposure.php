<?php
namespace App\Services\Reconciliation;

use App\Support\Decimal;
use DomainException;

/** Source DocTotal can be net of drawn advances. It is not automatically gross invoice exposure. */
class DocumentExposure {
    public function isCanceled(array $document): bool
    {
        return ($document['Cancelled'] ?? null) === 'tYES'
            || in_array($document['CancelStatus'] ?? null, ['csYes', 'csCancellation'], true);
    }

    public function hasDrawnAdvance(array $document): bool {
        if(!empty($document['DownPaymentsToDraw'])){return true;}
        foreach(['DownPaymentAmount','DownPaymentAmountFC','DownPaymentAmountSC'] as $field){
            if(array_key_exists($field,$document)){
                try{if(Decimal::cmp(Decimal::of($document[$field],'sap'),'0')!==0){return true;}}
                catch(DomainException){return true;}
            }
        }
        return false;
    }
    public function assertSupported(array $document):void {
        if($this->hasDrawnAdvance($document)){throw new DomainException('SETTLEMENT_DOWNPAYMENT_CONTRACT_UNVERIFIED');}
    }
}
