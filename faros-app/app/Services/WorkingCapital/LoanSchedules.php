<?php
namespace App\Services\WorkingCapital;

use App\Models\{BankAccount,BankTransaction,CashWorkflow,CashSnapshot,SapDataSource,User};
use App\Services\{AccessControl,ApprovalPolicy,AuditTrailService};
use App\Services\Reconciliation\SnapshotEvidence;
use App\Support\Decimal as D;
use Carbon\CarbonImmutable as C;
use DomainException;
use Illuminate\Support\Facades\{DB,Validator};
use Illuminate\Support\Str;

/** A versioned remaining schedule, not borrowing authority or a payment instruction. */
class LoanSchedules
{
    public function __construct(private WeeklyInvoiceCatalog $catalog){}
    public function root(CashWorkflow $w):string { return $w->revision_of_id ?? $w->id; }

    public function latest(string $root):?CashWorkflow
    {
        return CashWorkflow::where('kind','loan_schedule')->where(fn($q)=>$q->whereKey($root)->orWhere('revision_of_id',$root))->orderByDesc('revision')->first();
    }

    public function assertCurrent(CashWorkflow $w):void
    {
        if($this->latest($this->root($w))?->id!==$w->id)throw new DomainException('CASH_REVISION_STALE');
    }

    private function rows(BankAccount $a)
    {
        $query=CashWorkflow::where('kind','loan_schedule')->where('company_id',$a->company_id)->where('sap_data_source_id',$a->sap_data_source_id)->where('environment',$a->environment)->where('currency_code',$a->currency_code)->orderByDesc('revision')->orderByDesc('id');
        if((clone $query)->count()>2000)throw new DomainException('LOAN_REGISTER_VERSION_LIMIT');
        return $query->lazy(20);
    }

