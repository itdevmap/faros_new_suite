<?php
namespace App\Services\Reconciliation;

use App\Models\{ArAnalysisRun,ArDocumentResult,AuditEvent,ReconciliationCase,ReconciliationSnapshot,SapDataSource,User};
use App\Services\{AccessControl,ApprovalPolicy,AuditTrailService};
use DomainException;
use Illuminate\Support\Facades\{Cache,DB};
use Ramsey\Uuid\Uuid;

/** Explicitly authorized AR review automation. Original workflow alone publishes settlements. */
class ArMatchedApproval
{
    private const POLICY='ar.automatic_review_configured';

    public function configure(User $actor,bool $enabled):AuditEvent
    {
        app(AccessControl::class)->authorize($actor,'admin.roles');
        if(!app()->environment(['local','testing']))throw new DomainException('AR_AUTOMATION_RUNTIME');
        return DB::transaction(function()use($actor,$enabled){
            app(AccessControl::class)->lockForMutation($actor,'admin.roles');$old=$this->policy();
            $p=['schema'=>'ar-matched-review-v1','scope'=>'all_authorized_sources','executor_id'=>$actor->id,'enabled'=>$enabled,'matched_only'=>true,'source_review_only'=>true,'version'=>($old['definition']['version']??0)+1];
            $id=app(AuditTrailService::class)->append('ar',self::POLICY,'ar_automation','all_sources',$actor->id,after:['description'=>json_encode($p,JSON_THROW_ON_ERROR),'checksum'=>app(MatchingEvidence::class)->hash($p),'version'=>$p['version'],'is_active'=>$enabled,'reason_code'=>'USER_AUTHORIZED_MATCHED_AR_APPROVAL']);return AuditEvent::findOrFail($id);
        },3);
    }

    private function verifiedPolicy(AuditEvent $e):array
    {
        $p=json_decode($e->after_data['description']??'',true);
        if($e->action!==self::POLICY||$e->entity_type!=='ar_automation'||$e->entity_id!=='all_sources'||!is_array($p)||($p['schema']??null)!=='ar-matched-review-v1'||($p['scope']??null)!=='all_authorized_sources'||($p['executor_id']??null)!==$e->actor_id||!is_bool($p['enabled']??null)||($p['matched_only']??null)!==true||($p['source_review_only']??null)!==true||!hash_equals($e->after_data['checksum']??'',app(MatchingEvidence::class)->hash($p))||!app(AuditTrailService::class)->authenticate($e->id))throw new DomainException('AR_AUTOMATION_POLICY_INTEGRITY');
        return ['event'=>$e,'definition'=>$p];
    }
    public function policy():?array
    {
        $e=AuditEvent::where('action',self::POLICY)->where('entity_type','ar_automation')->where('entity_id','all_sources')->orderByDesc('sequence')->first();return $e?$this->verifiedPolicy($e):null;
    }
    private function executor(array $p,ArAnalysisRun $run):User
    {
        if(!config('v2.ar_automatic_approval')||!config('v2.ar_workspace')||!$p['definition']['enabled'])throw new DomainException('AR_AUTOMATION_DISABLED');
        $s=SapDataSource::findOrFail($run->sap_data_source_id);
        if(!$s->is_active||$s->company_id!==$run->company_id||$s->environment!==$run->environment||$s->company_db!==$run->company_db||!in_array($s->environment,['Testing','Production'],true))throw new DomainException('AR_SOURCE_CHANGED');
        app(\App\Services\Sap\SapPolicy::class)->assertEnvironment($s->environment);
        $actor=User::findOrFail($p['definition']['executor_id']);foreach(['view','reconcile','submit','review','approve'] as $stage)app(AccessControl::class)->authorize($actor,'ar.'.$stage,$run->company_id);
        return $actor;
    }
    private function bound(ArAnalysisRun $run):array
    {
        $p=$this->policy()??throw new DomainException('AR_AUTOMATION_DISABLED');$actor=$this->executor($p,$run);
        $link=AuditEvent::where('action','ar.automatic_review_requested')->where('entity_id',$run->id)->orderByDesc('sequence')->first();
        if(!$link||$link->actor_id!==$actor->id||$link->company_id!==$run->company_id||($link->after_data['checksum']??null)!==$run->content_hash||($link->after_data['entity_ids']['policy']??null)!==$p['event']->id||!app(AuditTrailService::class)->authenticate($link->id))throw new DomainException('AR_AUTOMATION_POLICY_CHANGED');
        app(ArMatchedReviewEvidence::class)->run($run);return [$p,$actor];
    }

