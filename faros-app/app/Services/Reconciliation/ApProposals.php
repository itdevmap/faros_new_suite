<?php
namespace App\Services\Reconciliation;
use App\Models\{ApAnalysisRun,ApAllocationClaim,ReconciliationCase,SapDataSource,User};
use App\Services\{AccessControl,ApprovalPolicy,AuditTrailService};
use App\Support\Decimal as D;
use DomainException;
use Illuminate\Support\Facades\{DB,Validator};
use Illuminate\Support\Str;

/** FAROS attributions/proposals only. Never creates a SAP application. */
class ApProposals {
    public const CLAIM=['id','company_id','sap_data_source_id','environment','company_db','currency_code','reconciliation_case_id','ap_analysis_run_id','payment_key','invoice_key','mode','card_hash','amount','state','version'];
    public function create(User $actor,array $input):ReconciliationCase {
        $d=Validator::make($input,['run_id'=>'required|uuid','mode'=>'required|in:SOURCE_ATTRIBUTION,UNAPPLIED_PROPOSAL','request_key'=>'required|uuid','handoff_id'=>'sometimes|required|uuid','lines'=>'required|array|min:1|max:100','lines.*.invoice_key'=>'required|string|max:128','lines.*.payment_key'=>'required|string|max:128','lines.*.amount'=>'required|string|max:32'])->validate();
        $run=ApAnalysisRun::findOrFail($d['run_id']);app(AccessControl::class)->authorize($actor,'ap.reconcile',$run->company_id);
        return DB::transaction(function()use($actor,$d,$run){
            app(AccessControl::class)->lockForMutation($actor,'ap.reconcile',$run->company_id);SapDataSource::whereKey($run->sap_data_source_id)->lockForUpdate()->firstOrFail();app(ApAnalysis::class)->verify($actor,$run);
            $key=hash('sha256',$d['request_key']);$requestHash=app(MatchingEvidence::class)->hash(array_diff_key($d,['request_key'=>true]));
            if($old=ReconciliationCase::where('maker_id',$actor->id)->where('module','ap')->where('request_key',$key)->first()){app(ReconciliationWorkflow::class)->integrity($old);if(($old->payload['request_hash']??null)!==$requestHash){throw new DomainException('AP_IDEMPOTENCY_CONFLICT');}return $old;}
            $p=$this->resolve($run,$d['lines'],$d['mode']);$p['request_hash']=$requestHash;$p['namespace']=['module'=>'ap','company_id'=>$run->company_id,'sap_data_source_id'=>$run->sap_data_source_id,'environment'=>$run->environment,'company_db'=>$run->company_db,'sap_snapshot_id'=>$run->sap_snapshot_id,'bank_account_id'=>null,'cutoff'=>$run->cutoff,'currency_code'=>$run->currency_code,'maker_id'=>$actor->id];
            $c=ReconciliationCase::create($p['namespace']+['id'=>(string)Str::uuid(),'payload'=>$p,'content_hash'=>app(SnapshotEvidence::class)->hash($p),'request_key'=>$key,'status'=>'draft','version'=>1]);
            app(AuditTrailService::class)->append('reconciliation','recon.created','reconciliation_case',$c->id,$actor->id,$c->company_id,after:['checksum'=>$c->content_hash,'status'=>'draft','version'=>1]);app(ApprovalPolicy::class)->bind($c,$actor);$this->claims($actor,$c,'RESERVED');if(isset($d['handoff_id'])){app(BankDocumentHandoff::class)->link($actor,$d['handoff_id'],$c);}return $c;
        },3);
    }
    public function verifyClaim(ApAllocationClaim $c):void {
        if(!hash_equals($c->content_hash,app(MatchingEvidence::class)->hash($c->only(self::CLAIM)))){throw new DomainException('AP_CLAIM_INTEGRITY');}app(MatchingEvidence::class)->event('ap.claim_changed',$c->id,$c->content_hash);
        $case=ReconciliationCase::findOrFail($c->reconciliation_case_id);app(ReconciliationWorkflow::class)->integrity($case);$expected=collect($case->payload['proposal']['lines']??[])->first(fn($l)=>$l['payment_key']===$c->payment_key&&$l['invoice_key']===$c->invoice_key);
        if(!$expected||D::cmp($expected['amount'],$c->amount)!==0||($case->payload['proposal']['mode']??null)!==$c->mode||($case->payload['proposal']['run_id']??null)!==$c->ap_analysis_run_id||$case->sap_data_source_id!==$c->sap_data_source_id||$case->company_id!==$c->company_id||$case->environment!==$c->environment||$case->company_db!==$c->company_db||$case->currency_code!==$c->currency_code){throw new DomainException('AP_CLAIM_INTEGRITY');}
    }
    public function resolve(ApAnalysisRun $run,array $lines,string $mode,?string $caseId=null):array {
        if(!in_array($mode,['SOURCE_ATTRIBUTION','UNAPPLIED_PROPOSAL'],true)){throw new DomainException('AP_PROPOSAL_MODE');}
        app(ApAnalysis::class)->integrity($run);
        $e=app(SnapshotEvidence::class)->readFinancial($run->sap_snapshot_id,app(ApSourceSettlement::class)->requiredObjects(),$run->cutoff);$data=app(ApAnalysis::class)->calculate($e,$run->cutoff,$run->currency_code,DocumentAnalysisPeriod::fromRun($run));$docs=collect($data['documents']);$invoices=$docs->where('family','PurchaseInvoices')->keyBy('source_key');$payments=$docs->where('family','VendorPayments')->keyBy('source_key');$seen=[];$normalized=[];$bp=null;$control=null;$paymentTotals=[];$invoiceTotals=[];
        foreach($lines as $line){$i=$invoices->get($line['invoice_key']);$p=$payments->get($line['payment_key']);$edge=$line['payment_key'].':'.$line['invoice_key'];
            if(!$i||!$p||isset($seen[$edge])||$i['card_code']!==$p['card_code']||$i['cancelled']||$i['matching_status']==='DISCREPANCY'||$p['sap_status']!=='ACTIVE'||($bp!==null&&$bp!==$i['card_code'])||($control!==null&&$control!==$i['control_account'])){throw new DomainException('AP_PROPOSAL_RELATIONSHIP');}$seen[$edge]=true;$bp=$i['card_code'];$control=$i['control_account'];$amount=D::of($line['amount'],'plain',false);if(D::cmp($amount,'0')<=0){throw new DomainException('AP_PROPOSAL_AMOUNT');}
            $sourceAmount=D::sum(array_column(array_filter($i['applications'],fn($a)=>$a['kind']==='payment'&&$a['source_key']===$p['source_key']),'amount'));
            if($mode==='SOURCE_ATTRIBUTION'){if(D::cmp($amount,$sourceAmount)>0){throw new DomainException('AP_SOURCE_APPLICATION_UNPROVEN');}}elseif($i['open_amount']===null||$p['unapplied_amount']===null||D::cmp($amount,$i['open_amount'])>0||D::cmp($amount,$p['unapplied_amount'])>0){throw new DomainException('AP_CAPACITY_UNKNOWN');}
            $normalized[]=['invoice_key'=>$i['source_key'],'payment_key'=>$p['source_key'],'amount'=>$amount];$paymentTotals[$p['source_key']]=D::add($paymentTotals[$p['source_key']]??'0',$amount);$invoiceTotals[$i['source_key']]=D::add($invoiceTotals[$i['source_key']]??'0',$amount);
        }
        app(ApExceptions::class)->assertNotHeld($run->sap_data_source_id,array_keys($invoiceTotals),array_keys($paymentTotals));
        $claims=ApAllocationClaim::where('sap_data_source_id',$run->sap_data_source_id)->where('currency_code',$run->currency_code)->orderBy('id')->lockForUpdate()->get();$usedPayments=[];$usedInvoices=[];$usedEdges=[];
        foreach($claims as $claim){$this->verifyClaim($claim);if($claim->reconciliation_case_id===$caseId||$claim->state==='RELEASED'||$claim->mode!==$mode){continue;}$usedPayments[$claim->payment_key]=D::add($usedPayments[$claim->payment_key]??'0',$claim->amount);$usedInvoices[$claim->invoice_key]=D::add($usedInvoices[$claim->invoice_key]??'0',$claim->amount);$edge=$claim->payment_key.':'.$claim->invoice_key;$usedEdges[$edge]=D::add($usedEdges[$edge]??'0',$claim->amount);}
        foreach($paymentTotals as $key=>$sum){$p=$payments->get($key);$cap=$mode==='SOURCE_ATTRIBUTION'?($p['settlement_applied_amount']??$p['applied_amount']):$p['unapplied_amount'];if($cap===null||D::cmp(D::add($sum,$usedPayments[$key]??'0'),$cap)>0){throw new DomainException('AP_ALLOCATION_CAPACITY');}}
        foreach($invoiceTotals as $key=>$sum){$i=$invoices->get($key);$cap=$mode==='SOURCE_ATTRIBUTION'?$i['applied_amount']:$i['open_amount'];if($cap===null||D::cmp(D::add($sum,$usedInvoices[$key]??'0'),$cap)>0){throw new DomainException('AP_ALLOCATION_CAPACITY');}}
        foreach($normalized as $line){if($mode==='SOURCE_ATTRIBUTION'){$i=$invoices->get($line['invoice_key']);$cap=D::sum(array_column(array_filter($i['applications'],fn($a)=>$a['kind']==='payment'&&$a['source_key']===$line['payment_key']),'amount'));if(D::cmp(D::add($line['amount'],$usedEdges[$line['payment_key'].':'.$line['invoice_key']]??'0'),$cap)>0){throw new DomainException('AP_ALLOCATION_CAPACITY');}}}
        usort($normalized,fn($a,$b)=>strcmp($a['payment_key'].':'.$a['invoice_key'],$b['payment_key'].':'.$b['invoice_key']));$base=app(ApSourceSettlement::class)->previewVerified($e,$run->cutoff,$run->currency_code,$control,$bp);unset($e);
        $base['kind']='ap_allocation';$base['proposal']=['run_id'=>$run->id,'mode'=>$mode,'lines'=>$normalized,'total'=>D::sum(array_column($normalized,'amount')),'effect'=>'FAROS attribution/proposal only; SAP source balances unchanged'];return $base;
    }
    public function revalidate(ReconciliationCase $c):array {
        $p=$c->payload;$run=ApAnalysisRun::findOrFail($p['proposal']['run_id']);$claims=ApAllocationClaim::where('reconciliation_case_id',$c->id)->lockForUpdate()->get();if($claims->count()!==count($p['proposal']['lines'])){throw new DomainException('AP_CLAIM_INTEGRITY');}foreach($claims as $claim){$this->verifyClaim($claim);}return $this->resolve($run,$p['proposal']['lines'],$p['proposal']['mode'],$c->id);
    }
    public function claims(User $actor,ReconciliationCase $c,string $state):void {
        foreach($c->payload['proposal']['lines'] as $line){$claim=ApAllocationClaim::where('reconciliation_case_id',$c->id)->where('payment_key',$line['payment_key'])->where('invoice_key',$line['invoice_key'])->lockForUpdate()->first();if($claim){$this->verifyClaim($claim);if($claim->state===$state){continue;}}
            $v=['id'=>$claim?->id??(string)Str::uuid(),'company_id'=>$c->company_id,'sap_data_source_id'=>$c->sap_data_source_id,'environment'=>$c->environment,'company_db'=>$c->company_db,'currency_code'=>$c->currency_code,'reconciliation_case_id'=>$c->id,'ap_analysis_run_id'=>$c->payload['proposal']['run_id'],'payment_key'=>$line['payment_key'],'invoice_key'=>$line['invoice_key'],'mode'=>$c->payload['proposal']['mode'],'card_hash'=>hash_hmac('sha256',$c->payload['card_code'],config('intake.account_hash_key')),'amount'=>$line['amount'],'state'=>$state,'version'=>($claim?->version??0)+1];$v['content_hash']=app(MatchingEvidence::class)->hash($v);if($claim){$claim->update($v);}else{ApAllocationClaim::create($v);}app(AuditTrailService::class)->append('ap','ap.claim_changed','ap_allocation_claim',$v['id'],$actor->id,$c->company_id,after:['checksum'=>$v['content_hash'],'version'=>$v['version'],'status'=>$state]);
        }
    }
}