    public function save(User $u,array $input):CashWorkflow
    {
        $v=Validator::make($input,[
            'bank_account_id'=>'required|integer|min:1','base_id'=>'nullable|uuid','request_key'=>'required|uuid','reason'=>'required|string|min:3|max:500',
            'as_of'=>'required|date_format:Y-m-d|before_or_equal:'.C::now('Asia/Jakarta')->toDateString(),
            'reference'=>'required|string|min:3|max:100','payee'=>'required|string|min:2|max:150','evidence_reference'=>'required|string|min:3|max:250',
            'schedule_type'=>'required|in:installment,leasing','remaining_confirmed'=>'required|accepted',
            'installments'=>'present|array|max:120','installments.*.id'=>'required|uuid|distinct',
            'installments.*.reference'=>'required|string|max:80|distinct','installments.*.due_date'=>'required|date_format:Y-m-d',
            'installments.*.principal'=>'required|string|max:64','installments.*.interest'=>'required|string|max:64','installments.*.fees'=>'required|string|max:64',
            'installments.*.ap_id'=>'nullable|uuid','installments.*.ap_run_id'=>'nullable|uuid',
        ])->validate();
        $a=app(WeeklyPlanning::class)->account($u,(int)$v['bank_account_id'],'working_capital.plan');
        return DB::transaction(function()use($u,$v,$a){
            app(AccessControl::class)->lockForMutation($u,'working_capital.plan',$a->company_id);
            $source=SapDataSource::whereKey($a->sap_data_source_id)->lockForUpdate()->firstOrFail();
            $a=BankAccount::whereKey($a->id)->lockForUpdate()->firstOrFail();
            app(WeeklyPlanning::class)->account($u,$a->id,'working_capital.plan');
            $hash=app(SnapshotEvidence::class)->hash(array_diff_key($v,['request_key'=>true]));$key=hash('sha256',$v['request_key']);
            if($retry=CashWorkflow::where('maker_id',$u->id)->where('request_key',$key)->first()){
                app(CashEvidence::class)->workflow($retry);
                if($retry->kind!=='loan_schedule'||($retry->payload['request_hash']??null)!==$hash)throw new DomainException('CASH_IDEMPOTENCY_CONFLICT');
                return $retry;
            }
            $old=empty($v['base_id'])?null:app(WeeklyPlanning::class)->read($u,$v['base_id']);
            if($old){
                if($old->kind!=='loan_schedule'||$old->company_id!==$a->company_id||$old->sap_data_source_id!==$a->sap_data_source_id||$old->environment!==$a->environment||$old->currency_code!==$a->currency_code)throw new DomainException('CASH_NAMESPACE_INTEGRITY');
                $this->assertCurrent($old);
                if(in_array($old->status,['submitted','reviewed'],true))throw new DomainException('WEEKLY_REVIEW_LOCKED');
                if($old->status!=='approved'&&$old->maker_id!==$u->id)throw new DomainException('CASH_MAKER_REQUIRED');
            }
            if(!$old&&!$v['installments'])throw new DomainException('LOAN_EMPTY_NEW_SCHEDULE');
            $id=(string)Str::uuid();$root=$old?$this->root($old):$id;
            $ref=mb_strtolower(trim($v['reference']));
            foreach($this->rows($a) as $row){
                app(CashEvidence::class)->workflow($row);
                if($this->root($row)!==$root&&mb_strtolower(trim($row->payload['data']['reference']))===$ref)throw new DomainException('LOAN_REFERENCE_DUPLICATE');
            }
            if($old&&mb_strtolower(trim($old->payload['data']['reference']))!==$ref)throw new DomainException('LOAN_REFERENCE_IMMUTABLE');
            if($old&&$v['as_of']<$old->cutoff)throw new DomainException('LOAN_ASOF_BACKDATED');
            $settled=$this->payments($u,$a,$v['as_of']);$lines=[];$refs=[];$apTotals=[];
            foreach($v['installments'] as $line){
                $line=array_intersect_key($line,array_flip(['id','reference','due_date','principal','interest','fees','ap_id','ap_run_id']));
                $entry=mb_strtolower(trim($line['reference']));if($entry===''||isset($refs[$entry]))throw new DomainException('LOAN_INSTALLMENT_DUPLICATE');$refs[$entry]=true;
                foreach(['principal','interest','fees'] as $part)$line[$part]=D::of($line[$part],negative:false);
                $line['amount']=D::sum([$line['principal'],$line['interest'],$line['fees']]);
                $line['settled_before']=$settled[$root.'|'.$line['id']]['amount']??'0.0000';
                $line['settlement_snapshot_ids']=$settled[$root.'|'.$line['id']]['snapshots']??[];
                if(D::cmp($line['amount'],'0')<=0)throw new DomainException('CASH_POSITIVE_AMOUNT_REQUIRED');
                if(!empty($line['ap_id'])){
                    $ap=$this->catalog->item($u,$a,'ap',$line['ap_id']);
                    if(($line['ap_run_id']??null)!==$ap['run_id']||(!isset($ap['as_of'])||$ap['as_of']>$v['as_of'])||D::cmp($line['amount'],$ap['outstanding'])>0)throw new DomainException('LOAN_AP_SOURCE_INVALID');
                    $line['ap_invoice_key']=$ap['invoice_key'];$line['ap_doc_num']=$ap['doc_num'];
                    $apTotals[$ap['invoice_key']]=D::add($apTotals[$ap['invoice_key']]??'0',$line['amount']);
                    if(D::cmp($apTotals[$ap['invoice_key']],$ap['outstanding'])>0)throw new DomainException('LOAN_AP_SOURCE_INVALID');
                }elseif(!empty($line['ap_run_id']))throw new DomainException('LOAN_AP_SOURCE_INVALID');
                $lines[]=$line;
            }
            $week=C::parse($v['as_of'])->startOfWeek()->toDateString();
            $revision=max((int)CashWorkflow::where('kind','loan_schedule')->where('bank_account_id',$a->id)->where('week_start',$week)->max('revision'),$old?->revision??0)+1;
            $data=['company_ids'=>[$a->company_id],'account_version'=>$a->version,'source_version'=>$source->version,
                'contract_id'=>$root,'reference'=>trim($v['reference']),'payee'=>$v['payee'],'evidence_reference'=>$v['evidence_reference'],
                'schedule_type'=>$v['schedule_type'],'installments'=>$lines,'reason'=>$v['reason'],'as_of'=>$v['as_of'],
                'amount'=>D::sum(array_column($lines,'amount')),'approval_basis'=>'remaining_contract_schedule','schedule_data_only'=>true,'planning_only'=>true];
            $n=['id'=>$id,'kind'=>'loan_schedule','company_id'=>$a->company_id,'counterparty_company_id'=>null,'bank_account_id'=>$a->id,'sap_data_source_id'=>$a->sap_data_source_id,'environment'=>$a->environment,'company_db'=>$source->company_db,'currency_code'=>$a->currency_code,'week_start'=>$week,'cutoff'=>$v['as_of'],'revision'=>$revision,'revision_of_id'=>$old?$root:null,'maker_id'=>$u->id,'request_key'=>$key];
            $p=['namespace'=>$n,'data'=>$data,'request_hash'=>$hash];
            $w=CashWorkflow::create($n+['status'=>'draft','version'=>1,'payload'=>$p,'content_hash'=>app(SnapshotEvidence::class)->hash($p)]);
            app(AuditTrailService::class)->append('working_capital','cash.created','cash_workflow',$w->id,$u->id,$a->company_id,after:['checksum'=>$w->content_hash,'version'=>1,'status'=>'draft','reason_code'=>'REMAINING_SCHEDULE_DATA_ONLY']);
            app(ApprovalPolicy::class)->bind($w,$u);$this->validate($u,$w);return $w;
        },3);
    }