    public function request(string $runId):bool
    {
        if(!config('v2.ar_automatic_approval'))return false;$p=$this->policy();if(!$p||!$p['definition']['enabled'])return false;
        $run=ArAnalysisRun::findOrFail($runId);if($run->status!=='completed'||DocumentAnalysisPeriod::fromRun($run)!==null)return false;$actor=$this->executor($p,$run);
        return DB::transaction(function()use($run,$actor,$p){
            app(AccessControl::class)->lockForMutation($actor,'ar.reconcile',$run->company_id);SapDataSource::whereKey($run->sap_data_source_id)->lockForUpdate()->firstOrFail();app(ArMatchedReviewEvidence::class)->run($run);
            $link=AuditEvent::where('action','ar.automatic_review_requested')->where('entity_id',$run->id)->where('after_data->entity_ids->policy',$p['event']->id)->first();if($link)return false;
            app(AuditTrailService::class)->append('ar','ar.automatic_review_requested','ar_analysis_run',$run->id,$actor->id,$run->company_id,after:['checksum'=>$run->content_hash,'entity_ids'=>['policy'=>$p['event']->id],'status'=>'queued']);
            \App\Jobs\ApproveMatchedReceivables::dispatch($run->id)->onQueue(config('v2.batch_queue','reconciliation_batches'))->afterCommit();return true;
        },3);
    }

    private function groups(ArAnalysisRun $run):array
    {
        $groups=[];foreach(app(ArMatchedReviewEvidence::class)->matchedRows($run) as [$r,$p]){$key=hash('sha256',$p['control_account']."\0".$p['card_code']);$groups[$key][]=$r->id;}
        ksort($groups);$out=[];foreach($groups as $ids){sort($ids);foreach(array_chunk($ids,100) as $chunk)$out[]=$chunk;}return $out;
    }

    private function create(User $actor,ArAnalysisRun $run,array $ids,array $policy,int $group):?ReconciliationCase
    {
        return DB::transaction(function()use($actor,$run,$ids,$policy,$group){
            app(AccessControl::class)->lockForMutation($actor,'ar.reconcile',$run->company_id);SapDataSource::whereKey($run->sap_data_source_id)->lockForUpdate()->firstOrFail();[$current,$executor]=$this->bound($run);if($current['event']->id!==$policy['event']->id||$executor->id!==$actor->id)throw new DomainException('AR_AUTOMATION_POLICY_CHANGED');
            $uuid=Uuid::uuid5(Uuid::NAMESPACE_URL,'faros:ar-matched:'.$run->id.':'.$policy['event']->id.':'.app(MatchingEvidence::class)->hash($ids))->toString();$key=hash('sha256',$uuid);
            if($old=ReconciliationCase::where('module','ar')->where('maker_id',$actor->id)->where('request_key',$key)->first()){app(ReconciliationWorkflow::class)->integrity($old);return $old;}
            $available=[];$evidence=app(ArMatchedReviewEvidence::class);
            foreach($ids as $id){$row=ArDocumentResult::findOrFail($id);try{$evidence->assertAvailable($run,[$row->source_key]);$available[]=$id;}catch(DomainException $ex){if(!in_array($ex->getMessage(),['AR_AUTOMATION_ALREADY_REVIEWED','AR_AUTOMATION_HUMAN_CASE','AR_AUTOMATION_EXISTING_CLAIM','AR_TASK_ON_HOLD'],true))throw $ex;}}
            if(!$available)return null;$payload=$evidence->prepare($run,$available);$payload['request_hash']=app(MatchingEvidence::class)->hash(['run_id'=>$run->id,'group_ids'=>$ids,'policy'=>$policy['event']->id]);
            $payload['namespace']=['module'=>'ar','company_id'=>$run->company_id,'sap_data_source_id'=>$run->sap_data_source_id,'environment'=>$run->environment,'company_db'=>$run->company_db,'sap_snapshot_id'=>$run->sap_snapshot_id,'bank_account_id'=>null,'cutoff'=>$run->cutoff,'currency_code'=>$run->currency_code,'maker_id'=>$actor->id];
            $case=ReconciliationCase::create($payload['namespace']+['id'=>(string)\Illuminate\Support\Str::uuid(),'payload'=>$payload,'content_hash'=>app(SnapshotEvidence::class)->hash($payload),'request_key'=>$key,'status'=>'draft','version'=>1]);
            app(AuditTrailService::class)->append('reconciliation','recon.created','reconciliation_case',$case->id,$actor->id,$run->company_id,after:['checksum'=>$case->content_hash,'status'=>'draft','version'=>1]);app(ApprovalPolicy::class)->bind($case,$actor);
            app(AuditTrailService::class)->append('ar','ar.automatic_review_case','reconciliation_case',$case->id,$actor->id,$run->company_id,after:['checksum'=>$case->content_hash,'entity_ids'=>['policy'=>$policy['event']->id,'run'=>$run->id,'results'=>$available],'counts'=>['group'=>$group,'invoices'=>count($available)]]);return $case;
        },3);
    }

