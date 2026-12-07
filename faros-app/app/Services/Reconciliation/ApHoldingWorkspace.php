<?php
namespace App\Services\Reconciliation;

use App\Models\{BankTransaction,ReconciliationCase,ReconciliationSnapshot,User};
use App\Services\AccessControl;
use DomainException;

/** Bounded display of original Holding evidence; never reanalyzes a raw SAP snapshot on a page read. */
class ApHoldingWorkspace
{
    public function data(User $actor,array $workspace,?string $holdingId=null):array
    {
        $access=app(AccessControl::class);$ids=$access->companyIds($actor,'ap.view');
        $sources=$workspace['sources'];$sourceIds=$sources->pluck('id');$environment=$workspace['environment'];
        $bankIds=array_values(array_intersect($ids,$access->companyIds($actor,'bank.match.view'),$access->companyIds($actor,'bank.statement.view')));
        $holdingBanks=BankTransaction::whereIn('company_id',$bankIds)->where('environment',$environment)
            ->when($sources->count()===1,fn($q)=>$q->where('company_id','<>',$sources->first()->company_id))
            ->where('transaction_date','<=',$workspace['cutoff'])->where('debit_amount','>',0)->where('credit_amount',0)
            ->orderByDesc('transaction_date')->orderBy('id')->limit(100)->get();
        $approvedApReviews=ReconciliationSnapshot::where('module','ap')->whereIn('company_id',$ids)->whereIn('sap_data_source_id',$sourceIds)
            ->where('environment',$environment)->where('currency_code',$workspace['currency'])->orderByDesc('approved_at')->limit(100)->get();
        foreach($approvedApReviews as $review)$this->review($review);
        $holdingCases=ReconciliationCase::where('module','ap_hold')->whereIn('company_id',$ids)->whereIn('sap_data_source_id',$sourceIds)
            ->where('environment',$environment)->orderByDesc('created_at')->paginate(10,['*'],'holding_page')->withQueryString();
        foreach($holdingCases as $entry)app(ReconciliationWorkflow::class)->integrity($entry);
        $holdingCase=null;$case=null;$analysis=null;
        if($holdingId){
            $holdingCase=ReconciliationCase::where('module','ap_hold')->whereIn('company_id',$ids)->whereIn('sap_data_source_id',$sourceIds)->where('environment',$environment)->findOrFail($holdingId);
            app(ReconciliationWorkflow::class)->integrity($holdingCase);
            foreach($holdingCase->payload['company_ids'] as $company)$access->authorize($actor,'ap.view',$company);
            foreach(['bank.match.view','bank.statement.view'] as $permission)$access->authorize($actor,$permission,$holdingCase->payload['holding_company_id']);
            $review=app(HoldingReconciliation::class)->apEvidence($holdingCase->payload['ap_snapshot_id']);$this->review($review);
            if(!in_array($review->sap_data_source_id,$sourceIds->all(),true)||$review->company_id!==$holdingCase->company_id||$review->environment!==$environment)throw new DomainException('HOLDING_AP_REVIEW_INTEGRITY');
            $case=ReconciliationCase::findOrFail($review->reconciliation_case_id);$analysis=$case->payload;
        }
        $abilities=['reconcile'=>$sources->contains(fn($source)=>$access->allows($actor,'ap.reconcile',$source->company_id))];
        return compact('holdingBanks','approvedApReviews','holdingCases','holdingCase','case','analysis','abilities');
    }

    private function review(ReconciliationSnapshot $review):void
    {
        $case=ReconciliationCase::findOrFail($review->reconciliation_case_id);app(ReconciliationWorkflow::class)->integrity($case);
        app(HoldingReconciliation::class)->apEvidence($review->id);
        app(MatchingEvidence::class)->event('recon.snapshot_completed',$review->id,$review->content_hash);
        foreach(['company_id','sap_data_source_id','environment','company_db','sap_snapshot_id','cutoff','currency_code'] as $field)if($review->$field!==$case->$field)throw new DomainException('HOLDING_AP_REVIEW_INTEGRITY');
    }
}
