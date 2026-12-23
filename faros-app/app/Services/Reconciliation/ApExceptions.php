<?php
namespace App\Services\Reconciliation;
use App\Models\{ApExceptionTask,ApDocumentResult,ApAnalysisRun,SapDataSource,User};
use App\Services\{AccessControl,AuditTrailService};
use DomainException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class ApExceptions {
    public static function isClosedUnmatched(string $family, string $sapStatus, string $matchingStatus): bool
    {
        return $family === 'PurchaseInvoices' && ClosedInvoiceStatus::matches($sapStatus, $matchingStatus);
    }

    public const FIELDS=['id','company_id','sap_data_source_id','environment','company_db','ap_document_result_id','family','source_key','category','priority','state','assignee_id','version','payload'];
    public function verify(ApExceptionTask $t):void {if(!hash_equals($t->content_hash,app(MatchingEvidence::class)->hash($t->only(self::FIELDS)))){throw new DomainException('AP_TASK_INTEGRITY');}app(MatchingEvidence::class)->event('ap.exception_changed',$t->id,$t->content_hash);}
    private function write(User $actor,array $v,?ApExceptionTask $t=null):ApExceptionTask {
        if($t){$this->verify($t);}$v=array_replace($t?->only(self::FIELDS)??[],$v);$v['version']=($t?->version??0)+1;$v['content_hash']=app(MatchingEvidence::class)->hash(array_intersect_key($v,array_flip(self::FIELDS)));if($t){$t->update($v);}else{$t=ApExceptionTask::create($v);}app(AuditTrailService::class)->append('ap','ap.exception_changed','ap_exception_task',$t->id,$actor->id,$t->company_id,after:['checksum'=>$t->content_hash,'status'=>$t->state,'version'=>$t->version,'reason_code'=>$t->category]);return $t;
    }
    public function open(User $actor,string $documentId,string $category):ApExceptionTask {
        $allowed=[ClosedInvoiceStatus::KEY,'PAYMENT_NOT_ALLOCATED','PARTIAL_PAYMENT','NO_PAYMENT_FOUND','WRONG_SUPPLIER','WRONG_INVOICE','AMOUNT_DIFFERENCE','CREDIT_MEMO_VERIFICATION','DOWN_PAYMENT_VERIFICATION','DUPLICATE_PAYMENT','MISSING_SAP_DOCUMENT','SAP_DATA_CONFLICT','CURRENCY_DIFFERENCE'];if(!in_array($category,$allowed,true)){throw new DomainException('AP_EXCEPTION_CATEGORY');}
        $r=app(AnalysisResultRecords::class)->current('ap',$documentId);$run=ApAnalysisRun::findOrFail($r->ap_analysis_run_id);app(AccessControl::class)->authorize($actor,'ap.reconcile',$run->company_id);
        return DB::transaction(function()use($actor,$r,$run,$category){app(AccessControl::class)->lockForMutation($actor,'ap.reconcile',$run->company_id);SapDataSource::whereKey($run->sap_data_source_id)->lockForUpdate()->firstOrFail();app(ApAnalysis::class)->verify($actor,$run);$document=app(ApAnalysis::class)->document($r);
            if ($category === ClosedInvoiceStatus::KEY && ! self::isClosedUnmatched($document['family'], $document['sap_status'], $document['matching_status'])) {
                throw new DomainException('AP_CLOSED_UNMATCHED_REQUIRES_EVIDENCE_GAP');
            }
            $old=ApExceptionTask::where('sap_data_source_id',$run->sap_data_source_id)->where('family',$r->family)->where('source_key',$r->source_key)->where('category',$category)->lockForUpdate()->first();if($old){$this->verify($old);return $old;}
            $sourceAtOpen = ['cutoff' => $run->cutoff, 'currency' => $run->currency_code,
                'amount' => $r->family === 'PurchaseInvoices' ? $document['open_amount'] : $document['unapplied_amount'],
                'matching_status' => $document['matching_status'], 'reason_codes' => $document['reasons']];
            if ($category === ClosedInvoiceStatus::KEY) {
                $sourceAtOpen += ['sap_status' => $document['sap_status'], 'allocation_gap' => $document['residual_upper_bound'] ?? null];
            }
            $recommendedAction = match (true) {
                $category === ClosedInvoiceStatus::KEY => 'Periksa alokasi OP, DP, memo kredit, atau Internal Reconciliation yang menutup invoice.',
                in_array($category, ['WRONG_SUPPLIER', 'WRONG_INVOICE', 'DUPLICATE_PAYMENT', 'SAP_DATA_CONFLICT'], true) => 'Periksa relasi dan bukti SAP; eskalasi koreksi bila diperlukan.',
                default => 'Periksa alokasi, saldo dan bukti sumber sebelum melanjutkan review.',
            };
            return $this->write($actor,['id'=>(string)Str::uuid(),'company_id'=>$run->company_id,'sap_data_source_id'=>$run->sap_data_source_id,'environment'=>$run->environment,'company_db'=>$run->company_db,'ap_document_result_id'=>$r->id,'family'=>$r->family,'source_key'=>$r->source_key,'category'=>$category,'priority'=>in_array($category,['WRONG_SUPPLIER','DUPLICATE_PAYMENT','SAP_DATA_CONFLICT'],true)?'High':'Normal','state'=>'OPEN','assignee_id'=>null,'payload'=>['source_at_open'=>$sourceAtOpen,'recommended_action'=>$recommendedAction,'notes'=>[],'attachments'=>[],'resolution'=>null]]);
        },3);
    }
    public function change(User $actor,string $id,int $version,string $action,array $input=[]):ApExceptionTask {
        $t=ApExceptionTask::findOrFail($id);$permission=in_array($action,['claim','note','attach'],true)?'ap.reconcile':'ap.review';app(AccessControl::class)->authorize($actor,$permission,$t->company_id);
        return DB::transaction(function()use($actor,$t,$version,$action,$input,$permission){app(AccessControl::class)->lockForMutation($actor,$permission,$t->company_id);$source=SapDataSource::whereKey($t->sap_data_source_id)->lockForUpdate()->firstOrFail();$t=ApExceptionTask::whereKey($t->id)->lockForUpdate()->firstOrFail();$this->verify($t);if(!$source->is_active||$source->company_id!==$t->company_id||$source->environment!==$t->environment||$source->company_db!==$t->company_db){throw new DomainException('AP_SOURCE_CHANGED');}if($t->version!==$version){throw new DomainException('AP_TASK_STALE');}$v=[];$p=$t->payload;
            switch($action){
                case 'claim':$v['assignee_id']=$actor->id;if($t->state==='OPEN'){$v['state']='IN_REVIEW';}break;
                case 'assign':$u=User::findOrFail($input['assignee_id']??0);if(!app(AccessControl::class)->allows($u,'ap.view',$t->company_id)||!app(AccessControl::class)->allows($u,'ap.reconcile',$t->company_id)){throw new DomainException('AP_ASSIGNEE_SCOPE');}$v['assignee_id']=$u->id;break;
                case 'hold':$v['state']='ON_HOLD';break;
                case 'reopen':$v['state']='OPEN';break;
                case 'escalate':$v['priority']='High';break;
                case 'correction':$v['state']='WAITING_SAP';$original=ApDocumentResult::findOrFail($t->ap_document_result_id);$originalRun=ApAnalysisRun::findOrFail($original->ap_analysis_run_id);app(ApAnalysis::class)->integrity($originalRun,false);$p['sap_correction']=['snapshot_id'=>$originalRun->sap_snapshot_id,'requested_at'=>now('UTC')->toIso8601String(),'actor_id'=>$actor->id];break;
                case 'note':break;
                case 'attach':$p['attachments'][]=$input['attachment'];break;
                case 'resolve':
                    if(trim($input['note']??'')===''){throw new DomainException('AP_EXCEPTION_UNRESOLVED');}
                    $result=app(AnalysisResultRecords::class)->current('ap',$input['result_id']??'');$run=ApAnalysisRun::findOrFail($result->ap_analysis_run_id);app(ApAnalysis::class)->verify($actor,$run);$d=app(ApAnalysis::class)->document($result);if($run->sap_data_source_id!==$t->sap_data_source_id||$result->family!==$t->family||$result->source_key!==$t->source_key||$d['matching_status']!=='MATCHED'||$d['reasons']!==[]||(!empty($p['sap_correction'])&&($run->sap_snapshot_id===$p['sap_correction']['snapshot_id']||$run->created_at->lt(\Carbon\CarbonImmutable::parse($p['sap_correction']['requested_at']))))){throw new DomainException('AP_EXCEPTION_UNRESOLVED');}$v['state']='RESOLVED';$p['resolution']=['result_id'=>$result->id,'actor_id'=>$actor->id,'at'=>now('UTC')->toIso8601String()];break;
                default:throw new DomainException('AP_TASK_ACTION');
            }
            if(!empty($input['note'])){if(count($p['notes'])>=100){throw new DomainException('AP_TASK_NOTE_LIMIT');}$p['notes'][]=['text'=>$input['note'],'actor_id'=>$actor->id,'action'=>$action,'at'=>now('UTC')->toIso8601String()];}
            $v['payload']=$p;return $this->write($actor,$v,$t);
        },3);
    }
    public function assertNotHeld(int $sourceId,array $invoiceKeys,array $paymentKeys):void {
        $tasks=ApExceptionTask::where('sap_data_source_id',$sourceId)->where(fn($q)=>$q->where(fn($q)=>$q->where('family','PurchaseInvoices')->whereIn('source_key',$invoiceKeys))->orWhere(fn($q)=>$q->where('family','VendorPayments')->whereIn('source_key',$paymentKeys)))->lockForUpdate()->get();foreach($tasks as $t){$this->verify($t);if(in_array($t->state,['ON_HOLD','WAITING_SAP'],true)){throw new DomainException('AP_TASK_ON_HOLD');}}
    }
}