    public function validate(User $u,CashWorkflow $w):array
    {
        $d=$w->payload['data'];
        if($w->kind!=='loan_schedule'||($d['approval_basis']??null)!=='remaining_contract_schedule'||!($d['schedule_data_only']??false)||D::cmp($d['amount'],D::sum(array_column($d['installments'],'amount')))!==0)throw new DomainException('LOAN_SCHEDULE_INTEGRITY');
        $a=app(WeeklyPlanning::class)->account($u,$w->bank_account_id);
        $claims=$this->claims($u,$a);$payments=$this->payments($u,$a,$w->cutoff);$ids=[];
        foreach($d['installments'] as $line){
            $key=$d['contract_id'].'|'.$line['id'];$ids[]=$key;
            if(($line['settled_before']??'0.0000')!==($payments[$key]['amount']??'0.0000')||($line['settlement_snapshot_ids']??[])!==($payments[$key]['snapshots']??[]))throw new DomainException('LOAN_SETTLEMENT_CHANGED');
            if(D::cmp($claims[$key]??'0',D::add($line['amount'],$line['settled_before']??'0'))>0)throw new DomainException('LOAN_COMMITTED_AMOUNT_EXCEEDED');
            if(!empty($line['ap_id'])){
                $ap=$this->catalog->item($u,$a,'ap',$line['ap_id']);
                if($ap['run_id']!==$line['ap_run_id']||$ap['invoice_key']!==$line['ap_invoice_key']||(!isset($ap['as_of'])||$ap['as_of']>$w->cutoff)||D::cmp($line['amount'],$ap['outstanding'])>0)throw new DomainException('LOAN_AP_SOURCE_INVALID');
            }
        }
        foreach($claims as $key=>$used)if(str_starts_with($key,$d['contract_id'].'|')&&!in_array($key,$ids,true)&&D::cmp($used,$payments[$key]['amount']??'0')>0)throw new DomainException('LOAN_COMMITTED_LINE_REMOVED');
        // A changed/relabelled installment cannot hide a prior approved AP obligation.
        foreach($this->rows($a) as $previous){if($previous->status!=='approved'||$this->root($previous)!==$d['contract_id'])continue;
            app(CashEvidence::class)->workflow($previous);
            foreach($previous->payload['data']['installments'] as $before){$after=collect($d['installments'])->firstWhere('id',$before['id']);
                if(!empty($before['ap_invoice_key'])){
                    $retained=collect($d['installments'])->contains(fn($l)=>($l['ap_invoice_key']??null)===$before['ap_invoice_key']);
                    if(!$retained&&D::cmp($this->apRemaining($u,$a,$before,$w->cutoff),'0')>0)throw new DomainException('LOAN_AP_MAPPING_IMMUTABLE');
                }elseif($after&&!empty($after['ap_invoice_key']))throw new DomainException('LOAN_AP_MAPPING_IMMUTABLE');
            }
            break;
        }
        return ['schedule_data_only'=>true,'approval_basis'=>$d['approval_basis'],'remaining_contract_amount'=>$d['amount']];
    }

