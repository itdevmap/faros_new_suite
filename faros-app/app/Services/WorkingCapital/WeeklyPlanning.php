<?php
namespace App\Services\WorkingCapital;

use App\Models\{BankAccount,ApprovedStatementSnapshot,CashWorkflow,CashSnapshot,SapDataSource,User,Company};
use App\Services\{AccessControl,ApprovalPolicy,AuditTrailService,TestingWorkflowAccess};
use App\Services\Reconciliation\SnapshotEvidence;
use App\Support\Decimal as D;
use Carbon\CarbonImmutable as C;
use DomainException;
use Illuminate\Support\Facades\{DB,Validator};
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/** Versioned weekly planning only. No posting, reconciliation or source rewriting. */
class WeeklyPlanning
{
    public const KINDS=['weekly_plan','cutoff_plan','holding_leg','weekly_actual','loan_schedule'];
    public function __construct(private WeeklyInvoiceCatalog $catalog){}
    public function account(User $u,int $id,string $permission='working_capital.view'):BankAccount
    {
        $a=BankAccount::findOrFail($id);app(AccessControl::class)->authorize($u,$permission,$a->company_id);
        return app(CashEvidence::class)->account($id);
    }
    public function current(int $account,string $week,string $kind='weekly_plan'):?CashWorkflow
    {
        $w=CashWorkflow::where('kind',$kind)->where('bank_account_id',$account)->where('week_start',$week)->orderByDesc('revision')->first();
        if($w)app(CashEvidence::class)->workflow($w);return $w;
    }
    public function balance(User $u,int $account,string $cutoff):array
    {
        try{$a=$this->account($u,$account);}catch(DomainException){return ['account_id'=>$account,'balance'=>null,'candidate'=>null,'status'=>'INVALID','statement_id'=>null,'date'=>null,'reason'=>'Mapping sumber / rekening perlu diperbaiki.'];}
        $p=app(CashConsolidation::class)->bankPosition($u,$a,$cutoff);
        return ['account_id'=>$a->id,'balance'=>$p['balance'],'candidate'=>$p['last_known_balance'],'status'=>$p['status']==='VALID'?'VALID':($p['last_known_balance']!==null?'PARTIAL':$p['status']),'statement_id'=>$p['statement_snapshot_id']??null,'date'=>$p['evidence_date']??null,'reason'=>$p['reason']??'Saldo dokumen bank tervalidasi; bukan sertifikasi GL.'];
    }
    private function window(string $cutoff,string $week):void
    {
        if(C::parse($week)->dayOfWeekIso!==1||$week<=$cutoff||$cutoff<C::parse($week)->subWeek()->toDateString()||$cutoff>C::now('Asia/Jakarta')->toDateString())throw new DomainException('WEEKLY_WINDOW_INVALID');
    }
    private function permissions(User $u,array $companies,string $permission,bool $lock=false):void
    {
        sort($companies);foreach($companies as $company){if($lock)app(AccessControl::class)->lockForMutation($u,$permission,$company);else app(AccessControl::class)->authorize($u,$permission,$company);}
    }
    private function master(CashWorkflow $w,User $u):BankAccount
    {
        app(CashEvidence::class)->workflow($w);$a=$this->account($u,$w->bank_account_id);$s=SapDataSource::findOrFail($a->sap_data_source_id);$d=$w->payload['data'];
        if($w->company_id!==$a->company_id||$w->sap_data_source_id!==$a->sap_data_source_id||$w->environment!==$a->environment||$w->currency_code!==$a->currency_code||$w->company_db!==$s->company_db||$d['account_version']!==$a->version||$d['source_version']!==$s->version)throw new DomainException('CASH_MASTER_CHANGED');
        return $a;
    }
    public function read(User $u,string $id):CashWorkflow
    {
        $w=CashWorkflow::whereIn('kind',self::KINDS)->findOrFail($id);$this->permissions($u,$w->payload['data']['company_ids'],'working_capital.view');$this->master($w,$u);return $w;
    }
    public function save(User $u,string $kind,array $input):CashWorkflow
    {
        if(!in_array($kind,self::KINDS,true))throw new DomainException('WEEKLY_KIND_INVALID');
        if($kind==='loan_schedule')return app(LoanSchedules::class)->save($u,$input);
        $d=Validator::make($input,[
            'bank_account_id'=>'required|integer|min:1','week_start'=>'required|date_format:Y-m-d','cutoff'=>'required|date_format:Y-m-d|before_or_equal:'.C::now('Asia/Jakarta')->toDateString(),'base_id'=>'nullable|uuid','request_key'=>'required|uuid','reason'=>'required|string|min:3|max:500',
            'revision'=>'sometimes|boolean','confirmed'=>'sometimes|boolean','minimum_cash'=>'nullable|string|max:64','selections'=>'sometimes|array|max:500','selections.*.module'=>['required',Rule::in(['ar','ap'])], 'selections.*.id'=>'required|uuid','selections.*.run_id'=>'required|uuid','selections.*.amount'=>'required|string|max:64','selections.*.date'=>'required|date_format:Y-m-d','selections.*.probability'=>'required|integer|between:0,100','selections.*.priority'=>['required',Rule::in(['High','Normal','Low'])],'selections.*.pic'=>'nullable|string|max:100','selections.*.note'=>'nullable|string|max:500',
            'expenses'=>'sometimes|array|max:100','expenses.*.id'=>'nullable|uuid|distinct','expenses.*.category'=>['required',Rule::in(array_keys(config('weekly_workspace.categories')))],'expenses.*.description'=>'required|string|max:250','expenses.*.amount'=>'required|string|max:64','expenses.*.date'=>'required|date_format:Y-m-d','expenses.*.priority'=>['required',Rule::in(['High','Normal','Low'])],'expenses.*.payee'=>'nullable|string|max:150','expenses.*.pic'=>'nullable|string|max:100','expenses.*.note'=>'nullable|string|max:500','expenses.*.schedule_snapshot_id'=>'nullable|uuid','expenses.*.installment_id'=>'nullable|uuid','expenses.*.loan_contract_id'=>'nullable|uuid','expenses.*.ap_reference'=>'prohibited','expenses.*.invoice_key'=>'prohibited','expenses.*.module'=>'prohibited','expenses.*.non_ap'=>'required|accepted',
            'target_account_id'=>'nullable|integer|min:1','pool_id'=>'nullable|uuid','leg'=>['nullable',Rule::in(['contribution','distribution'])],'mechanism'=>['nullable',Rule::in(['intercompany_loan','cash_pooling','capital_contribution'])],'policy_reference'=>'nullable|string|max:100','amount'=>'nullable|string|max:64','date'=>'nullable|date_format:Y-m-d','plan_snapshot_id'=>'nullable|uuid','transaction_id'=>'nullable|uuid','line_key'=>'nullable|string|max:180',
        ])->validate();
        if($kind==='weekly_plan'){
            $d['receipts']=app(WeeklyManualReceipts::class)->normalize($input['receipts']??[],$d['week_start'],$d['request_key']);
            $d+=Validator::make($input,['restricted_cash'=>'nullable|string|max:64'])->validate();
        }
        $permission=match($kind){'holding_leg'=>'working_capital.request_funding','weekly_actual'=>'working_capital.classify',default=>'working_capital.plan'};$a=$this->account($u,(int)$d['bank_account_id'],$permission);$this->window($d['cutoff'],$d['week_start']);
        return DB::transaction(function()use($u,$kind,$d,$a,$permission){
            $companies=[$a->company_id];$accounts=[$a->id];
            if($kind==='holding_leg'){$t=$this->account($u,(int)($d['target_account_id']??0),$permission);$companies[]=$t->company_id;$accounts[]=$t->id;}
            if($kind==='weekly_actual'&&!empty($d['plan_snapshot_id'])&&!empty($d['line_key'])){$target=app(WeeklyActualLink::class)->target($u,$d,$a->id);if($target['type']==='funding'){$companies=array_merge($companies,$target['line']['company_ids']);$accounts=array_merge($accounts,[$target['funding']->bank_account_id,$target['line']['target_account_id']]);}}
            $companies=array_values(array_unique($companies));sort($accounts);$this->permissions($u,$companies,$permission,true);
            $sources=BankAccount::whereIn('id',$accounts)->orderBy('sap_data_source_id')->pluck('sap_data_source_id')->unique();SapDataSource::whereIn('id',$sources)->orderBy('id')->lockForUpdate()->get();BankAccount::whereIn('id',$accounts)->orderBy('id')->lockForUpdate()->get();
            $a=$this->account($u,$a->id,$permission);$source=SapDataSource::findOrFail($a->sap_data_source_id);$key=hash('sha256',$d['request_key']);$requestHash=app(SnapshotEvidence::class)->hash(array_diff_key($d,['request_key'=>true]));
            if($old=CashWorkflow::where('maker_id',$u->id)->where('request_key',$key)->first()){app(CashEvidence::class)->workflow($old);if($old->kind!==$kind||($old->payload['request_hash']??null)!==$requestHash)throw new DomainException('CASH_IDEMPOTENCY_CONFLICT');return $old;}
            $old=in_array($kind,['holding_leg','weekly_actual'],true)?(empty($d['base_id'])?null:$this->read($u,$d['base_id'])):$this->current($a->id,$d['week_start'],$kind);
            if($old&&in_array($kind,['holding_leg','weekly_actual'],true)&&CashWorkflow::where('revision_of_id',$old->id)->exists())throw new DomainException('CASH_REVISION_STALE');
            if($old&&($old->company_id!==$a->company_id||$old->sap_data_source_id!==$a->sap_data_source_id||$old->environment!==$a->environment||$old->company_db!==$source->company_db||$old->currency_code!==$a->currency_code||$old->bank_account_id!==$a->id||$old->kind!==$kind||$old->week_start!==$d['week_start']))throw new DomainException('CASH_NAMESPACE_INTEGRITY');
            if(($d['base_id']??null)!==$old?->id)throw new DomainException('CASH_REVISION_STALE');
            if($old&&in_array($old->status,['submitted','reviewed'],true))throw new DomainException('WEEKLY_REVIEW_LOCKED');
            if($old&&$old->status==='approved'&&$kind==='weekly_actual')throw new DomainException('WEEKLY_APPROVED_LINK_IMMUTABLE');
            if($old&&$old->status==='approved'&&!($d['revision']??false))throw new DomainException('WEEKLY_REVISION_REQUIRED');
            if($old&&$old->status!=='approved'&&$old->maker_id!==$u->id)throw new DomainException('CASH_MAKER_REQUIRED');
            $data=['company_ids'=>$companies,'account_version'=>$a->version,'source_version'=>$source->version,'reason'=>$d['reason'],'planning_only'=>true];
            if($kind==='weekly_plan'){
                $data['confirmed']=(bool)($d['confirmed']??false);
                $data['minimum_cash']=isset($d['minimum_cash'])?D::of($d['minimum_cash'],negative:false):null;$data['selections']=[];$seen=[];
                foreach($d['selections']??[] as $line){$item=$this->catalog->item($u,$a,$line['module'],$line['id']);if($item['run_id']!==$line['run_id'])throw new DomainException('WEEKLY_SOURCE_CHANGED');$k=$line['module'].'|'.$item['invoice_key'];if(isset($seen[$k]))throw new DomainException('CASH_PLAN_DUPLICATE');$seen[$k]=true;
                    $amount=D::of($line['amount'],negative:false);$this->date($line['date'],$d['week_start']);if(D::cmp($amount,'0')<=0||D::cmp($amount,$item['outstanding'])>0)throw new DomainException('CASH_PLAN_CAPACITY_EXCEEDED');
                    $data['selections'][]=$item+['amount'=>$amount,'date'=>$line['date'],'probability'=>$line['module']==='ap'?100:(int)$line['probability'],'priority'=>$line['priority'],'pic'=>$line['pic']??'','note'=>$line['note']??''];
                }
                $data['expenses']=[];foreach($d['expenses']??[] as $expense){if(isset($expense['ap_reference'])||isset($expense['invoice_key']))throw new DomainException('WEEKLY_AP_EXPENSE_DUPLICATE');$this->date($expense['date'],$d['week_start']);$expense['amount']=D::of($expense['amount'],negative:false);if(D::cmp($expense['amount'],'0')<=0)throw new DomainException('WEEKLY_EXPENSE_INVALID');$expense['id']=$expense['id']??(string)Str::uuid();if(!empty($expense['schedule_snapshot_id'])||!empty($expense['installment_id'])||!empty($expense['loan_contract_id'])||in_array($expense['category'],['installment','leasing'],true))$expense=app(LoanSchedules::class)->expense($u,$a,$expense,$d['cutoff']);$data['expenses'][]=array_intersect_key($expense,array_flip(['id','category','description','amount','date','priority','payee','pic','note','non_ap','schedule_snapshot_id','installment_id','loan_contract_id']));}
                $data['receipts']=$d['receipts']??[];
                $restricted=array_key_exists('restricted_cash',$d)?$d['restricted_cash']:($old?->payload['data']['restricted_cash']??null);
                $data['restricted_cash']=$restricted===null?null:D::of($restricted,negative:false);
                if($data['restricted_cash']!==null&&$data['minimum_cash']!==null&&D::cmp($data['restricted_cash'],$data['minimum_cash'])>0)throw new DomainException('WEEKLY_RESTRICTED_EXCEEDS_RESERVE');
                $data['amount']=D::sum([...array_column($data['selections'],'amount'),...array_column($data['expenses'],'amount'),...array_column($data['receipts'],'amount')]);
            }elseif($kind==='cutoff_plan'){$data['proof']=$this->balance($u,$a->id,$d['cutoff']);$data['amount']=$data['proof']['balance']===null?null:D::abs($data['proof']['balance']);}
            elseif($kind==='weekly_actual'){
                if(empty($d['plan_snapshot_id'])||empty($d['transaction_id'])||empty($d['line_key']))throw new DomainException('WEEKLY_ACTUAL_FIELDS_REQUIRED');
                $data+=['plan_snapshot_id'=>$d['plan_snapshot_id'],'transaction_id'=>$d['transaction_id'],'line_key'=>$d['line_key'],'amount'=>D::of($d['amount']??'',negative:false)];if(D::cmp($data['amount'],'0')<=0)throw new DomainException('CASH_POSITIVE_AMOUNT_REQUIRED');$target=app(WeeklyActualLink::class)->target($u,$data,$a->id);$data['actual_type']=$target['type'];$data['planning_only']=false;
            }
            else{
                $data+=['target_account_id'=>(int)$d['target_account_id'],'pool_id'=>$d['pool_id']??null,'leg'=>$d['leg']??null,'mechanism'=>$d['mechanism']??null,'policy_reference'=>$d['policy_reference']??null,'date'=>$d['date']??null,'amount'=>D::of($d['amount']??'',negative:false)];
                if(!$data['leg']||!$data['mechanism']||!$data['date']||D::cmp($data['amount'],'0')<=0)throw new DomainException('WEEKLY_FUNDING_FIELDS_REQUIRED');$this->date($data['date'],$d['week_start']);
                $target=$this->account($u,$data['target_account_id']);$targetSource=SapDataSource::findOrFail($target->sap_data_source_id);$data['target_company_id']=$target->company_id;$data['target_account_version']=$target->version;$data['target_source_version']=$targetSource->version;$data['target_source_id']=$targetSource->id;$data['target_environment']=$target->environment;$data['target_company_db']=$targetSource->company_db;
                $this->holdingScope($a,$target,$data);
            }
            $revision=(int)CashWorkflow::where('kind',$kind)->where('bank_account_id',$a->id)->where('week_start',$d['week_start'])->max('revision')+1;
            $n=['id'=>(string)Str::uuid(),'kind'=>$kind,'company_id'=>$a->company_id,'counterparty_company_id'=>$kind==='holding_leg'?$data['target_company_id']:null,'bank_account_id'=>$a->id,'sap_data_source_id'=>$a->sap_data_source_id,'environment'=>$a->environment,'company_db'=>$source->company_db,'currency_code'=>$a->currency_code,'week_start'=>$d['week_start'],'cutoff'=>$d['cutoff'],'revision'=>$revision,'revision_of_id'=>$old?->id,'maker_id'=>$u->id,'request_key'=>$key];
            $p=['namespace'=>$n,'data'=>$data,'request_hash'=>$requestHash];$w=CashWorkflow::create($n+['status'=>'draft','version'=>1,'payload'=>$p,'content_hash'=>app(SnapshotEvidence::class)->hash($p)]);
            app(AuditTrailService::class)->append('working_capital','cash.created','cash_workflow',$w->id,$u->id,$a->company_id,after:['checksum'=>$w->content_hash,'version'=>1,'status'=>'draft','reason_code'=>'WEEKLY_WORKSPACE_DRAFT']);app(ApprovalPolicy::class)->bind($w,$u);
            if($kind==='weekly_plan'){$this->capacity($u,$w);app(WeeklyManualReceipts::class)->capacity($u,$a,$w);app(LoanSchedules::class)->capacity($u,$w);}if($kind==='weekly_actual')app(WeeklyActualLink::class)->validate($u,$w);return $w;
        },3);
    }
    private function date(string $date,string $week):void { if($date<$week||$date>C::parse($week)->addDays(6)->toDateString())throw new DomainException('WEEKLY_DATE_OUTSIDE_WEEK'); }
    public function holdingScope(BankAccount $a,BankAccount $b,array $d):void
    {
        if(app(AccountLiquidity::class)->designation($a)==='kmk'||app(AccountLiquidity::class)->designation($b)==='kmk')throw new DomainException('WEEKLY_KMK_FUNDING_POLICY_REQUIRED');
        // Current reads after company locks also see an Admin designation changed
        // after an earlier REPEATABLE READ snapshot in this approval transaction.
        $companies=Company::whereIn('id',[$a->company_id,$b->company_id])->orderBy('id');
        if(DB::transactionLevel()>0)$companies->lockForUpdate();
        $holding=$companies->get()->filter(fn($c)=>app(HoldingConfiguration::class)->isHolding($c))->modelKeys();
        if(!$holding&&!app(HoldingConfiguration::class)->ids())throw new DomainException('WEEKLY_HOLDING_NOT_CONFIGURED');
        if($a->company_id===$b->company_id||$a->environment!==$b->environment||$a->currency_code!==$b->currency_code||!in_array($d['leg']==='contribution'?$b->company_id:$a->company_id,$holding,true)||in_array($d['leg']==='contribution'?$a->company_id:$b->company_id,$holding,true))throw new DomainException('WEEKLY_HOLDING_LEG_INVALID');
        if($d['mechanism']==='capital_contribution'&&empty($d['policy_reference']))throw new DomainException('WEEKLY_CAPITAL_POLICY_REFERENCE_REQUIRED');
    }
    public function forecast(User $u,CashWorkflow $w,bool $approvedFunding=true):array
    {
        $this->master($w,$u);$p=$w->payload['data'];$opening=$this->balance($u,$w->bank_account_id,$w->cutoff);$ar=$ap=$expense=$weighted='0.0000';
        foreach($p['selections']??[] as $l){if($l['module']==='ar'){$ar=D::add($ar,$l['amount']);$weighted=D::add($weighted,bcdiv(bcmul($l['amount'],(string)$l['probability'],6),'100',4));}else $ap=D::add($ap,$l['amount']);}
        $otherReceipt=D::sum(array_column($p['receipts']??[],'amount'));$receipts=D::add($ar,$otherReceipt);
        $expense=D::sum(array_column($p['expenses']??[],'amount'));$before=$opening['balance']===null?null:D::sub(D::sub(D::add($opening['balance'],$receipts),$ap),$expense);$in=$out='0.0000';
        $fundingIds=[];if($approvedFunding){try{foreach($this->funding($u,$w->environment,$w->currency_code,$w->week_start,$w->cutoff) as $s){$d=$s->payload['input']['data'];if($s->bank_account_id===$w->bank_account_id){$out=D::add($out,$d['amount']);$fundingIds[]=$s->id;}if($d['target_account_id']===$w->bank_account_id){$in=D::add($in,$d['amount']);$fundingIds[]=$s->id;}}}catch(DomainException){$in=$out=null;$fundingIds=[];}}
        $legacyFundingIds=[];
        if($approvedFunding&&$in!==null){try{$ids=app(AccessControl::class)->companyIds($u,'working_capital.view');$legacy=CashSnapshot::where('kind','funding')->where('environment',$w->environment)->where('currency_code',$w->currency_code)->where('week_start',$w->week_start)->where('cutoff',$w->cutoff)->where(fn($q)=>$q->whereIn('company_id',$ids)->orWhereIn('counterparty_company_id',$ids))->limit(1001)->get();if($legacy->count()>1000)throw new DomainException('CASH_FUNDING_LIMIT');foreach($legacy as $old){$p0=app(CashEvidence::class)->snapshot($old);$l=$p0['input']['data'];if($old->bank_account_id!==$w->bank_account_id&&$l['target_account_id']!==$w->bank_account_id)continue;$this->permissions($u,$l['company_ids'],'working_capital.view');app(CashEvidence::class)->target($p0['input']['namespace'],$l);$remaining=$l['amount'];foreach(app(CashReportService::class)->closures($w->environment,$w->currency_code,now('Asia/Jakarta')->toDateString(),$ids,$old->bank_account_id) as $closure)if($closure['funding_snapshot_id']===$old->id&&($closure['kind']==='funding_cancel'||$closure['expected_date']<=$w->cutoff))$remaining=D::sub($remaining,$closure['amount']);if(D::cmp($remaining,'0')<0)throw new DomainException('CASH_FUNDING_CLOSURE_CAPACITY');if($old->bank_account_id===$w->bank_account_id)$out=D::add($out,$remaining);else $in=D::add($in,$remaining);$legacyFundingIds[]=$old->id;}}catch(DomainException){$in=$out=null;}}
        $ending=$before===null||$in===null||$out===null?null:D::sub(D::add($before,$in),$out);$reserve=$p['minimum_cash']??null;
        return ['opening'=>$opening,'ar'=>$ar,'other_receipt'=>$otherReceipt,'receipts'=>$receipts,'weighted_ar'=>$weighted,'ap'=>$ap,'expense'=>$expense,'before_funding'=>$before,'funding_in'=>$in,'funding_out'=>$out,'legacy_funding_snapshot_ids'=>$legacyFundingIds,'funding_snapshot_ids'=>array_values(array_unique($fundingIds)),'ending'=>$ending,'reserve'=>$reserve,'restricted_cash'=>$p['restricted_cash']??null,'free_cash'=>$ending!==null&&$reserve!==null?D::sub($ending,$reserve):null];
    }
    public function funding(User $u,string $env,string $currency,?string $week,?string $cutoff):\Illuminate\Support\Collection
    {
        $ids=app(AccessControl::class)->companyIds($u,'working_capital.view');
        $rows=CashSnapshot::where('kind','holding_leg')->where(fn($q)=>$q->whereIn('company_id',$ids)->orWhereIn('counterparty_company_id',$ids))->where('environment',$env)->where('currency_code',$currency)->orderBy('approved_at')->limit(1001)->get();if($rows->count()>1000)throw new DomainException('CASH_PLAN_VERSION_LIMIT');
        $superseded=[];foreach($rows as $s){$this->permissions($u,[$s->company_id,$s->counterparty_company_id],'working_capital.view');$p=app(CashEvidence::class)->snapshot($s);$parent=$p['input']['namespace']['revision_of_id'];$count=0;while($parent){if(++$count>100)throw new DomainException('CASH_PLAN_VERSION_LIMIT');$old=CashWorkflow::where('kind','holding_leg')->where('bank_account_id',$s->bank_account_id)->findOrFail($parent);app(CashEvidence::class)->workflow($old);$superseded[$old->id]=true;$parent=$old->revision_of_id;}}
        return $rows->filter(fn($s)=>!isset($superseded[$s->cash_workflow_id])&&($week===null||$s->week_start===$week)&&($cutoff===null||$s->cutoff===$cutoff))->values();
    }
    private function capacity(User $u,CashWorkflow $w):void
    {
        $a=$this->master($w,$u);$used=$this->reserved($a->sap_data_source_id,$a->currency_code,$w->bank_account_id,$w->week_start);
        $others=CashWorkflow::where('kind',ArReceiptPlanning::KIND)->where('sap_data_source_id',$a->sap_data_source_id)->where('company_id',$a->company_id)->where('environment',$a->environment)->where('company_db',$w->company_db)->where('currency_code',$a->currency_code)->where('week_start','>=',C::now('Asia/Jakarta')->startOfWeek()->toDateString())->orderByDesc('revision')->limit(1001)->get();
        if($others->count()>1000)throw new DomainException('CASH_PLAN_VERSION_LIMIT');$seen=[];
        foreach($others as $o){$slot=$o->kind.'|'.$o->bank_account_id.'|'.$o->week_start;if(isset($seen[$slot]))continue;$seen[$slot]=true;if(($o->bank_account_id===$w->bank_account_id&&$o->week_start===$w->week_start)||$o->status==='changes_requested')continue;app(CashEvidence::class)->workflow($o);
            foreach($o->payload['data']['selections']??[] as $l){$k=($l['module']??'ar').'|'.$l['invoice_key'];$used[$k]=D::add($used[$k]??'0',$l['amount']);}}
        // Legacy approved budgets reserve their selected gross capacity too.
        $legacy=CashSnapshot::where('kind','budget')->where('sap_data_source_id',$a->sap_data_source_id)->where('week_start','>',$w->cutoff)->orderByDesc('revision')->limit(1001)->get();if($legacy->count()>1000)throw new DomainException('CASH_PLAN_VERSION_LIMIT');$seen=[];
        foreach($legacy as $s){$slot=$s->bank_account_id.'|'.$s->week_start;if(isset($seen[$slot]))continue;$seen[$slot]=true;foreach(app(CashEvidence::class)->snapshot($s)['input']['data']['lines'] as $l){$k=$l['module'].'|'.$l['invoice_key'];$used[$k]=D::add($used[$k]??'0',$l['amount']);}}
        foreach($w->payload['data']['selections'] as $l){$fresh=$this->catalog->item($u,$a,$l['module'],$l['id']);if($fresh['run_id']!==$l['run_id'])throw new DomainException('WEEKLY_SOURCE_CHANGED');if($fresh['as_of']>C::parse($w->week_start)->addDays(6)->toDateString())throw new DomainException('WEEKLY_SOURCE_AFTER_PLAN_WINDOW');$k=$l['module'].'|'.$l['invoice_key'];if(D::cmp(D::add($used[$k]??'0',$l['amount']),$fresh['outstanding'])>0)throw new DomainException('CASH_PLAN_CAPACITY_EXCEEDED');}
    }
    /** Outstanding commitments: unapproved revisions never release an approved reservation. */
    public function reserved(int $source,string $currency,?int $exceptAccount=null,?string $exceptWeek=null):array
    {
        $rows=CashWorkflow::where('kind','weekly_plan')->where('sap_data_source_id',$source)->where('currency_code',$currency)->where('week_start','>=',C::now('Asia/Jakarta')->startOfWeek()->toDateString())->where(function($q){$same='r.kind=cash_workflows.kind AND r.bank_account_id=cash_workflows.bank_account_id AND r.week_start=cash_workflows.week_start';$q->whereRaw('revision=(SELECT MAX(r.revision) FROM cash_workflows r WHERE '.$same.')')->orWhere(function($q)use($same){$q->where('status','approved')->whereRaw("revision=(SELECT MAX(r.revision) FROM cash_workflows r WHERE ".$same." AND r.status='approved')");});})->orderByDesc('revision')->limit(1001)->get();if($rows->count()>1000)throw new DomainException('CASH_PLAN_VERSION_LIMIT');$slots=[];$latest=[];$approved=[];
        foreach($rows as $row){if($row->bank_account_id===$exceptAccount&&$row->week_start===$exceptWeek)continue;$slot=$row->bank_account_id.'|'.$row->week_start;$take=!isset($latest[$slot])||($row->status==='approved'&&!isset($approved[$slot]));if(!$take)continue;$latest[$slot]=true;if($row->status==='approved')$approved[$slot]=true;app(CashEvidence::class)->workflow($row);if(in_array($row->status,['changes_requested','withdrawn'],true))continue;
            foreach($row->payload['data']['selections'] as $l){$key=$l['module'].'|'.$l['invoice_key'];$slots[$slot][$key]=(D::cmp($slots[$slot][$key]??'0',$l['amount'])>0?$slots[$slot][$key]:$l['amount']);}}
        $used=[];foreach($slots as $values)foreach($values as $key=>$amount)$used[$key]=D::add($used[$key]??'0',$amount);return $used;
    }
    public function transition(User $u,string $id,string $action,int $version,string $comment=''):CashWorkflow
    {
        if(!in_array($action,['submit','review','approve','return','withdraw'],true))throw new DomainException('CASH_ACTION_INVALID');
        $w=$this->read($u,$id);$fundingAuthority=$w->kind==='holding_leg'||($w->kind==='weekly_actual'&&$w->payload['data']['actual_type']==='funding');$permission=$action==='withdraw'?'working_capital.'.match($w->kind){'holding_leg'=>'request_funding','weekly_actual'=>'classify',default=>'plan'}:'working_capital.'.($action==='approve'&&$fundingAuthority?'funding.approve':($action==='return'?'review':$action));$companies=$w->payload['data']['company_ids'];
        return DB::transaction(function()use($u,$w,$action,$version,$comment,$permission,$companies){
            $this->permissions($u,$companies,$permission,true);SapDataSource::whereIn('company_id',$companies)->orderBy('id')->lockForUpdate()->get();BankAccount::whereIn('company_id',$companies)->orderBy('id')->lockForUpdate()->get();$w=CashWorkflow::whereKey($w->id)->lockForUpdate()->firstOrFail();$this->master($w,$u);
            if($w->version!==$version)throw new DomainException('CASH_STALE_VERSION');if($w->kind==='loan_schedule')app(LoanSchedules::class)->assertCurrent($w);elseif(in_array($w->kind,['holding_leg','weekly_actual'],true)?CashWorkflow::where('revision_of_id',$w->id)->exists():$this->current($w->bank_account_id,$w->week_start,$w->kind)?->id!==$w->id)throw new DomainException('CASH_REVISION_STALE');
            $expected=['submit'=>['draft'],'review'=>['submitted'],'approve'=>['reviewed'],'return'=>['submitted','reviewed'],'withdraw'=>['draft','changes_requested']];if(!in_array($w->status,$expected[$action],true))throw new DomainException('WEEKLY_STATUS_INVALID');
            if(in_array($action,['submit','withdraw'],true)&&$w->maker_id!==$u->id)throw new DomainException('CASH_MAKER_REQUIRED');
            if(in_array($action,['review','return','approve'],true)&&app(TestingWorkflowAccess::class)->overlaps($u,$w->environment,$w->company_id,$action==='approve'?[$w->maker_id,$w->reviewer_id]:[$w->maker_id],$companies))throw new DomainException('CASH_SEPARATION_REQUIRED');
            if(in_array($action,['return','withdraw'],true)&&mb_strlen(trim($comment))<3)throw new DomainException('WEEKLY_REJECTION_COMMENT_REQUIRED');
            if($action!=='withdraw')app(ApprovalPolicy::class)->enforce($w,$u,$action==='submit'?'preparer':($action==='approve'?'approver':'reviewer'));
            if(!in_array($action,['return','withdraw'],true)){
                if($w->kind!=='loan_schedule'&&$this->balance($u,$w->bank_account_id,$w->cutoff)['balance']===null)throw new DomainException('WEEKLY_CUTOFF_UNPROVEN');
                if($w->kind==='weekly_plan'){app(AccountLiquidity::class)->validatePlan($u,$w);$this->capacity($u,$w);app(WeeklyManualReceipts::class)->capacity($u,$this->account($u,$w->bank_account_id),$w);app(WeeklyFunding::class)->validatePlanCommitments($u,$w);app(LoanSchedules::class)->capacity($u,$w);if(!($w->payload['data']['confirmed']??false))throw new DomainException('WEEKLY_PLAN_COMPLETENESS_CONFIRMATION_REQUIRED');if(($w->payload['data']['minimum_cash']??null)===null)throw new DomainException('WEEKLY_RESERVE_REQUIRED');}
                if($w->kind==='loan_schedule')app(LoanSchedules::class)->validate($u,$w);
                if($w->kind==='holding_leg')app(WeeklyFunding::class)->validate($u,$w);
                if($w->kind==='weekly_actual')app(WeeklyActualLink::class)->validate($u,$w);
            }
            if($action==='approve'){
                if(!app(AuditTrailService::class)->verify())throw new DomainException('CASH_AUDIT_INTEGRITY');
                foreach([$w->maker_id=>'working_capital.'.match($w->kind){'holding_leg'=>'request_funding','weekly_actual'=>'classify',default=>'plan'},$w->reviewer_id=>'working_capital.review'] as $actor=>$right)$this->permissions(User::findOrFail($actor),$companies,$right,true);
            }
            $status=['submit'=>'submitted','review'=>'reviewed','approve'=>'approved','return'=>'changes_requested','withdraw'=>'withdrawn'][$action];$w->status=$status;$w->version++;if($action==='review')$w->reviewer_id=$u->id;if($action==='approve')$w->approver_id=$u->id;$w->save();
            app(TestingWorkflowAccess::class)->record($u,$w->environment,$w->company_id,$w->id,$action,$action==='approve'?[$w->maker_id,$w->reviewer_id]:($action==='review'?[$w->maker_id]:[]),$w->version);
            app(AuditTrailService::class)->append('working_capital','cash.transitioned','cash_workflow',$w->id,$u->id,$w->company_id,after:['version'=>$w->version,'status'=>$status,'checksum'=>$w->content_hash,'description'=>trim($comment)===''?'Weekly planning '.$action:'Comment stored in signed separate event','reason_code'=>$action==='return'?'WEEKLY_CHANGES_REQUESTED':'WEEKLY_'.$action]);
            if(trim($comment)!=='')app(AuditTrailService::class)->append('working_capital','cash.weekly_comment','cash_workflow',$w->id,$u->id,$w->company_id,after:['checksum'=>hash('sha256',$comment),'version'=>$w->version,'description'=>\Illuminate\Support\Facades\Crypt::encryptString($comment)]);
            if($action==='approve'){
                $result=match($w->kind){'loan_schedule'=>app(LoanSchedules::class)->validate($u,$w),'weekly_plan'=>$this->forecast($u,$w),'weekly_actual'=>app(WeeklyActualLink::class)->validate($u,$w),'holding_leg'=>app(WeeklyFunding::class)->validate($u,$w),default=>['planning_only'=>true]};$p=['input'=>$w->payload,'input_hash'=>$w->content_hash,'result'=>$result];$n=$w->only(['kind','company_id','counterparty_company_id','bank_account_id','sap_data_source_id','environment','company_db','currency_code','week_start','cutoff','revision']);
                $s=CashSnapshot::create($n+['id'=>(string)Str::uuid(),'cash_workflow_id'=>$w->id,'approver_id'=>$u->id,'payload'=>$p,'content_hash'=>app(SnapshotEvidence::class)->hash($p),'approved_at'=>now('UTC')]);app(AuditTrailService::class)->append('working_capital','cash.snapshot_completed','cash_snapshot',$s->id,$u->id,$w->company_id,after:['checksum'=>$s->content_hash,'version'=>$w->revision,'status'=>'approved']);
            }return $w;
        },3);
    }
}