    public function process(string $runId,int $offset=0):void
    {
        $limit=config('v2.ar_approval_batch_groups',30);
        if(!is_int($limit)||$limit<1||$limit>30||$offset<0)throw new DomainException('AR_AUTOMATION_CURSOR');
        $lock=Cache::store('file')->lock('faros:ar:matched-approval:'.app()->environment().':'.config('database.connections.mysql.database').':'.$runId,610);if(!$lock->get())return;
        $evidence=app(ArMatchedReviewEvidence::class);$evidence->clear();
        try{
            $run=ArAnalysisRun::findOrFail($runId);[$p,$actor]=$this->bound($run);
            $checkpoint=AuditEvent::where('entity_id',$run->id)->whereIn('action',['ar.automatic_review_progress','ar.automatic_review_completed'])->where('after_data->entity_ids->policy',$p['event']->id)->orderByDesc('sequence')->first();
            if($checkpoint){if(!app(AuditTrailService::class)->authenticate($checkpoint->id)||($checkpoint->after_data['checksum']??null)!==$run->content_hash)throw new DomainException('AR_AUTOMATION_POLICY_INTEGRITY');if($checkpoint->action==='ar.automatic_review_completed'||($checkpoint->after_data['counts']['processed_groups']??-1)>$offset)return;}
            if($offset>0&&(!$checkpoint||($checkpoint->after_data['counts']['processed_groups']??-1)!==$offset))throw new DomainException('AR_AUTOMATION_CURSOR');
            $groups=$this->groups($run);$end=min(count($groups),$offset+$limit);$started=microtime(true);
            for($i=$offset;$i<$end;$i++){
                if($i>$offset&&microtime(true)-$started>420){$end=$i;break;}
                app(ReconciliationRuntime::class)->heartbeat();
                try{
                    $case=$this->create($actor,$run,$groups[$i],$p,$i);if(!$case)continue;
                    if(in_array($case->status,['changes_requested','rejected'],true))throw new DomainException('AR_AUTOMATION_HUMAN_CASE');
                    foreach(['draft'=>'submit','submitted'=>'review','reviewed'=>'approve'] as $status=>$action){$case->refresh();if($case->status===$status)app(ReconciliationWorkflow::class)->transitionAutomatic($actor,$case->id,$action,$case->version);}
                }catch(DomainException $ex){
                    if(in_array($ex->getMessage(),['AR_AUTOMATION_DISABLED','AR_AUTOMATION_POLICY_CHANGED','AR_AUTOMATION_POLICY_INTEGRITY','AR_SOURCE_CHANGED','AR_ANALYSIS_INTEGRITY','SAP_PRODUCTION_NOT_ENABLED','RECON_STALE_VERSION'],true))throw $ex;
                    app(AuditTrailService::class)->append('ar','ar.automatic_review_group_blocked','ar_analysis_run',$run->id,$actor->id,$run->company_id,after:['checksum'=>$run->content_hash,'reason_code'=>$this->reason($ex),'counts'=>['group'=>$i,'invoices'=>count($groups[$i])],'status'=>'blocked']);
                }
            }
            DB::transaction(function()use($run,$actor,$p,$groups,$end){
                app(AuditTrailService::class)->append('ar',$end===count($groups)?'ar.automatic_review_completed':'ar.automatic_review_progress','ar_analysis_run',$run->id,$actor->id,$run->company_id,after:['checksum'=>$run->content_hash,'entity_ids'=>['policy'=>$p['event']->id],'counts'=>['processed_groups'=>$end,'total_groups'=>count($groups)],'status'=>$end===count($groups)?'completed':'approving']);
                if($end<count($groups))\App\Jobs\ApproveMatchedReceivables::dispatch($run->id,$end)->onQueue(config('v2.batch_queue','reconciliation_batches'))->beforeCommit();
            },3);
        }finally{$evidence->clear();$lock->release();}
    }

