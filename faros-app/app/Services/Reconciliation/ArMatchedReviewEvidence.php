<?php
namespace App\Services\Reconciliation;

use App\Models\{ArAllocationClaim,ArAnalysisRun,ArDocumentResult,ArSettlement,ReconciliationCase,ReconciliationSnapshot};
use App\Support\Decimal as D;
use DomainException;

/** One job's immutable verified source only; authority, holds and existing reviews are never cached. */
class ArMatchedReviewEvidence
{
    private array $verified=[];
    private array $evidence=[];
    private array $previews=[];

    public function clear():void {$this->verified=[];$this->evidence=[];$this->previews=[];}

    public function run(ArAnalysisRun $run):array
    {
        $engine=app(ArAnalysis::class);
        $payload=$run->payload;
        if($run->status!=='completed'||!hash_equals($run->content_hash??'',$engine->hash($payload??[]))||($payload['namespace']??[])!==$run->only(['company_id','sap_data_source_id','sap_snapshot_id','environment','company_db','source_version','cutoff','currency_code','actor_id','input_hash']))throw new DomainException('AR_ANALYSIS_INTEGRITY');
        app(MatchingEvidence::class)->event('ar.analysis_completed',$run->id,$run->content_hash);
        $ctx=app(SnapshotEvidence::class)->publishedContext($run->sap_snapshot_id,app(ArReconciliation::class)->requiredObjects(),$run->cutoff);
        foreach(['company_id','sap_data_source_id','environment','company_db'] as $field)if($run->$field!==$ctx['snapshot']->$field)throw new DomainException('AR_SOURCE_CHANGED');
        if($run->source_version!==$ctx['source']->version||$run->input_hash!==$engine->hash([$run->sap_snapshot_id,$run->cutoff,$run->currency_code,$run->source_version,$engine->code()]))throw new DomainException('AR_ANALYSIS_INTEGRITY');
        $key=$run->id.':'.$run->content_hash;
        if(!isset($this->verified[$key]))$this->verified[$key]=$engine->integrity($run);
        return $this->verified[$key];
    }

    public function document(ArAnalysisRun $run,ArDocumentResult $row):array
    {
        return $this->documentFromProof($run,$row,$this->run($run));
    }
    private function documentFromProof(ArAnalysisRun $run,ArDocumentResult $row,array $proof):array
    {
        $p=app(ArAnalysis::class)->document($row);
        if($row->ar_analysis_run_id!==$run->id||($proof['manifest'][$row->id]??null)!==$row->index_hash||$row->family!=='Invoices'||$p['family']!=='Invoices'||$row->source_key!==$p['source_key']||$p['currency']!==$run->currency_code||$row->matching_status!=='MATCHED'||$p['matching_status']!=='MATCHED'||$p['cancelled']||$p['reasons']!==[]||$p['open_amount']===null||D::cmp($p['open_amount'],'0')!==0)throw new DomainException('AR_AUTOMATION_NOT_MATCHED');
        return $p;
    }
    public function matchedRows(ArAnalysisRun $run):\Generator
    {
        $proof=$this->run($run);
        foreach(ArDocumentResult::where('ar_analysis_run_id',$run->id)->where('family','Invoices')->where('matching_status','MATCHED')->lazyById(100) as $row)yield [$row,$this->documentFromProof($run,$row,$proof)];
    }

    /** Existing current review, explicit human case and allocation claims own their decision. */
    public function assertAvailable(ArAnalysisRun $run,array $keys,?string $ownCase=null):void
    {
        app(ArExceptions::class)->assertNotHeld($run->sap_data_source_id,$keys,[]);
        $claims=ArAllocationClaim::where('sap_data_source_id',$run->sap_data_source_id)->whereIn('invoice_key',$keys)->get();
        foreach($claims as $claim){app(ArProposals::class)->verifyClaim($claim);if($claim->state!=='RELEASED')throw new DomainException('AR_AUTOMATION_EXISTING_CLAIM');}
        $reviewed=ArSettlement::where('sap_data_source_id',$run->sap_data_source_id)->where('currency_code',$run->currency_code)->whereIn('invoice_key',$keys)->whereIn('reconciliation_snapshot_id',ReconciliationSnapshot::select('id')->where('sap_snapshot_id',$run->sap_snapshot_id)->where('cutoff',$run->cutoff))->exists();
        if($reviewed)throw new DomainException('AR_AUTOMATION_ALREADY_REVIEWED');
        foreach(ReconciliationCase::where('module','ar')->where('sap_data_source_id',$run->sap_data_source_id)->where('environment',$run->environment)->where('currency_code',$run->currency_code)->where('status','!=','approved')->when($ownCase,fn($q)=>$q->where('id','!=',$ownCase))->lazyById(25) as $case){
            app(ReconciliationWorkflow::class)->integrity($case);$p=$case->payload;
            $members=($p['kind']??null)==='ar_allocation'?array_column($p['proposal']['lines'],'invoice_key'):array_column($p['rows']??[],'invoice_key');
            if(array_intersect($keys,$members))throw new DomainException('AR_AUTOMATION_HUMAN_CASE');
        }
    }

