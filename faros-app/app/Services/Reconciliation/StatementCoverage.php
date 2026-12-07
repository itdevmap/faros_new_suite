<?php

namespace App\Services\Reconciliation;

use App\Models\BankAccount;
use App\Models\BankStatement;
use App\Models\StatementExpectationRule;
use App\Models\User;
use App\Services\AccessControl;
use App\Services\AuditTrailService;
use Carbon\CarbonImmutable as C;
use DomainException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class StatementCoverage
{
    public function configure(User $actor, int $accountId, array $input): StatementExpectationRule
    {
        app(AccessControl::class)->authorize($actor, 'admin.companies');
        $d = Validator::make($input, ['frequency' => ['required', Rule::in(['daily', 'monthly'])], 'effective_from' => ['required', 'date_format:Y-m-d'], 'deadline_hour' => ['required', 'integer', 'between:0,23'], 'grace_days' => ['required', 'integer', 'between:0,31'], 'weekdays' => ['required', 'array', 'min:1', 'max:7'], 'weekdays.*' => ['integer', 'between:1,7', 'distinct'], 'excluded_dates' => ['sometimes', 'array', 'max:366'], 'excluded_dates.*' => ['date_format:Y-m-d', 'distinct']])->validate();
        $d['deadline_hour'] = (int) $d['deadline_hour'];
        $d['grace_days'] = (int) $d['grace_days'];
        $d['weekdays'] = array_map('intval', $d['weekdays']);
        sort($d['weekdays']);
        $d['excluded_dates'] ??= [];
        sort($d['excluded_dates']);
        return DB::transaction(function () use ($actor, $accountId, $d) {
            app(AccessControl::class)->lockForMutation($actor, 'admin.companies');
            $account = BankAccount::whereKey($accountId)->where('is_active', true)->lockForUpdate()->firstOrFail();
            $latest = StatementExpectationRule::where('bank_account_id', $accountId)->orderByDesc('version')->first();
            if ($latest && $d['effective_from'] < $latest->effective_from) { throw new DomainException('STATEMENT_EXPECTATION_EFFECTIVE_ORDER'); }
            $values = ['id' => (string) Str::uuid(), 'company_id' => $account->company_id, 'bank_account_id' => $account->id, 'sap_data_source_id' => $account->sap_data_source_id, 'environment' => $account->environment, 'actor_id' => $actor->id, 'version' => ($latest?->version ?? 0) + 1, 'effective_from' => $d['effective_from'], 'definition' => $d];
            $rule = StatementExpectationRule::create($values + ['content_hash' => app(MatchingEvidence::class)->hash($values), 'created_at' => now('UTC')]);
            app(AuditTrailService::class)->append('statements', 'statement.expectation_configured', 'statement_expectation_rule', $rule->id, $actor->id, $account->company_id, after: ['checksum' => $rule->content_hash, 'version' => $rule->version]);
            return $rule;
        }, 3);
    }

    public function verify(StatementExpectationRule $rule): void
    {
        $fields = ['id', 'company_id', 'bank_account_id', 'sap_data_source_id', 'environment', 'actor_id', 'version', 'effective_from', 'definition'];
        if (! hash_equals($rule->content_hash, app(MatchingEvidence::class)->hash($rule->only($fields)))) { throw new DomainException('STATEMENT_EXPECTATION_INTEGRITY'); }
        app(MatchingEvidence::class)->event('statement.expectation_configured', $rule->id, $rule->content_hash);
    }

    public function coverage(BankAccount $account, string $start, string $end, ?C $asOf = null): array
    {
        $asOf ??= C::now('Asia/Jakarta');
        if ($start > $end || C::parse($start)->diffInDays(C::parse($end)) > 366) { throw new DomainException('STATEMENT_COVERAGE_WINDOW'); }
        $windowStart = C::parse($start, 'Asia/Jakarta')->startOfMonth()->toDateString();
        $windowEnd = C::parse($end, 'Asia/Jakarta')->endOfMonth()->toDateString();
        $rules = StatementExpectationRule::where('bank_account_id', $account->id)->where('effective_from', '<=', $windowEnd)->orderBy('effective_from')->orderBy('version')->get();
        foreach ($rules as $rule) { $this->verify($rule); }
        if ($rules->isEmpty()) { return ['status' => 'NOT_CONFIGURED', 'expected' => null, 'received' => null, 'missing' => null, 'pending' => null, 'invalid' => null, 'coverage_complete' => false]; }
        $statements = BankStatement::where('bank_account_id', $account->id)->where('company_id', $account->company_id)->where('environment', $account->environment)->where('status', '!=', 'superseded')->where('period_start', '<=', $windowEnd)->where('period_end', '>=', $windowStart)->get(['id', 'period_start', 'period_end', 'evidence_status', 'status']);
        return $this->calculate($rules,$statements,$start,$end,$asOf,$windowStart,$windowEnd);
    }

    private function calculate($rules,$statements,string $start,string $end,C $asOf,string $windowStart,string $windowEnd):array
    {
        $obligations = [];
        $unknownDays = 0;
        for ($day = C::parse($windowStart, 'Asia/Jakarta'); $day->toDateString() <= $windowEnd; $day = $day->addDay()) {
            $date = $day->toDateString();
            $rule = $rules->last(fn ($r) => $r->effective_from <= $date);
            if (! $rule) { if ($date >= $start && $date <= $end) { $unknownDays++; } continue; }
            $d = $rule->definition;
            if ($d['frequency'] === 'daily' && ($date < $start || $date > $end)) { continue; }
            if (! in_array($day->dayOfWeekIso, $d['weekdays'], true) || in_array($date, $d['excluded_dates'], true)) { continue; }
            $key = $d['frequency'] === 'monthly' ? $day->format('Y-m') : $date;
            $deadline = ($d['frequency'] === 'monthly' ? $day->endOfMonth() : $day)->addDays($d['grace_days'])->setTime($d['deadline_hour'], 0);
            $obligations[$key] ??= ['days' => [], 'deadline' => $deadline];
            $obligations[$key]['days'][] = $date;
            if ($deadline->gt($obligations[$key]['deadline'])) { $obligations[$key]['deadline'] = $deadline; }
        }
        $received = $missing = $pending = $invalid = 0;
        foreach ($obligations as $item) {
            $allCovered = true;
            $anyInvalid = false;
            foreach ($item['days'] as $date) {
                $cover = $statements->filter(fn ($s) => $s->period_start <= $date && $s->period_end >= $date);
                if (! $cover->contains(fn ($s) => $s->evidence_status === 'validated_source')) { $allCovered = false; }
                if ($cover->contains(fn ($s) => $s->evidence_status !== 'validated_source')) { $anyInvalid = true; }
            }
            if ($allCovered) { $received++; }
            elseif ($anyInvalid) { $invalid++; }
            elseif ($asOf->gte($item['deadline'])) { $missing++; }
            else { $pending++; }
        }
        return ['status' => $unknownDays ? 'PARTIALLY_CONFIGURED' : ($invalid ? 'INVALID' : ($missing ? 'MISSING' : ($pending ? 'PENDING' : 'RECEIVED'))), 'expected' => count($obligations), 'received' => $received, 'missing' => $missing, 'pending' => $pending, 'invalid' => $invalid, 'coverage_complete' => $unknownDays === 0 && $missing === 0 && $invalid === 0 && $pending === 0, 'unconfigured_days' => $unknownDays, 'meaning' => 'Cakupan dokumen tervalidasi; approval dan matching terpisah. File harian/bulanan memenuhi union hari, bukan dihitung dua kali.'];
    }
    public function batch($accounts,string $start,string $end):array
    {
        if($start>$end||C::parse($start)->diffInDays(C::parse($end))>366){throw new DomainException('STATEMENT_COVERAGE_WINDOW');}
        $windowStart=C::parse($start,'Asia/Jakarta')->startOfMonth()->toDateString();$windowEnd=C::parse($end,'Asia/Jakarta')->endOfMonth()->toDateString();
        $rules=StatementExpectationRule::whereIn('bank_account_id',$accounts->pluck('id'))->where('effective_from','<=',$windowEnd)->orderBy('effective_from')->orderBy('version')->get();
        $events=\Illuminate\Support\Facades\DB::table('audit_events')->where('action','statement.expectation_configured')->whereIn('entity_id',$rules->pluck('id'))->get()->keyBy('entity_id');
        foreach($rules as $rule){
            $fields=['id','company_id','bank_account_id','sap_data_source_id','environment','actor_id','version','effective_from','definition'];$event=$events->get($rule->id);
            if(!$event||!hash_equals($rule->content_hash,app(MatchingEvidence::class)->hash($rule->only($fields)))||(json_decode($event->after_data,true)['checksum']??null)!==$rule->content_hash||!app(AuditTrailService::class)->authenticateRecord($event)){throw new DomainException('STATEMENT_EXPECTATION_INTEGRITY');}
        }
        $rules=$rules->groupBy('bank_account_id');
        $statements=BankStatement::whereIn('bank_account_id',$accounts->pluck('id'))->where('status','!=','superseded')->where('period_start','<=',$windowEnd)->where('period_end','>=',$windowStart)->get(['id','bank_account_id','company_id','environment','period_start','period_end','evidence_status','status'])->groupBy('bank_account_id');
        $out=[];$asOf=C::now('Asia/Jakarta');
        foreach($accounts as $account){
            $rs=$rules->get($account->id,collect());
            if($rs->isEmpty()){$out[$account->id]=['status'=>'NOT_CONFIGURED','expected'=>null,'received'=>null,'missing'=>null,'pending'=>null,'invalid'=>null,'coverage_complete'=>false];continue;}
            foreach($rs as $r){if($r->company_id!==$account->company_id||$r->environment!==$account->environment||$r->sap_data_source_id!==$account->sap_data_source_id){throw new DomainException('STATEMENT_EXPECTATION_INTEGRITY');}}
            $ss=$statements->get($account->id,collect())->filter(fn($statement)=>$statement->company_id===$account->company_id&&$statement->environment===$account->environment);
            $out[$account->id]=$this->calculate($rs,$ss,$start,$end,$asOf,$windowStart,$windowEnd);
        }
        return $out;
    }

}
