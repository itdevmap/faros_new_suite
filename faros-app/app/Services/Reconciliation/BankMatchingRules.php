<?php
namespace App\Services\Reconciliation;
use App\Models\{BankMatchingRuleVersion,SapDataSource,User};
use App\Services\{AccessControl,AuditTrailService};
use DomainException;
use Illuminate\Support\Facades\{DB,Validator};
use Illuminate\Support\Str;

class BankMatchingRules {
    public const DEFAULT_WEIGHTS=['amount'=>30,'reference'=>30,'relationship'=>20,'date'=>10,'business_partner'=>10];

    public function policy(?BankMatchingRuleVersion $rule = null): array
    {
        $definition = $rule?->definition ?? [];
        $general = array_replace(config('bank_matching.general_grouping'), $definition['grouping'] ?? []);

        return [
            'weights' => $definition['weights'] ?? self::DEFAULT_WEIGHTS,
            'date_tolerance_days' => $definition['date_tolerance_days'] ?? (int) config('bank_matching.date_tolerance_days'),
            'group_policy' => [
                'strategies' => array_replace(config('bank_matching.group_defaults'), $definition['group_strategies'] ?? []),
                'formats' => config('bank_matching.narrative_formats'),
                'ignored_party_tokens' => config('bank_matching.ignored_party_tokens'),
                'max_components' => (int) config('bank_matching.max_group_components'),
            ] + (config('bank_matching.group_engine') === 'general' ? ['general' => $general] : []),
        ];
    }

    public function legacyGroupPolicy(string $version): array
    {
        $group = $this->policy()['group_policy'];
        unset($group['general']);
        $group['strategies'] = [
            'sap_breakdown' => true,
            'bank_fee' => true,
            'affiliate_batch' => in_array($version, ['bank-group-v4', 'bank-group-v5'], true),
            'card_payment_fee' => $version === 'bank-group-v5',
            'reference_group_review' => true,
        ];
        $group['legacy_pairs_only'] = true;

        return $group;
    }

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
    public function draft(User $actor, int $sourceId, array $input): BankMatchingRuleVersion
    {
        $access = app(AccessControl::class);
        $access->authorize($actor, 'admin.roles');
        $rules = [];
        foreach (array_keys(self::DEFAULT_WEIGHTS) as $key) {
            $rules['weights.'.$key] = ['required', 'integer', 'between:0,100'];
        }
        $rules['date_tolerance_days'] = ['sometimes', 'required', 'integer', 'min:0', 'max:'.config('bank_matching.max_date_tolerance_days')];
        $rules['group_strategies'] = ['sometimes', 'array:'.implode(',', array_keys(config('bank_matching.group_strategies')))];
        $rules['group_strategies.*'] = ['required', 'boolean'];
        $rules['grouping'] = ['sometimes', 'array:one_to_many,many_to_one,many_to_many,auto_match_evidence,max_components,min_reference_length,date_tolerance_days'];
        foreach (array_keys(config('bank_matching.general_group_labels')) as $shape) {
            $rules['grouping.'.$shape] = ['sometimes', 'required', 'boolean'];
        }
        $rules['grouping.auto_match_evidence'] = ['sometimes', 'required', 'in:'.implode(',', array_keys(config('bank_matching.general_group_evidence_labels')))];
        $rules['grouping.max_components'] = ['sometimes', 'required', 'integer', 'between:2,'.config('bank_matching.max_group_components')];
        $rules['grouping.min_reference_length'] = ['sometimes', 'required', 'integer', 'between:3,64'];
        $rules['grouping.date_tolerance_days'] = ['sometimes', 'required', 'integer', 'between:0,'.config('bank_matching.max_date_tolerance_days')];
        $validated = Validator::make($input, $rules)->validate();
        $weights = array_map('intval', $validated['weights']);
        ksort($weights);
        if (array_sum($weights) !== 100 || min($weights['amount'], $weights['reference'], $weights['relationship']) < 1) {
            throw new DomainException('BANK_RULE_WEIGHTS');
        }

        return DB::transaction(function () use ($access, $actor, $sourceId, $weights, $validated) {
            $access->lockForMutation($actor, 'admin.roles');
            $source = SapDataSource::whereKey($sourceId)->where('is_active', true)->lockForUpdate()->firstOrFail();
            $active = $this->policy($this->current($sourceId));
            $groups = array_replace($active['group_policy']['strategies'], array_map(fn ($enabled) => (bool) $enabled, $validated['group_strategies'] ?? []));
            $identity = [
                'id' => (string) Str::uuid(),
                'sap_data_source_id' => $sourceId,
                'creator_id' => $actor->id,
                'version' => (int) BankMatchingRuleVersion::where('sap_data_source_id', $sourceId)->max('version') + 1,
            ];
            $definition = $identity + [
                'date_tolerance_days' => (int) ($validated['date_tolerance_days'] ?? $active['date_tolerance_days']),
                'auto_exact_only' => true,
                'weights' => $weights,
                'group_strategies' => $groups,
            ];
            if (isset($active['group_policy']['general'])) {
                $general = $active['group_policy']['general'];
                foreach ($validated['grouping'] ?? [] as $key => $value) {
                    $general[$key] = in_array($key, array_keys(config('bank_matching.general_group_labels')), true)
                        ? (bool) $value : ($key === 'auto_match_evidence' ? $value : (int) $value);
                }
                // Persist the complete effective profile, including bounded-search settings.
                $definition['grouping'] = $general;
                if ($general['date_tolerance_days'] > $definition['date_tolerance_days']) {
                    throw \Illuminate\Validation\ValidationException::withMessages(['grouping.date_tolerance_days' => 'Rentang tanggal grup tidak boleh melebihi rentang pencarian matching.']);
                }
            }
            $draft = BankMatchingRuleVersion::create($identity + [
                'definition' => $definition,
                'content_hash' => app(MatchingEvidence::class)->hash($definition),
                'status' => 'draft',
                'created_at' => now('UTC'),
            ]);
            app(AuditTrailService::class)->append('bank', 'matching.rule_drafted', 'bank_matching_rule', $draft->id, $actor->id, $source->company_id, after: [
                'checksum' => $draft->content_hash, 'version' => $draft->version, 'status' => 'draft',
            ]);

            return $draft;
        }, 3);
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
