<?php
namespace App\Services\WorkingCapital;

use App\Models\{BankAccount, User};
use App\Services\{AccessControl, AuditTrailService};
use App\Support\Decimal as D;
use DomainException;
use Illuminate\Support\Facades\{DB, Validator};
use Illuminate\Validation\Rule;

/** Management presentation only. Source bank balances and approved results remain signed. */
class AccountLiquidity
{
    public function designation(BankAccount $account): string
    {
        $type=$account->liquidity_type ?? 'operating';
        if(!in_array($type,['operating','kmk'],true))throw new DomainException('WEEKLY_LIQUIDITY_CLASSIFICATION_INVALID');
        return $type;
    }

    public function split(?string $signed, string $type): array
    {
        if(!in_array($type,['operating','kmk'],true))throw new DomainException('WEEKLY_LIQUIDITY_CLASSIFICATION_INVALID');
        $cash=$signed===null?null:($type==='kmk'&&D::cmp($signed,'0')<0?'0.0000':D::of($signed));
        $used=$type==='kmk'?($signed===null?null:(D::cmp($signed,'0')<0?D::abs($signed):'0.0000')):'0.0000';
        return ['liquidity_type'=>$type,'cash_balance'=>$cash,'kmk_used'=>$used,'signed_balance'=>$signed,'facility_available'=>null];
    }

    public function set(User $actor,int $id,array $input): BankAccount
    {
        $d=Validator::make($input,['liquidity_type'=>['required',Rule::in(['operating','kmk'])],
            'liquidity_version'=>'required|integer|min:1','reason'=>'required|string|min:10|max:500'])->validate();
        app(AccessControl::class)->authorize($actor,'admin.companies');
        $meta=app(WeeklyPlanning::class)->account($actor,$id);
        return DB::transaction(function()use($actor,$id,$d,$meta){
            app(AccessControl::class)->lockForMutation($actor,'admin.companies');
            app(AccessControl::class)->lockForMutation($actor,'working_capital.view',$meta->company_id);
            \App\Models\SapDataSource::whereKey($meta->sap_data_source_id)->lockForUpdate()->firstOrFail();
            $a=BankAccount::whereKey($id)->lockForUpdate()->firstOrFail();
            if($a->company_id!==$meta->company_id||$a->sap_data_source_id!==$meta->sap_data_source_id)throw new DomainException('CASH_MASTER_CHANGED');
            app(WeeklyPlanning::class)->account($actor,$id);
            $context=request()->attributes->get('faros.context');
            if(($context['mode']??null)==='operational')abort_unless(
                $context['environment']===$a->environment&&
                (empty($context['company_id'])||(int)$context['company_id']===$a->company_id)&&
                (empty($context['source_id'])||(int)$context['source_id']===$a->sap_data_source_id),404);
            if((int)$a->liquidity_version!==(int)$d['liquidity_version'])throw new DomainException('WEEKLY_LIQUIDITY_VERSION_CHANGED');
            if($this->designation($a)===$d['liquidity_type'])return $a;
            $before=['label'=>$a->liquidity_type,'version'=>(int)$a->liquidity_version];
            $a->liquidity_type=$d['liquidity_type'];$a->liquidity_reference=$d['reason'];$a->liquidity_version++;$a->save();
            app(AuditTrailService::class)->append('working_capital','cash.account_liquidity_changed','bank_account',(string)$a->id,
                actorId:$actor->id,companyId:$a->company_id,before:$before,after:[
                    'label'=>$a->liquidity_type,'version'=>(int)$a->liquidity_version,'description'=>$d['reason'],'changed_fields'=>['liquidity_type','liquidity_reference'],
                    'source_id'=>$a->sap_data_source_id,'environment'=>$a->environment]);
            return $a;
        },3);
    }

    public function sum(array $values): ?string
    {
        return $values&&!in_array(null,$values,true)?D::sum($values):null;
    }

    public function validatePlan(User $actor,\App\Models\CashWorkflow $plan):void
    {
        $a=app(WeeklyPlanning::class)->account($actor,$plan->bank_account_id);
        if($this->designation($a)!=='kmk')return;
        $opening=app(WeeklyPlanning::class)->balance($actor,$a->id,$plan->cutoff)['balance'];
        $daily=$this->daily(app(WeeklyCashProjection::class)->account($plan->week_start,$opening,$plan->payload['data']),$opening,'kmk');
        if($daily['facility_feasibility']==='UNVERIFIED_LIMIT')throw new DomainException('WEEKLY_KMK_LIMIT_UNVERIFIED');
    }

    /** Add a management projection without changing source forecast fields. */
    public function forecast(array $forecast,string $type): array
    {
        foreach(['before_funding','ending'] as $key){$s=$this->split($forecast[$key],$type);$forecast['cash_'.$key]=$s['cash_balance'];$forecast['kmk_'.$key]=$s['kmk_used'];}
        $forecast['cash_free']=$forecast['cash_ending']===null||$forecast['reserve']===null?null:D::sub($forecast['cash_ending'],$forecast['reserve']);
        return $forecast;
    }

    public function daily(array $daily,?string $opening,string $type):array
    {
        $initial=$this->split($opening,$type)['kmk_used'];$need=$daily['need']===null?null:'0.0000';$surplus=$need;$earliest=null;
        $peak=$type==='kmk'&&($initial===null||$daily['days'][0]['receipts']===null)?null:'0.0000';
        foreach($daily['days'] as $i=>&$day){
            foreach(['opening','before_funding','ending'] as $key){$split=$this->split($day[$key],$type);$day['signed_'.$key]=$day[$key];$day[$key]=$split['cash_balance'];if($key==='ending')$day['kmk_used']=$split['kmk_used'];}
            $startUsed=$this->split($day['signed_opening'],$type)['kmk_used'];
            $day['kmk_change']=$day['kmk_used']===null||$startUsed===null?null:D::sub($day['kmk_used'],$startUsed);
            $day['free']=$day['ending']===null||$day['reserve']===null?null:D::sub($day['ending'],$day['reserve']);
            $preFree=$day['before_funding']===null||$day['reserve']===null?null:D::sub($day['before_funding'],$day['reserve']);
            $day['need']=$preFree===null?null:(D::cmp($preFree,'0')<0?D::abs($preFree):'0.0000');
            $beforeUsed=$this->split($day['signed_before_funding'],$type)['kmk_used'];
            if($beforeUsed!==null&&$initial!==null&&$peak!==null){$extra=D::sub($beforeUsed,$initial);if(D::cmp($extra,$peak)>0)$peak=$extra;}
            if($day['need']!==null){if(D::cmp($day['need'],'0')>0){$earliest??=$day['date'];if(D::cmp($day['need'],$need)>0)$need=$day['need'];}
                $available=D::cmp($preFree,'0')>0?$preFree:'0.0000';if($i===0||D::cmp($available,$surplus)<0)$surplus=$available;}
        }unset($day);
        $daily['need']=$need;$daily['surplus']=$surplus;$daily['earliest']=$earliest;
        $daily['kmk_additional']=$peak;$daily['liquidity_type']=$type;
        $daily['facility_feasibility']=$type==='kmk'&&$peak!==null&&D::cmp($peak,'0')>0?'UNVERIFIED_LIMIT':'NOT_ASSUMED';
        if($daily['facility_feasibility']==='UNVERIFIED_LIMIT')$daily['complete']=false;
        return $daily;
    }
}
