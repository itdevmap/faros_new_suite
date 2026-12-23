<?php
namespace App\Services\Reconciliation;

use App\Services\Sap\SapLocalCurrency;
use App\Models\{ApAnalysisRun,SapDataSource,SapSnapshot,User};
use App\Services\AccessControl;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class ApAutomation
{
    /** Source lock serializes page/sync requests, including different authorized users. Failed runs require explicit retry. */
    public function ensure(User $actor, SapSnapshot $snapshot, string $cutoff, string $currency): ?ApAnalysisRun
    {
        if(!config('v2.ap_workspace') || !app(AccessControl::class)->allows($actor,'ap.reconcile',$snapshot->company_id)) return null;
        // Reusing an existing run needs no mutation lock. The reader independently checks freshness/integrity.
        $current=SapDataSource::findOrFail($snapshot->sap_data_source_id);
        app(SapLocalCurrency::class)->required($current);
        $engine=app(ApAnalysis::class);
        $hash=$engine->inputHash($snapshot->id,$cutoff,$currency,$current->version);
        $existing=ApAnalysisRun::where('sap_data_source_id',$current->id)->whereIn('sap_snapshot_id',app(PublicationIdentity::class)->ids($snapshot))->where('cutoff',$cutoff)->where('currency_code',$currency)->where('input_hash',$hash)->orderByDesc('created_at')->first();
        if($existing)return $existing;
        return DB::transaction(function()use($actor,$snapshot,$cutoff,$currency){
            app(AccessControl::class)->lockForMutation($actor,'ap.reconcile',$snapshot->company_id);
            $source=SapDataSource::whereKey($snapshot->sap_data_source_id)->lockForUpdate()->firstOrFail();
            $engine=app(ApAnalysis::class);$hash=$engine->inputHash($snapshot->id,$cutoff,$currency,$source->version);
            $old=ApAnalysisRun::where('sap_data_source_id',$source->id)->whereIn('sap_snapshot_id',app(PublicationIdentity::class)->ids($snapshot))->where('cutoff',$cutoff)->where('currency_code',$currency)->where('input_hash',$hash)->orderByDesc('created_at')->first();
            if($old)return $old;
            return $engine->request($actor,['sap_snapshot_id'=>$snapshot->id,'cutoff'=>$cutoff,'currency'=>$currency,'request_key'=>(string)Str::uuid()]);
        },3);
    }

    public function afterSync(User $actor, SapSnapshot $snapshot): void
    {
        $currency=app(SapLocalCurrency::class)->resolve($snapshot->sap_data_source_id);
        $run=\App\Models\SapSyncRun::find($snapshot->sap_sync_run_id);
        if(!is_string($currency)||!$run||array_diff(app(ApSourceSettlement::class)->requiredObjects(),$run->object_types??[]))return;
        $this->ensure($actor,$snapshot,$snapshot->period_end,$currency);
    }
}
