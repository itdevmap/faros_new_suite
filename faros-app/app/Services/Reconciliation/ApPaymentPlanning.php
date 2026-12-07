<?php
namespace App\Services\Reconciliation;
use App\Models\ApAllocationClaim;
use DomainException;
use Illuminate\Support\Facades\{DB,Schema};

/** Already paid outgoing cash must not be planned again as a future payment. */
class ApPaymentPlanning {
    public function assertFuturePayment(int $source,string $invoice,string $currency):void {
        if(!Schema::hasTable('ap_allocation_claims')){return;}
        $q=ApAllocationClaim::where('sap_data_source_id',$source)->where('invoice_key',$invoice)->where('currency_code',$currency);
        if(DB::transactionLevel()>0){$q->lockForUpdate();}
        foreach($q->get() as $claim){app(ApProposals::class)->verifyClaim($claim);if($claim->mode==='UNAPPLIED_PROPOSAL'&&$claim->state!=='RELEASED'){throw new DomainException('CASH_PLAN_AP_PAYMENT_ALREADY_PAID');}}
    }
}