    public function prepare(ArAnalysisRun $run,array $ids,?string $ownCase=null):array
    {
        if(!$ids||count($ids)>100||count(array_unique($ids))!==count($ids))throw new DomainException('AR_AUTOMATION_SELECTION');
        $proof=$this->run($run);$rows=ArDocumentResult::whereIn('id',$ids)->orderBy('source_key')->get();if($rows->count()!==count($ids))throw new DomainException('AR_AUTOMATION_SELECTION');
        $documents=[];$bp=null;$control=null;
        foreach($rows as $row){$p=$this->documentFromProof($run,$row,$proof);if(($bp!==null&&$bp!==$p['card_code'])||($control!==null&&$control!==$p['control_account']))throw new DomainException('AR_AUTOMATION_SELECTION');$bp=$p['card_code'];$control=$p['control_account'];$documents[$p['source_key']]=$p;}
        $this->assertAvailable($run,array_keys($documents),$ownCase);
        if(!isset($this->evidence[$run->id]))$this->evidence[$run->id]=app(SnapshotEvidence::class)->readDocuments($run->sap_snapshot_id,'ar',$run->cutoff);
        $key=$run->id.':'.hash('sha256',$control."\0".$bp."\0".config('sap.local_currencies.'.$run->sap_data_source_id));
        if(!isset($this->previews[$key])){
            $e=$this->evidence[$run->id];$e['objects']=(new DocumentEvidenceScope('ar'))->controlObjects($e['objects'],$control,$run->currency_code,$run->cutoff);
            // Strict financial mode: analysis-only conflict isolation is never used here.
            $this->previews[$key]=app(ArReconciliation::class)->previewVerified($e,$run->cutoff,$run->currency_code,$control,$bp);
        }
        $base=$this->previews[$key];$selected=[];$payments=[];
        foreach($base['rows'] as $row){if(!isset($documents[$row['invoice_key']]))continue;$p=$documents[$row['invoice_key']];
            if($row['status']!=='settled_evidenced'||$row['reasons']!==[]||$row['open_amount']===null||D::cmp($row['open_amount'],'0')!==0||$row['document_total']===null||D::cmp($row['document_total'],'0')<0||D::cmp($row['document_total'],$p['document_total'])!==0||D::cmp($row['known_applied'],$p['applied_amount'])!==0)throw new DomainException('AR_AUTOMATION_EVIDENCE');
            foreach($row['applications'] as $app)if($app['kind']==='payment')$payments[]=$app['source_key'];
            $selected[]=$row;
        }
        if(count($selected)!==count($documents))throw new DomainException('AR_AUTOMATION_EVIDENCE');
        app(ArExceptions::class)->assertNotHeld($run->sap_data_source_id,array_keys($documents),array_unique($payments));
        sort($ids);$base['kind']='ar_matched_review';$base['rows']=$selected;
        $base['matched_review']=['run_id'=>$run->id,'run_checksum'=>$run->content_hash,'result_ids'=>$ids,'version'=>'ar-matched-review-v1'];
        $base['summary']=['documents'=>count($selected),'settled_evidenced'=>count($selected),'unknown'=>0,'document_total'=>D::sum(array_column($selected,'document_total')),'known_applied'=>D::sum(array_column($selected,'known_applied')),'residual_upper_bound'=>'0.0000','open_amount'=>'0.0000','aging_upper_bounds'=>array_fill_keys(array_keys($base['summary']['aging_upper_bounds']),'0.0000')];
        $base['gl']=['history_complete'=>false,'subledger_complete'=>false,'gl_balance'=>null,'subledger_open'=>null,'difference'=>null,'status'=>'needs_evidence'];
        $base['result']='review_complete';$base['coverage']['scope']='Selected fully source-matched invoices only; not complete customer/control/company ledger or GL reconciliation';
        return $base;
    }

    public function revalidate(ReconciliationCase $case):array
    {
        $p=$case->payload;$run=ArAnalysisRun::findOrFail($p['matched_review']['run_id']);
        $fresh=$this->prepare($run,$p['matched_review']['result_ids'],$case->id);$fresh['request_hash']=$p['request_hash'];$fresh['namespace']=$p['namespace'];return $fresh;
    }
}
