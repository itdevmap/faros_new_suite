<?php
namespace App\Services\Reconciliation;
use App\Models\ArAllocationClaim;
use DomainException;
use Illuminate\Support\Facades\{DB,Schema};

/** Already received unapplied cash must not be forecast again as a future receipt. */
class ArReceiptPlanning {
    public function assertFutureReceipt(int $source,string $invoice,string $currency):void {
        if(!Schema::hasTable('ar_allocation_claims')){return;}
        $q=ArAllocationClaim::where('sap_data_source_id',$source)->where('invoice_key',$invoice)->where('currency_code',$currency);
        if(DB::transactionLevel()>0){$q->lockForUpdate();}
        foreach($q->get() as $claim){app(ArProposals::class)->verifyClaim($claim);if($claim->mode==='UNAPPLIED_PROPOSAL'&&$claim->state!=='RELEASED'){throw new DomainException('CASH_PLAN_AR_RECEIPT_ALREADY_RECEIVED');}}
    }
}
