<?php

namespace App\Services\Reconciliation;

use App\Models\{BankAccount,BankMatchCurrent,BankTransaction,SapDataSource,User};
use App\Services\AccessControl;
use DomainException;
use Illuminate\Support\Facades\{DB,Validator};
use Illuminate\Validation\Rule;

/** Display the same signed matching population as Bank monitoring, separately from final approval. */
class DashboardBankProgress
{
    public function read(User $actor, array $input, bool $details = false): array
    {
        $f=Validator::make($input,['company_ids'=>'required|array|min:1|max:100','company_ids.*'=>'required|integer|min:1|distinct','source_id'=>'nullable|integer|min:1','environment'=>['required',Rule::in(['Testing','Production'])],'currency'=>'required|regex:/^[A-Z]{3}$/D','period_start'=>'required|date_format:Y-m-d','cutoff'=>'required|date_format:Y-m-d|after_or_equal:period_start|'.\App\Support\BusinessDate::notAfterToday()])->validate();
        $out=['module'=>'bank','label'=>'Bank','icon'=>'bank','done'=>null,'total'=>null,'finalized'=>null,'unit'=>'mutasi matched · approval terpisah'];
        foreach($f['company_ids'] as $id) { foreach(['reports.view','bank.match.view','bank.statement.view'] as $right) { if(!app(AccessControl::class)->allows($actor,$right,(int)$id)) { return $out; } } }
        return DB::transaction(function() use($f,$out,$details) {
        $accounts=BankAccount::whereIn('company_id',$f['company_ids'])->where('environment',$f['environment'])->where('currency_code',$f['currency'])->where('is_active',true)->whereIn('sap_data_source_id',SapDataSource::whereIn('company_id',$f['company_ids'])->where('environment',$f['environment'])->where('is_active',true)->select('id'))->when($f['source_id']??null,fn($q,$id)=>$q->where('sap_data_source_id',$id))->limit(101)->get();
        if($accounts->count()>100) { throw new DomainException('REPORT_MASTER_LIMIT'); }
        $tx=BankTransaction::whereIn('company_id',$f['company_ids'])->whereIn('bank_account_id',$accounts->modelKeys())->where('environment',$f['environment'])->where('currency_code',$f['currency'])->whereBetween('transaction_date',[$f['period_start'],$f['cutoff']]);
        $states=BankMatchCurrent::whereIn('company_id',$f['company_ids'])->whereIn('bank_account_id',$accounts->modelKeys())->where('environment',$f['environment'])->whereIn('bank_transaction_id',(clone $tx)->select('bank_transactions.id'));
        $p=app(BankMonitoringProjection::class)->read($states,$tx,$accounts,$f['period_start'],$f['cutoff']);
        $matched=$final=0;foreach($p['groups'] as $g) { if($g['matching_status']==='MATCHED') { $matched+=(int)$g['n'];if($g['workflow_status']==='FINALIZED') { $final+=(int)$g['n']; } } }
        if ($details) {
            $out['accounts'] = [];
            foreach ($accounts as $account) {
                $total = (int) ($p['transaction_accounts'][$account->id] ?? 0);
                $done = array_sum(array_column(array_filter($p['account_groups'], fn ($g) => $g['bank_account_id'] === $account->id && $g['matching_status'] === 'MATCHED'), 'n'));
                $out['accounts'][$account->id] = ['total' => $total, 'matched' => $done, 'pending' => $total - $done];
            }
        }
        return array_replace($out,['done'=>$p['transaction_count']?$matched:null,'total'=>$p['transaction_count']?:null,'finalized'=>$p['transaction_count']?$final:null]);
        },3);
    }
}
