<?php
namespace App\Services\Reconciliation;
use App\Models\{ArExceptionTask,ArDocumentResult,ArAnalysisRun,SapDataSource,User};
use App\Services\{AccessControl,AuditTrailService};
use DomainException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class ArExceptions {
    public const CLOSED_UNMATCHED = 'CLOSED_UNMATCHED';
    public const CLOSED_UNMATCHED_LABEL = 'Closed SAP · Belum Matched';
    public const INCOMPLETE_MATCHING_STATUSES = ['WAITING_SOURCE', 'UNMATCHED', 'PARTIAL_MATCH'];

    public static function isClosedUnmatched(string $family, string $sapStatus, string $matchingStatus): bool
    {
        return $family === 'Invoices' && $sapStatus === 'CLOSED'
            && in_array($matchingStatus, self::INCOMPLETE_MATCHING_STATUSES, true);
    }

    public const FIELDS=['id','company_id','sap_data_source_id','environment','company_db','ar_document_result_id','family','source_key','category','priority','state','assignee_id','version','payload'];
    public function verify(ArExceptionTask $t):void {if(!hash_equals($t->content_hash,app(MatchingEvidence::class)->hash($t->only(self::FIELDS)))){throw new DomainException('AR_TASK_INTEGRITY');}app(MatchingEvidence::class)->event('ar.exception_changed',$t->id,$t->content_hash);}
    private function write(User $actor,array $v,?ArExceptionTask $t=null):ArExceptionTask {
        if($t){$this->verify($t);}$v=array_replace($t?->only(self::FIELDS)??[],$v);$v['version']=($t?->version??0)+1;$v['content_hash']=app(MatchingEvidence::class)->hash(array_intersect_key($v,array_flip(self::FIELDS)));if($t){$t->update($v);}else{$t=ArExceptionTask::create($v);}app(AuditTrailService::class)->append('ar','ar.exception_changed','ar_exception_task',$t->id,$actor->id,$t->company_id,after:['checksum'=>$t->content_hash,'status'=>$t->state,'version'=>$t->version,'reason_code'=>$t->category]);return $t;
    }
    public function open(User $actor,string $documentId,string $category):ArExceptionTask {
        $allowed=[self::CLOSED_UNMATCHED,'PAYMENT_NOT_ALLOCATED','PARTIAL_PAYMENT','NO_PAYMENT_FOUND','WRONG_CUSTOMER','WRONG_INVOICE','AMOUNT_DIFFERENCE','CREDIT_MEMO_VERIFICATION','DOWN_PAYMENT_VERIFICATION','DUPLICATE_PAYMENT','MISSING_SAP_DOCUMENT','SAP_DATA_CONFLICT','CURRENCY_DIFFERENCE'];if(!in_array($category,$allowed,true)){throw new DomainException('AR_EXCEPTION_CATEGORY');}
        $r=ArDocumentResult::findOrFail($documentId);$run=ArAnalysisRun::findOrFail($r->ar_analysis_run_id);app(AccessControl::class)->authorize($actor,'ar.reconcile',$run->company_id);
        return DB::transaction(function()use($actor,$r,$run,$category){app(AccessControl::class)->lockForMutation($actor,'ar.reconcile',$run->company_id);SapDataSource::whereKey($run->sap_data_source_id)->lockForUpdate()->firstOrFail();app(ArAnalysis::class)->verify($actor,$run);$document=app(ArAnalysis::class)->document($r);
            if ($category === self::CLOSED_UNMATCHED && ! self::isClosedUnmatched($document['family'], $document['sap_status'], $document['matching_status'])) {
                throw new DomainException('AR_CLOSED_UNMATCHED_REQUIRES_EVIDENCE_GAP');
            }
            $old=ArExceptionTask::where('sap_data_source_id',$run->sap_data_source_id)->where('family',$r->family)->where('source_key',$r->source_key)->where('category',$category)->lockForUpdate()->first();if($old){$this->verify($old);return $old;}
            $sourceAtOpen = ['cutoff' => $run->cutoff, 'currency' => $run->currency_code,
                'amount' => $r->family === 'Invoices' ? $document['open_amount'] : $document['unapplied_amount'],
                'matching_status' => $document['matching_status'], 'reason_codes' => $document['reasons']];
            if ($category === self::CLOSED_UNMATCHED) {
                $sourceAtOpen += ['sap_status' => $document['sap_status'], 'allocation_gap' => $document['residual_upper_bound'] ?? null];
            }
            $recommendedAction = match (true) {
                $category === self::CLOSED_UNMATCHED => 'Periksa alokasi per invoice dan nomor Internal Reconciliation jika penutupan memakai jurnal SAP.',
                in_array($category, ['WRONG_CUSTOMER', 'WRONG_INVOICE', 'DUPLICATE_PAYMENT', 'SAP_DATA_CONFLICT'], true) => 'Periksa relasi dan bukti SAP; eskalasi koreksi bila diperlukan.',
                default => 'Periksa alokasi, saldo dan bukti sumber sebelum melanjutkan review.',
            };
            return $this->write($actor,['id'=>(string)Str::uuid(),'company_id'=>$run->company_id,'sap_data_source_id'=>$run->sap_data_source_id,'environment'=>$run->environment,'company_db'=>$run->company_db,'ar_document_result_id'=>$r->id,'family'=>$r->family,'source_key'=>$r->source_key,'category'=>$category,'priority'=>in_array($category,['WRONG_CUSTOMER','DUPLICATE_PAYMENT','SAP_DATA_CONFLICT'],true)?'High':'Normal','state'=>'OPEN','assignee_id'=>null,'payload'=>['source_at_open'=>$sourceAtOpen,'recommended_action'=>$recommendedAction,'notes'=>[],'attachments'=>[],'resolution'=>null]]);
        },3);
    }
    public function change(User $actor,string $id,int $version,string $action,array $input=[]):ArExceptionTask {
        $t=ArExceptionTask::findOrFail($id);$permission=in_array($action,['claim','note','attach'],true)?'ar.reconcile':'ar.review';app(AccessControl::class)->authorize($actor,$permission,$t->company_id);
        return DB::transaction(function()use($actor,$t,$version,$action,$input,$permission){app(AccessControl::class)->lockForMutation($actor,$permission,$t->company_id);$source=SapDataSource::whereKey($t->sap_data_source_id)->lockForUpdate()->firstOrFail();$t=ArExceptionTask::whereKey($t->id)->lockForUpdate()->firstOrFail();$this->verify($t);if(!$source->is_active||$source->company_id!==$t->company_id||$source->environment!==$t->environment||$source->company_db!==$t->company_db){throw new DomainException('AR_SOURCE_CHANGED');}if($t->version!==$version){throw new DomainException('AR_TASK_STALE');}$v=[];$p=$t->payload;
            switch($action){
                case 'claim':$v['assignee_id']=$actor->id;if($t->state==='OPEN'){$v['state']='IN_REVIEW';}break;
                case 'assign':$u=User::findOrFail($input['assignee_id']??0);if(!app(AccessControl::class)->allows($u,'ar.view',$t->company_id)||!app(AccessControl::class)->allows($u,'ar.reconcile',$t->company_id)){throw new DomainException('AR_ASSIGNEE_SCOPE');}$v['assignee_id']=$u->id;break;
                case 'hold':$v['state']='ON_HOLD';break;
                case 'reopen':$v['state']='OPEN';break;
                case 'escalate':$v['priority']='High';break;
                case 'correction':$v['state']='WAITING_SAP';$original=ArDocumentResult::findOrFail($t->ar_document_result_id);$originalRun=ArAnalysisRun::findOrFail($original->ar_analysis_run_id);app(ArAnalysis::class)->integrity($originalRun,false);$p['sap_correction']=['snapshot_id'=>$originalRun->sap_snapshot_id,'requested_at'=>now('UTC')->toIso8601String(),'actor_id'=>$actor->id];break;
                case 'note':break;
                case 'attach':$p['attachments'][]=$input['attachment'];break;
                case 'resolve':
                    if(trim($input['note']??'')===''){throw new DomainException('AR_EXCEPTION_UNRESOLVED');}
                    $result=ArDocumentResult::findOrFail($input['result_id']??'');$run=ArAnalysisRun::findOrFail($result->ar_analysis_run_id);app(ArAnalysis::class)->verify($actor,$run);$d=app(ArAnalysis::class)->document($result);if($run->sap_data_source_id!==$t->sap_data_source_id||$result->family!==$t->family||$result->source_key!==$t->source_key||$d['matching_status']!=='MATCHED'||$d['reasons']!==[]||(!empty($p['sap_correction'])&&($run->sap_snapshot_id===$p['sap_correction']['snapshot_id']||$run->created_at->lt(\Carbon\CarbonImmutable::parse($p['sap_correction']['requested_at']))))){throw new DomainException('AR_EXCEPTION_UNRESOLVED');}$v['state']='RESOLVED';$p['resolution']=['result_id'=>$result->id,'actor_id'=>$actor->id,'at'=>now('UTC')->toIso8601String()];break;
                default:throw new DomainException('AR_TASK_ACTION');
            }
            if(!empty($input['note'])){if(count($p['notes'])>=100){throw new DomainException('AR_TASK_NOTE_LIMIT');}$p['notes'][]=['text'=>$input['note'],'actor_id'=>$actor->id,'action'=>$action,'at'=>now('UTC')->toIso8601String()];}
            $v['payload']=$p;return $this->write($actor,$v,$t);
        },3);
    }
    public function assertNotHeld(int $sourceId,array $invoiceKeys,array $paymentKeys):void {
        $tasks=ArExceptionTask::where('sap_data_source_id',$sourceId)->where(fn($q)=>$q->where(fn($q)=>$q->where('family','Invoices')->whereIn('source_key',$invoiceKeys))->orWhere(fn($q)=>$q->where('family','IncomingPayments')->whereIn('source_key',$paymentKeys)))->lockForUpdate()->get();foreach($tasks as $t){$this->verify($t);if(in_array($t->state,['ON_HOLD','WAITING_SAP'],true)){throw new DomainException('AR_TASK_ON_HOLD');}}
    }
}
