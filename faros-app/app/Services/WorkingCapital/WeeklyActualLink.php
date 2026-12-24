<?php
namespace App\Services\WorkingCapital;
use App\Models\{CashWorkflow,CashSnapshot,BankTransaction,ReconciliationSnapshot,User};
use App\Services\AccessControl;
use App\Services\Reconciliation\{BankAllocationDocuments,BankReconciliation};
use App\Support\Decimal as D;
use DomainException;

/** Independently approved attribution of already verified cash; never settles an invoice. */
class WeeklyActualLink
{
    public function target(User $u,array $data,int $account):array
    {
        $s=CashSnapshot::where('kind','weekly_plan')->where('bank_account_id',$account)->findOrFail($data['plan_snapshot_id']);
        app(WeeklyPlanning::class)->read($u,$s->cash_workflow_id);$p=app(CashEvidence::class)->snapshot($s);$key=$data['line_key'];
        foreach($p['input']['data']['selections'] as $line)if($key===$line['module'].'|'.$line['invoice_key']){app(AccessControl::class)->authorize($u,$line['module'].'.view',$s->company_id);return ['snapshot'=>$s,'type'=>$line['module'],'line'=>$line,'amount'=>$line['amount']];}
        foreach($p['input']['data']['expenses'] as $line)if($key==='expense:'.$line['id'])return ['snapshot'=>$s,'type'=>'expense','line'=>$line,'amount'=>$line['amount']];
        foreach($p['input']['data']['receipts']??[] as $line)if($key==='receipt:'.$line['id'])return ['snapshot'=>$s,'type'=>'other_receipt','line'=>$line,'amount'=>$line['amount']];
        if(str_starts_with($key,'funding:')){
            $f=CashSnapshot::where('kind','holding_leg')->findOrFail(substr($key,8));$fd=app(CashEvidence::class)->snapshot($f)['input']['data'];
            if(!app(WeeklyPlanning::class)->funding($u,$f->environment,$f->currency_code,$f->week_start,$f->cutoff)->contains('id',$f->id))throw new DomainException('WEEKLY_FUNDING_SUPERSEDED');
            foreach($fd['company_ids'] as $company)app(AccessControl::class)->authorize($u,'working_capital.view',$company);
            if(!in_array($account,[$f->bank_account_id,$fd['target_account_id']],true)||$f->week_start!==$s->week_start||$f->cutoff!==$s->cutoff||$f->currency_code!==$s->currency_code)throw new DomainException('WEEKLY_ACTUAL_SCOPE');
            return ['snapshot'=>$s,'type'=>'funding','line'=>$fd,'amount'=>$fd['amount'],'funding'=>$f];
        }
        throw new DomainException('WEEKLY_ACTUAL_LINE_INVALID');
    }
    public function validate(User $u,CashWorkflow $w):array
    {
        $d=$w->payload['data'];$target=$this->target($u,$d,$w->bank_account_id);$s=$target['snapshot'];$a=app(WeeklyPlanning::class)->account($u,$w->bank_account_id);
        foreach(['bank.match.view','bank.statement.view'] as $right)app(AccessControl::class)->authorize($u,$right,$a->company_id);
        if($s->week_start!==$w->week_start||$s->cutoff!==$w->cutoff||$s->environment!==$w->environment||$s->sap_data_source_id!==$w->sap_data_source_id||$s->currency_code!==$w->currency_code)throw new DomainException('WEEKLY_ACTUAL_SCOPE');
        $tx=BankTransaction::where('bank_account_id',$a->id)->findOrFail($d['transaction_id']);$end=\Carbon\CarbonImmutable::parse($w->week_start)->addDays(6)->toDateString();
        if($tx->transaction_date<=$w->cutoff||$tx->transaction_date>now('Asia/Jakarta')->toDateString())throw new DomainException('WEEKLY_DATE_OUTSIDE_WEEK');
        $bank=app(CashEvidence::class)->matched($tx,now('Asia/Jakarta')->toDateString());$transfer=app(CashEvidence::class)->transfer($tx);
        if($target['type']==='funding'){
            foreach($target['line']['company_ids'] as $company)foreach(['bank.match.view','bank.statement.view'] as $right)app(AccessControl::class)->authorize($u,$right,$company);
            $fd=$target['line'];$outgoing=$target['funding']->bank_account_id===$a->id;if($outgoing!==(D::cmp($bank['signed'],'0')<0))throw new DomainException('CASH_CLASSIFICATION_DIRECTION');$peer=$outgoing?$fd['target_account_id']:$target['funding']->bank_account_id;
            if(!$transfer||!collect($transfer['legs'])->contains(fn($leg)=>$leg['account_id']===$peer))throw new DomainException('WEEKLY_FUNDING_TRANSFER_REQUIRED');
        }elseif($transfer)throw new DomainException('CASH_TRANSFER_NOT_AR_AP');
        elseif(in_array($target['type'],['ar','other_receipt'],true)!==(D::cmp($bank['signed'],'0')>0))throw new DomainException('CASH_CLASSIFICATION_DIRECTION');
        $docCap=null;
        if($target['type']==='other_receipt'&&array_filter(array_keys($this->documentCaps($u,$tx,$bank)),fn($key)=>str_starts_with($key,'ar|')))throw new DomainException('WEEKLY_MANUAL_AR_DUPLICATE');
        if(in_array($target['type'],['ar','ap'],true)){
            $caps=$this->documentCaps($u,$tx,$bank);$docCap=$caps[$d['line_key']]??null;if($docCap===null||D::cmp($d['amount'],$docCap)>0)throw new DomainException('WEEKLY_DOCUMENT_CASH_LINK_UNPROVEN');
        }
        $used='0.0000';$lineUsed='0.0000';$docUsed='0.0000';
        foreach($this->approved($u,$a->id) as $old){$l=$old->payload['input']['data'];if($l['transaction_id']===$tx->id){$used=D::add($used,$l['amount']);if($l['line_key']===$d['line_key'])$docUsed=D::add($docUsed,$l['amount']);}if($l['line_key']===$d['line_key']&&$old->week_start===$w->week_start&&$old->cutoff===$w->cutoff)$lineUsed=D::add($lineUsed,$l['amount']);}
        if(D::cmp(D::add($used,$d['amount']),$bank['amount'])>0||($docCap!==null&&D::cmp(D::add($docUsed,$d['amount']),$docCap)>0))throw new DomainException('WEEKLY_ACTUAL_ALREADY_ALLOCATED');
        // Expense over-spend is allowed and becomes variance; invoice/funding source limits stay bounded.
        if($target['type']==='funding'&&D::cmp(D::add($lineUsed,$d['amount']),$target['amount'])>0)throw new DomainException('WEEKLY_ACTUAL_ALREADY_ALLOCATED');
        return ['transaction_id'=>$tx->id,'date'=>$tx->transaction_date,'planned_date'=>$target['line']['date'],'signed'=>$bank['signed'],'bank_amount'=>$bank['amount'],'type'=>$target['type'],'line_key'=>$d['line_key'],'plan_snapshot_id'=>$s->id,'source_matching_snapshots'=>$bank['matching_snapshots'],'planning_only'=>false];
    }
    public function approved(User $u,int $account):\Illuminate\Support\Collection
    {
        app(WeeklyPlanning::class)->account($u,$account);$rows=CashSnapshot::where('kind','weekly_actual')->where('bank_account_id',$account)->orderBy('approved_at')->limit(10001)->get();if($rows->count()>10000)throw new DomainException('REPORT_TRANSACTION_LIMIT');foreach($rows as $s)app(CashEvidence::class)->snapshot($s);return $rows;
    }
    public function documentCaps(User $u,BankTransaction $tx,array $bank):array
    {
        $evidence=app(CashEvidence::class);$a=$evidence->account($tx->bank_account_id);$out=[];
        foreach(ReconciliationSnapshot::whereIn('id',$bank['matching_snapshots'])->get() as $s){
            $p=$s->payload;$allocations=array_filter($p['allocations']??[],fn($l)=>$l['bank_transaction_id']===$tx->id);$gl=[];foreach($allocations as $l)$gl[$l['gl_key']]=D::add($gl[$l['gl_key']]??'0',$l['amount']);
            foreach($p['document_evidence']??[] as $doc){if(!isset($gl[$doc['gl_key']])||!in_array($doc['family'],['Invoices','PurchaseInvoices'],true))continue;$key=($doc['family']==='Invoices'?'ar':'ap').'|'.$doc['source_key'];$out[$key]=D::add($out[$key]??'0',$doc['allocation']);}
            // Native payment->invoice relation is reusable only for a fully owned GL cash leg.
            $latest=$evidence->latestSource($a->sap_data_source_id,$tx->transaction_date,$s->cutoff);if(!$latest)continue;
            $ctx=$evidence->source($latest->id,['JournalEntries','ChartOfAccounts'],$s->cutoff);$lines=app(BankReconciliation::class)->lines($ctx,$a,$s->cutoff);$index=app(BankAllocationDocuments::class)->index($ctx,$a,$lines,$s->cutoff);
            foreach($index as $doc){if($doc['unavailable']||!isset($gl[$doc['gl_key']],$lines[$doc['gl_key']])||D::cmp($gl[$doc['gl_key']],$lines[$doc['gl_key']]['amount'])!==0||!in_array($doc['family'],['Invoices','PurchaseInvoices'],true))continue;$key=($doc['family']==='Invoices'?'ar':'ap').'|'.$doc['source_key'];$out[$key]=$out[$key]??$doc['amount'];}
        }return $out;
    }
}