    private function apRemaining(User $u,BankAccount $a,array $line,string $asof):string
    {
        $catalog=$this->catalog;
        try{$open=$catalog->item($u,$a,'ap',$line['ap_id']);return $open['outstanding'];}
        catch(\Illuminate\Database\Eloquent\ModelNotFoundException){}
        catch(DomainException $e){if($e->getMessage()!=='WEEKLY_INVOICE_NOT_OPEN')throw $e;}
        // A missing open-catalog row is not evidence of settlement. Authenticate the current closed document too.
        $c=$catalog->context($u,$a,'ap');$row=\App\Models\ApDocumentResult::where('ap_analysis_run_id',$c['run']->id)->where('family','PurchaseInvoices')->where('source_key',$line['ap_invoice_key'])->first();
        if(!$row)throw new DomainException('LOAN_AP_SETTLEMENT_UNPROVEN');
        $doc=$c['engine']->document($row);$p=$c['payload']['portfolio'][$row->id]??null;
        if(!$p||($doc['portfolio']??null)!==$p||$p['open']===null||$p['as_of']>$asof||$row->currency_code!==$a->currency_code)throw new DomainException('LOAN_AP_SETTLEMENT_UNPROVEN');
        return D::of($p['open'],negative:false);
    }

    /** Gross active reservations: no debt is released by a draft or unverified paid flag. */
    public function claims(User $u,BankAccount $a,?array $payments=null):array
    {
        $same='r.kind=cash_workflows.kind AND r.bank_account_id=cash_workflows.bank_account_id AND r.week_start=cash_workflows.week_start';
        $query=CashWorkflow::where('kind','weekly_plan')->where('company_id',$a->company_id)->where('sap_data_source_id',$a->sap_data_source_id)->where('environment',$a->environment)->where('currency_code',$a->currency_code)->where(fn($q)=>$q->whereRaw('revision=(SELECT MAX(r.revision) FROM cash_workflows r WHERE '.$same.')')->orWhere(fn($q)=>$q->where('status','approved')->whereRaw("revision=(SELECT MAX(r.revision) FROM cash_workflows r WHERE ".$same." AND r.status='approved')")))->orderByDesc('revision')->orderByDesc('id');
        if((clone $query)->count()>2000)throw new DomainException('LOAN_REGISTER_VERSION_LIMIT');$rows=$query->lazy(20);
        $seen=[];$slots=[];
        foreach($rows as $row){$slot=$row->bank_account_id.'|'.$row->week_start;
            if(isset($seen[$slot]['latest'])&&($row->status!=='approved'||isset($seen[$slot]['approved'])))continue;
            $seen[$slot]['latest']=true;if($row->status==='approved')$seen[$slot]['approved']=true;
            if(in_array($row->status,['withdrawn','changes_requested'],true))continue;app(CashEvidence::class)->workflow($row);
            $values=[];foreach($row->payload['data']['expenses']??[] as $l){if(empty($l['loan_contract_id']))continue;$k=$l['loan_contract_id'].'|'.$l['installment_id'];$values[$k]=D::add($values[$k]??'0',$l['amount']);}
            foreach($values as $k=>$amount)$slots[$slot][$k]=D::cmp($slots[$slot][$k]??'0',$amount)>0?$slots[$slot][$k]:$amount;
        }
        if($slots)foreach($payments??$this->payments($u,$a,C::now('Asia/Jakarta')->toDateString()) as $key=>$paid)foreach($paid['slots'] as $slot=>$amount){if(D::cmp($amount,$slots[$slot][$key]??'0')>0)$slots[$slot][$key]=$amount;}
        $used=[];foreach($slots as $values)foreach($values as $k=>$amount)$used[$k]=D::add($used[$k]??'0',$amount);return $used;
    }