    public function authorizeAutomaticCase(User $actor,ReconciliationCase $case):array
    {
        if(DB::transactionLevel()<1||$case->module!=='ar'||($case->payload['kind']??null)!=='ar_matched_review'||$case->maker_id!==$actor->id||in_array($case->status,['changes_requested','rejected'],true))throw new DomainException('AR_AUTOMATION_CASE_AUTHORITY');
        $proof=AuditEvent::where('action','ar.automatic_review_case')->where('entity_id',$case->id)->first();
        if(!$proof||$proof->actor_id!==$actor->id||$proof->company_id!==$case->company_id||($proof->after_data['checksum']??null)!==$case->content_hash||!app(AuditTrailService::class)->authenticate($proof->id))throw new DomainException('AR_AUTOMATION_CASE_AUTHORITY');
        $run=ArAnalysisRun::findOrFail($proof->after_data['entity_ids']['run']??'');[$p,$executor]=$this->bound($run);
        if($executor->id!==$actor->id||($proof->after_data['entity_ids']['policy']??null)!==$p['event']->id)throw new DomainException('AR_AUTOMATION_CASE_AUTHORITY');
        foreach(['company_id','sap_data_source_id','environment','company_db','sap_snapshot_id','cutoff','currency_code'] as $field)if($case->$field!==$run->$field)throw new DomainException('AR_AUTOMATION_CASE_AUTHORITY');
        $ids=$proof->after_data['entity_ids']['results']??[];$signed=$case->payload['matched_review'];sort($ids);$selected=$signed['result_ids'];sort($selected);
        if(!$ids||$ids!==$selected||$signed['run_id']!==$run->id||$signed['run_checksum']!==$run->content_hash)throw new DomainException('AR_AUTOMATION_CASE_AUTHORITY');
        app(ArMatchedReviewEvidence::class)->prepare($run,$ids,$case->id);return ['policy'=>$p['event']->id,'run'=>$run->id];
    }
    public function recordAutomaticStage(User $actor,ReconciliationCase $case,array $authority):void
    {
        app(AuditTrailService::class)->append('ar','ar.automatic_review_stage','reconciliation_case',$case->id,$actor->id,$case->company_id,after:['checksum'=>$case->content_hash,'version'=>$case->version,'status'=>$case->status,'environment'=>$case->environment,'entity_ids'=>$authority]);
    }
    public function recordedApproval(ReconciliationCase $case,ReconciliationSnapshot $snapshot):bool
    {
        if($case->module!=='ar'||($case->payload['kind']??null)!=='ar_matched_review'||$case->status!=='approved'||$case->maker_id!==$case->reviewer_id||$case->maker_id!==$case->approver_id||$snapshot->reconciliation_case_id!==$case->id||$snapshot->version!==$case->version||$snapshot->content_hash!==$case->content_hash)return false;
        foreach(['module','company_id','sap_data_source_id','environment','company_db','sap_snapshot_id','cutoff','currency_code','maker_id','reviewer_id','approver_id'] as $f)if($snapshot->$f!==$case->$f)return false;
        $proof=AuditEvent::where('action','ar.automatic_review_case')->where('entity_id',$case->id)->first();
        if(!$proof||$proof->actor_id!==$case->maker_id||$proof->company_id!==$case->company_id||($proof->after_data['checksum']??null)!==$case->content_hash||!app(AuditTrailService::class)->authenticate($proof->id))return false;
        $event=AuditEvent::find($proof->after_data['entity_ids']['policy']??'');if(!$event)return false;$policy=$this->verifiedPolicy($event);if(!$policy['definition']['enabled']||$policy['definition']['executor_id']!==$case->maker_id)return false;
        foreach(['submitted'=>$case->version-2,'reviewed'=>$case->version-1,'approved'=>$case->version] as $status=>$version){$stage=AuditEvent::where('action','ar.automatic_review_stage')->where('entity_id',$case->id)->where('after_data->status',$status)->where('after_data->version',$version)->first();if(!$stage||$stage->actor_id!==$case->maker_id||$stage->company_id!==$case->company_id||($stage->after_data['checksum']??null)!==$case->content_hash||($stage->after_data['environment']??null)!==$case->environment||($stage->after_data['entity_ids']['policy']??null)!==$event->id||($stage->after_data['entity_ids']['run']??null)!==($proof->after_data['entity_ids']['run']??null)||!app(AuditTrailService::class)->authenticate($stage->id))return false;}
        return true;
    }
    private function reason(\Throwable $e):string{return $e instanceof DomainException&&preg_match('/^[A-Z][A-Z0-9_]+$/D',$e->getMessage())?$e->getMessage():'AR_AUTOMATION_APPROVAL_BLOCKED';}
    public function blocked(string $runId,\Throwable $e):void
    {
        $run=ArAnalysisRun::findOrFail($runId);$request=AuditEvent::where('entity_id',$runId)->where('action','ar.automatic_review_requested')->orderByDesc('sequence')->first();
        $trusted=$request&&$request->company_id===$run->company_id&&($request->after_data['checksum']??null)===$run->content_hash&&app(AuditTrailService::class)->authenticate($request->id);
        app(AuditTrailService::class)->append('ar','ar.automatic_review_blocked','ar_analysis_run',$runId,$trusted?$request->actor_id:null,$trusted?$request->company_id:null,after:['checksum'=>$run->content_hash,'reason_code'=>$this->reason($e),'status'=>'blocked']);
    }
    public function state(ArAnalysisRun $run):array
    {
        $e=AuditEvent::where('entity_id',$run->id)->whereIn('action',['ar.automatic_review_requested','ar.automatic_review_progress','ar.automatic_review_completed','ar.automatic_review_blocked'])->orderByDesc('sequence')->first();
        if(!$e)return ['status'=>'not_requested'];if(!app(AuditTrailService::class)->authenticate($e->id)||($e->after_data['checksum']??null)!==$run->content_hash)throw new DomainException('AR_AUTOMATION_POLICY_INTEGRITY');
        $request=AuditEvent::where('entity_id',$run->id)->where('action','ar.automatic_review_requested')->orderByDesc('sequence')->first();$blocked=[];
        foreach(AuditEvent::where('entity_id',$run->id)->where('action','ar.automatic_review_group_blocked')->where('sequence','>',$request?->sequence??0)->orderBy('sequence')->get() as $failure){
            if($failure->company_id!==$run->company_id||($failure->after_data['checksum']??null)!==$run->content_hash||!app(AuditTrailService::class)->authenticate($failure->id))throw new DomainException('AR_AUTOMATION_POLICY_INTEGRITY');
            $blocked[(string)($failure->after_data['counts']['group']??$failure->id)]=$failure->after_data['reason_code'];
        }
        return ['status'=>$e->after_data['status'],'counts'=>$e->after_data['counts']??[],'reason_code'=>$e->after_data['reason_code']??null,'blocked_reasons'=>array_count_values($blocked)];
    }
}
