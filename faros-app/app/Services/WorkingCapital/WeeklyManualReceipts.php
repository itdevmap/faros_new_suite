<?php
namespace App\Services\WorkingCapital;

use App\Models\{CashWorkflow,User,BankAccount};
use App\Support\Decimal as D;
use DomainException;
use Illuminate\Support\Str;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

/** Non-invoice receipts; the original plan's company lock protects cross-account duplicate checks. */
class WeeklyManualReceipts
{
    public function normalize(array $lines,string $week,string $requestKey):array
    {
        $validated=Validator::make(['receipts'=>$lines],['receipts'=>'array|max:100','receipts.*.id'=>'nullable|uuid|distinct','receipts.*.reference'=>'required|string|max:100|distinct','receipts.*.category'=>['required',Rule::in(array_keys(config('weekly_workspace.receipt_categories')))],'receipts.*.description'=>'required|string|max:250','receipts.*.payee'=>'required|string|max:150','receipts.*.date'=>'required|date_format:Y-m-d|after_or_equal:'.$week.'|before_or_equal:'.\Carbon\CarbonImmutable::parse($week)->addDays(6)->toDateString(),'receipts.*.amount'=>'required|string|max:64','receipts.*.pic'=>'nullable|string|max:100','receipts.*.note'=>'nullable|string|max:500','receipts.*.non_ar'=>'required|accepted','receipts.*.invoice_key'=>'prohibited','receipts.*.ar_reference'=>'prohibited','receipts.*.module'=>'prohibited'])->validate()['receipts'];
        $seen=[];$out=[];foreach($validated as $line){$amount=D::of($line['amount'],negative:false);if(D::cmp($amount,'0')<=0)throw new DomainException('CASH_POSITIVE_AMOUNT_REQUIRED');$reference=mb_strtolower(trim($line['reference']));if($reference===''||isset($seen[$reference]))throw new DomainException('CASH_PLAN_DUPLICATE');$seen[$reference]=true;$out[]=array_intersect_key($line,array_flip(['category','description','payee','date','pic','note','non_ar']))+['id'=>$line['id']??(string)\Ramsey\Uuid\Uuid::uuid5(\Ramsey\Uuid\Uuid::NAMESPACE_URL,'weekly-receipt|'.$requestKey.'|'.$reference),'reference'=>trim($line['reference']),'amount'=>$amount];}return $out;
    }
    public function capacity(User $actor,BankAccount $account,CashWorkflow $current):void
    {
        $references=array_map(fn($l)=>mb_strtolower(trim($l['reference'])),$current->payload['data']['receipts']??[]);if(!$references)return;
        $rows=CashWorkflow::where('kind','weekly_plan')->where('company_id',$account->company_id)->where('environment',$account->environment)->where('currency_code',$account->currency_code)->where('week_start','>=',min($current->week_start,now('Asia/Jakarta')->startOfWeek()->toDateString()))->orderByDesc('revision')->limit(1001)->get();if($rows->count()>1000)throw new DomainException('CASH_PLAN_VERSION_LIMIT');$seen=[];
        foreach($rows as $row){if($row->bank_account_id===$current->bank_account_id&&$row->week_start===$current->week_start)continue;$slot=$row->bank_account_id.'|'.$row->week_start;$take=!isset($seen[$slot]['latest'])||($row->status==='approved'&&!isset($seen[$slot]['approved']));if(!$take)continue;$seen[$slot]['latest']=true;if($row->status==='approved')$seen[$slot]['approved']=true;if($row->status==='withdrawn'||$row->status==='changes_requested')continue;app(CashEvidence::class)->workflow($row);foreach($row->payload['data']['receipts']??[] as $line)if(in_array(mb_strtolower(trim($line['reference'])),$references,true))throw new DomainException('CASH_PLAN_DUPLICATE');}
    }
}