    /** Only independently approved native actual + currently matched bank proof can support a roll-forward. */
    public function payments(User $u,BankAccount $a,string $asof):array
    {
        $rows=CashSnapshot::where('kind','weekly_actual')->where('company_id',$a->company_id)->where('sap_data_source_id',$a->sap_data_source_id)->where('environment',$a->environment)->where('currency_code',$a->currency_code)->orderBy('id')->limit(2001)->get();
        if($rows->count()>2000)throw new DomainException('LOAN_REGISTER_VERSION_LIMIT');$out=[];$plans=[];
        foreach($rows as $s){$p=app(CashEvidence::class)->snapshot($s);$d=$p['input']['data'];if(!str_starts_with($d['line_key'],'expense:'))continue;
            if(!isset($plans[$d['plan_snapshot_id']])){if(count($plans)>=20)unset($plans[array_key_first($plans)]);$plans[$d['plan_snapshot_id']]=CashSnapshot::where('kind','weekly_plan')->where('company_id',$a->company_id)->where('sap_data_source_id',$a->sap_data_source_id)->where('environment',$a->environment)->where('currency_code',$a->currency_code)->findOrFail($d['plan_snapshot_id']);}$plan=$plans[$d['plan_snapshot_id']];
            $pd=app(CashEvidence::class)->snapshot($plan)['input']['data'];$line=collect($pd['expenses'])->first(fn($l)=>'expense:'.$l['id']===$d['line_key']);if(empty($line['loan_contract_id']))continue;
            $tx=BankTransaction::where('bank_account_id',$s->bank_account_id)->findOrFail($d['transaction_id']);if($tx->transaction_date>$asof)continue;
            $bank=app(CashEvidence::class)->matched($tx,$asof);
            if($p['result']['type']!=='expense'||$p['result']['transaction_id']!==$tx->id||$p['result']['bank_amount']!==$bank['amount']||D::cmp($bank['signed'],'0')>=0)throw new DomainException('LOAN_SETTLEMENT_UNPROVEN');
            $key=$line['loan_contract_id'].'|'.$line['installment_id'];$out[$key]['amount']=D::add($out[$key]['amount']??'0',$d['amount']);$out[$key]['snapshots'][]=$s->id;$slot=$s->bank_account_id.'|'.$s->week_start;$out[$key]['slots'][$slot]=D::add($out[$key]['slots'][$slot]??'0',$d['amount']);
        }return $out;
    }

    public function expense(User $u,BankAccount $a,array $expense,string $cutoff):array
    {
        if(empty($expense['schedule_snapshot_id'])||empty($expense['installment_id']))throw new DomainException('LOAN_SOURCE_REQUIRED');
        $s=CashSnapshot::where('kind','loan_schedule')->findOrFail($expense['schedule_snapshot_id']);
        if($s->company_id!==$a->company_id||$s->sap_data_source_id!==$a->sap_data_source_id||$s->environment!==$a->environment||$s->currency_code!==$a->currency_code||$s->cutoff>$cutoff)throw new DomainException('LOAN_SOURCE_SCOPE');
        $d=app(CashEvidence::class)->snapshot($s)['input']['data'];
        $approved=$this->rows($a)->first(fn($w)=>$w->status==='approved'&&$this->root($w)===$d['contract_id']);
        if($approved?->id!==$s->cash_workflow_id)throw new DomainException('LOAN_APPROVED_VERSION_CHANGED');
        $line=collect($d['installments'])->firstWhere('id',$expense['installment_id']);
        if(!$line||!empty($line['ap_id']))throw new DomainException('LOAN_USE_NATIVE_AP');
        if(D::cmp($expense['amount'],$line['amount'])>0)throw new DomainException('LOAN_COMMITTED_AMOUNT_EXCEEDED');
        return array_replace($expense,['loan_contract_id'=>$d['contract_id'],'category'=>$d['schedule_type'],'description'=>$d['reference'].' / '.$line['reference'],'payee'=>$d['payee'],'non_ap'=>true]);
    }

