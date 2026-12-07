<?php
namespace App\Services\Reconciliation;
use App\Models\{BankMatchingRuleVersion,SapDataSource,User};
use App\Services\{AccessControl,AuditTrailService};
use DomainException;
use Illuminate\Support\Facades\{DB,Validator};
use Illuminate\Support\Str;

class BankMatchingRules {
    public const DEFAULT_WEIGHTS=['amount'=>30,'reference'=>30,'relationship'=>20,'date'=>10,'business_partner'=>10];
    public function verify(BankMatchingRuleVersion $v):void {
        if(!hash_equals($v->content_hash,app(MatchingEvidence::class)->hash($v->definition))){throw new DomainException('BANK_RULE_INTEGRITY');}
        foreach(['id','sap_data_source_id','creator_id','version'] as $f){if(($v->definition[$f]??null)!==$v->$f){throw new DomainException('BANK_RULE_INTEGRITY');}}
        app(MatchingEvidence::class)->event('matching.rule_drafted',$v->id,$v->content_hash);
        if($v->status==='published'){
            $event=\App\Models\AuditEvent::where('action','matching.rule_published')->where('entity_id',$v->id)->first();
            app(MatchingEvidence::class)->event('matching.rule_published',$v->id,$v->content_hash);
            if(!$event||$event->actor_id!==$v->publisher_id||$v->publisher_id===$v->creator_id){throw new DomainException('BANK_RULE_INTEGRITY');}
        }
    }
    public function draft(User $actor,int $sourceId,array $input):BankMatchingRuleVersion {
        app(AccessControl::class)->authorize($actor,'admin.roles');
        $rules=[];foreach(array_keys(self::DEFAULT_WEIGHTS) as $key){$rules['weights.'.$key]=['required','integer','between:0,100'];}
        $d=Validator::make($input,$rules)->validate();$weights=array_map('intval',$d['weights']);ksort($weights);
        if(array_sum($weights)!==100||$weights['amount']<1||$weights['reference']<1||$weights['relationship']<1){throw new DomainException('BANK_RULE_WEIGHTS');}
        return DB::transaction(function()use($actor,$sourceId,$weights){
            app(AccessControl::class)->lockForMutation($actor,'admin.roles');$s=SapDataSource::whereKey($sourceId)->where('is_active',true)->lockForUpdate()->firstOrFail();
            $p=['id'=>(string)Str::uuid(),'sap_data_source_id'=>$s->id,'creator_id'=>$actor->id,'version'=>(int)BankMatchingRuleVersion::where('sap_data_source_id',$s->id)->max('version')+1,'date_tolerance_days'=>7,'auto_exact_only'=>true,'weights'=>$weights];
            $v=BankMatchingRuleVersion::create(array_intersect_key($p,array_flip(['id','sap_data_source_id','creator_id','version']))+['definition'=>$p,'content_hash'=>app(MatchingEvidence::class)->hash($p),'status'=>'draft','created_at'=>now('UTC')]);
            app(AuditTrailService::class)->append('bank','matching.rule_drafted','bank_matching_rule',$v->id,$actor->id,$s->company_id,after:['checksum'=>$v->content_hash,'version'=>$v->version,'status'=>'draft']);return $v;
        },3);
    }
    public function publish(User $actor,string $id):BankMatchingRuleVersion {
        $v=BankMatchingRuleVersion::findOrFail($id);$s=SapDataSource::findOrFail($v->sap_data_source_id);
        app(AccessControl::class)->authorize($actor,'bank.match.approve',$s->company_id);
        return DB::transaction(function()use($actor,$id,$s){
            app(AccessControl::class)->lockForMutation($actor,'bank.match.approve',$s->company_id);SapDataSource::whereKey($s->id)->where('is_active',true)->lockForUpdate()->firstOrFail();
            $v=BankMatchingRuleVersion::whereKey($id)->lockForUpdate()->firstOrFail();$this->verify($v);
            if($v->creator_id===$actor->id){throw new DomainException('BANK_RULE_INDEPENDENCE');}
            if($v->status==='published'){return $v;}
            app(AccessControl::class)->lockForMutation(User::findOrFail($v->creator_id),'admin.roles');
            $v->update(['status'=>'published','publisher_id'=>$actor->id,'published_at'=>now('UTC')]);
            app(AuditTrailService::class)->append('bank','matching.rule_published','bank_matching_rule',$v->id,$actor->id,$s->company_id,after:['checksum'=>$v->content_hash,'version'=>$v->version,'status'=>'published']);return $v;
        },3);
    }
    public function current(int $source):?BankMatchingRuleVersion {
        $v=BankMatchingRuleVersion::where('sap_data_source_id',$source)->where('status','published')->orderByDesc('version')->first();if($v){$this->verify($v);}return $v;
    }
}