    public function capacity(User $u,CashWorkflow $w):void
    {
        if(!array_filter($w->payload['data']['expenses']??[],fn($l)=>!empty($l['schedule_snapshot_id'])))return;
        $a=app(WeeklyPlanning::class)->account($u,$w->bank_account_id);$paid=$this->payments($u,$a,C::now('Asia/Jakarta')->toDateString());$used=$this->claims($u,$a,$paid);
        foreach($w->payload['data']['expenses']??[] as $l){if(empty($l['schedule_snapshot_id']))continue;
            $canonical=$this->expense($u,$a,$l,$w->cutoff);if($canonical['loan_contract_id']!==($l['loan_contract_id']??null))throw new DomainException('LOAN_SOURCE_SCOPE');
            $s=CashSnapshot::findOrFail($l['schedule_snapshot_id']);$line=collect($s->payload['input']['data']['installments'])->firstWhere('id',$l['installment_id']);
            $key=$l['loan_contract_id'].'|'.$l['installment_id'];$usedAmount=$used[$key]??'0';if(D::cmp($paid[$key]['amount']??'0',$usedAmount)>0)$usedAmount=$paid[$key]['amount'];
            if(D::cmp($usedAmount,D::add($line['amount'],$line['settled_before']??'0'))>0)throw new DomainException('LOAN_COMMITTED_AMOUNT_EXCEEDED');
        }
    }

    public function page(User $u,BankAccount $a,int $page):array
    {
        app(WeeklyPlanning::class)->account($u,$a->id);
        $roots=CashWorkflow::where('kind','loan_schedule')->where('company_id',$a->company_id)->where('sap_data_source_id',$a->sap_data_source_id)->where('environment',$a->environment)->where('currency_code',$a->currency_code)->whereNull('revision_of_id')->orderByDesc('created_at')->paginate(10,['id'],'page',$page);
        $paid=$this->payments($u,$a,C::now('Asia/Jakarta')->toDateString());$used=$this->claims($u,$a,$paid);$out=[];$all=$this->rows($a);
        foreach($roots as $root){$w=$this->latest($root->id);app(WeeklyPlanning::class)->read($u,$w->id);$d=$w->payload['data'];
            $approved=$all->first(fn($x)=>$x->status==='approved'&&$this->root($x)===$root->id);
            $snapshot=$approved?CashSnapshot::where('cash_workflow_id',$approved->id)->first():null;
            $selection=[];$approvedSource=null;if($snapshot){$sd=app(CashEvidence::class)->snapshot($snapshot)['input']['data'];$approvedSource=array_intersect_key($sd,array_flip(['reference','payee','schedule_type','as_of']));foreach($sd['installments'] as $line){$key=$root->id.'|'.$line['id'];$reserved=$used[$key]??'0';$line['verified_paid']=$paid[$key]['amount']??'0.0000';if(D::cmp($line['verified_paid'],$reserved)>0)$reserved=$line['verified_paid'];$available=D::sub(D::add($line['amount'],$line['settled_before']??'0'),$reserved);$line['unallocated']=D::cmp($available,'0')<0?'0.0000':$available;if(!empty($line['ap_id'])){$line['unallocated']=null;$line['verified_paid']=null;}$selection[]=$line;}}
            $abilities=[];foreach(['plan','submit','review','approve'] as $right)$abilities[$right]=app(AccessControl::class)->allows($u,'working_capital.'.$right,$a->company_id);
            $out[]=['id'=>$w->id,'root_id'=>$root->id,'version'=>$w->version,'revision'=>$w->revision,'status'=>$w->status,'maker_id'=>$w->maker_id,'reviewer_id'=>$w->reviewer_id,'data'=>$d,'snapshot_id'=>$snapshot?->id,'approved_source'=>$approvedSource,'approved_installments'=>$selection,'abilities'=>$abilities];
        }
        return ['items'=>$out,'page'=>$roots->currentPage(),'last_page'=>$roots->lastPage(),'total'=>$roots->total()];
    }
}
