<?php

namespace App\Services;

use App\Models\AuditEvent;
use App\Models\BankAccount;
use App\Models\BankStatement;
use App\Models\CashWorkflow;
use App\Models\Company;
use App\Models\CreditCardStatement;
use App\Models\Permission;
use App\Models\ReconciliationCase;
use App\Models\Role;
use App\Models\SapDataSource;
use App\Models\User;
use App\Services\Reconciliation\SnapshotEvidence;
use App\Support\Decimal as D;
use DomainException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/** Additional authority restrictions only. The owner's evidence/SoD/capacity guards always run. */
class ApprovalPolicy
{
    public const TYPES = ['statement', 'credit_card_statement', 'bank', 'ar', 'ap', 'ap_hold', 'budget', 'classification', 'funding', 'funding_realized', 'funding_cancel'];

    public function permission(string $type, string $stage): string
    {
        $base = match ($type) {
            'statement' => 'bank.statement', 'credit_card_statement' => 'credit_card.statement', 'bank' => 'bank.match','ar' => 'ar','ap','ap_hold' => 'ap',
            'funding','funding_realized','funding_cancel' => 'working_capital', 'budget','classification' => 'working_capital',
            default => throw new DomainException('APPROVAL_TYPE_INVALID'),
        };
        $action = match ($stage) {
            'reviewer' => 'review',
            'approver' => in_array($type, ['funding', 'funding_realized', 'funding_cancel'], true) ? 'funding.approve' : 'approve',
            'preparer' => match ($type) {
                'statement', 'credit_card_statement' => 'upload','bank' => 'create','ar','ap','ap_hold' => 'reconcile','budget' => 'plan','funding' => 'request_funding',default => 'classify'
            },
            default => throw new DomainException('APPROVAL_STAGE_INVALID'),
        };

        return $base.'.'.$action;
    }

    public function draft(User $actor, array $input): int
    {
        app(AccessControl::class)->authorize($actor, 'admin.roles');
        $d = Validator::make($input, [
            'workflow_id' => ['nullable', 'integer', 'min:1'], 'company_id' => ['required', 'integer', 'min:1'], 'code' => ['required', 'regex:/^[a-z][a-z0-9_]{2,63}$/D'],
            'transaction_type' => ['required', Rule::in(self::TYPES)], 'environment' => ['required', Rule::in(['Testing', 'Production'])], 'currency_code' => ['required', 'regex:/^[A-Z]{3}$/D'],
            'min_amount' => ['required', 'string', 'max:32'], 'max_amount' => ['nullable', 'string', 'max:32'],
            'preparer_role_id' => ['required', 'integer', 'min:1'], 'reviewer_role_id' => ['required', 'integer', 'min:1'], 'approver_role_id' => ['required', 'integer', 'min:1'],
        ])->validate();
        $d['min_amount'] = D::of($d['min_amount'], 'plain', false);
        $d['max_amount'] = empty($d['max_amount']) ? null : D::of($d['max_amount'], 'plain', false);
        if ($d['max_amount'] !== null && D::cmp($d['max_amount'], $d['min_amount']) <= 0) {
            throw new DomainException('APPROVAL_BOUNDS_INVALID');
        }

        return DB::transaction(function () use ($actor, $d) {
            app(AccessControl::class)->lockForMutation($actor, 'admin.roles');
            Company::whereKey($d['company_id'])->where('is_active', true)->lockForUpdate()->firstOrFail();
            $now = now('UTC');
            if (! empty($d['workflow_id'])) {
                $w = DB::table('approval_workflows')->where('id', $d['workflow_id'])->lockForUpdate()->firstOrFail();
                foreach (['company_id', 'code', 'transaction_type', 'environment', 'currency_code'] as $field) {
                    if ((string) $w->$field !== (string) $d[$field]) {
                        throw new DomainException('APPROVAL_SCOPE_IMMUTABLE');
                    }
                }
                $id = $w->id;
            } else {
                if (DB::table('approval_workflows')->where('company_id', $d['company_id'])->where('environment', $d['environment'])->where('code', $d['code'])->exists()) {
                    throw new DomainException('APPROVAL_CODE_EXISTS_USE_NEW_VERSION');
                }
                $id = DB::table('approval_workflows')->insertGetId(array_intersect_key($d, array_flip(['company_id', 'code', 'transaction_type', 'environment', 'currency_code'])) + ['creator_id' => $actor->id, 'is_active' => false, 'created_at' => $now, 'updated_at' => $now]);
            }
            $definition = array_intersect_key($d, array_flip(['company_id', 'transaction_type', 'environment', 'currency_code', 'min_amount', 'max_amount']));
            $definition['steps'] = [];
            foreach (['preparer', 'reviewer', 'approver'] as $stage) {
                $code = $this->permission($d['transaction_type'], $stage);
                $role = Role::whereKey($d[$stage.'_role_id'])->where('is_active', true)->lockForUpdate()->firstOrFail();
                $permission = Permission::where('code', $code)->where('is_global', false)->firstOrFail();
                if (! $role->permissions()->whereKey($permission->id)->exists()) {
                    throw new DomainException('APPROVAL_ROLE_PERMISSION_MISSING');
                }
                $definition['steps'][] = ['stage' => $stage, 'role_id' => $role->id, 'permission_id' => $permission->id, 'permission_code' => $code];
            }
            $version = (int) DB::table('approval_workflow_versions')->where('workflow_id', $id)->max('version') + 1;
            $hash = app(SnapshotEvidence::class)->hash($definition);
            $v = DB::table('approval_workflow_versions')->insertGetId(['workflow_id' => $id, 'creator_id' => $actor->id, 'version' => $version, 'min_amount' => $d['min_amount'], 'max_amount' => $d['max_amount'], 'status' => 'draft', 'definition' => json_encode($definition, JSON_THROW_ON_ERROR), 'content_hash' => $hash]);
            foreach ($definition['steps'] as $i => $step) {
                DB::table('approval_steps')->insert(['version_id' => $v, 'sequence' => $i + 1, 'stage' => $step['stage'], 'required_role_id' => $step['role_id'], 'permission_id' => $step['permission_id']]);
            }
            app(AuditTrailService::class)->append('security', 'approval.drafted', 'approval_version', $v, $actor->id, $d['company_id'], after: ['checksum' => $hash, 'version' => $version, 'status' => 'draft']);

            return $id;
        }, 3);
    }

    public function publish(User $actor, array $ids): void
    {
        app(AccessControl::class)->authorize($actor, 'admin.roles');
        if (count($ids) > 20) {
            throw new DomainException('APPROVAL_BATCH_LIMIT');
        }
        Validator::make(['ids' => $ids], ['ids' => ['required', 'array', 'min:1', 'max:20'], 'ids.*' => ['required', 'integer', 'min:1', 'distinct']])->validate();
        sort($ids);
        DB::transaction(function () use ($actor, $ids) {
            app(AccessControl::class)->lockForMutation($actor, 'admin.roles');
            $first = DB::table('approval_workflows')->where('id', $ids[0])->firstOrFail();
            Company::whereKey($first->company_id)->where('is_active', true)->lockForUpdate()->firstOrFail();
            $all = DB::table('approval_workflows')->where('company_id', $first->company_id)->where('environment', $first->environment)->where('currency_code', $first->currency_code)->where('transaction_type', $first->transaction_type)->orderBy('id')->lockForUpdate()->get();
            if (count(array_intersect($ids, $all->pluck('id')->all())) !== count($ids)) {
                throw new DomainException('APPROVAL_BATCH_SCOPE');
            }
            $current = [];
            $publish = [];
            foreach ($all as $w) {
                if (in_array($w->id, $ids)) {
                    $v = DB::table('approval_workflow_versions')->where('workflow_id', $w->id)->where('status', 'draft')->orderByDesc('version')->lockForUpdate()->first();
                    if (! $v || $v->creator_id === $actor->id) {
                        throw new DomainException('APPROVAL_INDEPENDENT_PUBLISHER_REQUIRED');
                    }
                    $this->definition($v, false);
                    $publish[$w->id] = $v;
                    $current[] = $v;
                } elseif ($w->is_active && $w->current_version_id) {
                    $current[] = DB::table('approval_workflow_versions')->where('id', $w->current_version_id)->firstOrFail();
                }
            }
            usort($current, fn ($a, $b) => D::cmp($a->min_amount, $b->min_amount));
            $next = '0.0000';
            foreach ($current as $v) {
                if ($next === null || D::cmp($v->min_amount, $next) !== 0) {
                    throw new DomainException('APPROVAL_THRESHOLD_GAP_OR_OVERLAP');
                }
                $next = $v->max_amount;
            }
            if ($next !== null) {
                throw new DomainException('APPROVAL_THRESHOLD_GAP_OR_OVERLAP');
            }
            foreach ($publish as $wid => $v) {
                $audit = app(AuditTrailService::class)->append('security', 'approval.published', 'approval_version', $v->id, $actor->id, $first->company_id, after: ['checksum' => $v->content_hash, 'version' => $v->version, 'status' => 'published']);
                DB::table('approval_workflow_versions')->where('id', $v->id)->update(['status' => 'published', 'publisher_id' => $actor->id, 'published_at' => now('UTC'), 'audit_event_id' => $audit]);
                DB::table('approval_workflows')->where('id', $wid)->update(['current_version_id' => $v->id, 'is_active' => true, 'updated_at' => now('UTC')]);
            }
        }, 3);
    }

    private function definition(object $v, bool $published = true, bool $checkRoles = true): array
    {
        $d = json_decode($v->definition, true, flags: JSON_THROW_ON_ERROR);
        $w = DB::table('approval_workflows')->where('id', $v->workflow_id)->firstOrFail();
        if (! hash_equals($v->content_hash, app(SnapshotEvidence::class)->hash($d))) {
            throw new DomainException('APPROVAL_VERSION_INTEGRITY');
        }
        foreach (['company_id', 'transaction_type', 'environment', 'currency_code'] as $key) {
            if ((string) $w->$key !== (string) $d[$key]) {
                throw new DomainException('APPROVAL_VERSION_SCOPE');
            }
        }
        if (D::cmp($d['min_amount'], $v->min_amount) !== 0 || ($d['max_amount'] === null) !== ($v->max_amount === null) || $d['max_amount'] !== null && D::cmp($d['max_amount'], $v->max_amount) !== 0) {
            throw new DomainException('APPROVAL_VERSION_BOUNDS');
        }
        $steps = DB::table('approval_steps')->where('version_id', $v->id)->orderBy('sequence')->get();
        if ($steps->count() !== 3 || count($d['steps']) !== 3) {
            throw new DomainException('APPROVAL_THREE_STAGES_REQUIRED');
        }
        foreach ($steps as $i => $step) {
            $expected = $d['steps'][$i];
            if ($step->sequence !== $i + 1 || $step->stage !== $expected['stage'] || $step->required_role_id !== $expected['role_id'] || $step->permission_id !== $expected['permission_id'] || $expected['permission_code'] !== $this->permission($d['transaction_type'], $expected['stage'])) {
                throw new DomainException('APPROVAL_STEP_INTEGRITY');
            }
        }
        if ($checkRoles) {
            foreach ($d['steps'] as $step) {
                if (! Role::whereKey($step['role_id'])->where('is_active', true)->exists() || ! DB::table('role_permissions')->where('role_id', $step['role_id'])->where('permission_id', $step['permission_id'])->exists() || ! Permission::whereKey($step['permission_id'])->where('code', $step['permission_code'])->where('is_global', false)->exists()) {
                    throw new DomainException('APPROVAL_ROLE_PERMISSION_MISSING');
                }
            }
        }
        if ($published) {
            $e = $v->audit_event_id ? AuditEvent::find($v->audit_event_id) : null;
            if ($v->status !== 'published' || ! $e || ! app(AuditTrailService::class)->authenticate($e->id) || $e->action !== 'approval.published' || $e->entity_id !== (string) $v->id || $e->actor_id !== $v->publisher_id || $e->company_id !== $w->company_id || ($e->after_data['checksum'] ?? null) !== $v->content_hash || $v->publisher_id === $v->creator_id) {
                throw new DomainException('APPROVAL_PUBLICATION_INTEGRITY');
            }
        }

        return $d;
    }

    private function context(Model $subject): array
    {
        if ($subject instanceof BankStatement) {
            $amount = D::sum(array_map(fn ($r) => D::add($r['debit'] ?? '0', $r['credit'] ?? '0'), $subject->normalized_rows ?? []));

            return ['field' => 'bank_statement_id', 'id' => $subject->id, 'type' => 'statement', 'companies' => [$subject->company_id], 'environment' => $subject->environment, 'currency_code' => $subject->currency_code, 'amount' => $amount, 'maker_id' => $subject->maker_id, 'hash' => null, 'created_action' => 'statement.submitted'];
        }
        if ($subject instanceof CreditCardStatement) {
            return [
                'field' => 'credit_card_statement_id', 'id' => $subject->id, 'type' => 'credit_card_statement',
                'companies' => [$subject->company_id], 'environment' => $subject->environment, 'currency_code' => $subject->currency_code,
                'amount' => $subject->statement_balance === null ? null : D::abs($subject->statement_balance),
                'maker_id' => $subject->maker_id, 'hash' => $subject->source_checksum, 'created_action' => 'card.submitted',
            ];
        }
        $p = $subject->payload;
        if ($subject instanceof CashWorkflow) {
            $data = $p['data'];
            $amount = $subject->kind === 'budget' ? D::add($data['budget_ar'], $data['budget_ap']) : ($data['amount'] ?? null);

            // Weekly workspace documents inherit existing budget/funding policy thresholds.
            $type = match ($subject->kind) { 'weekly_plan', 'cutoff_plan', 'loan_schedule' => 'budget', 'holding_leg' => 'funding', 'weekly_actual' => ($data['actual_type']==='funding'?'funding_realized':'classification'), default => $subject->kind };
            return ['field' => 'cash_workflow_id', 'id' => $subject->id, 'type' => $type, 'companies' => $data['company_ids'], 'environment' => $subject->environment, 'currency_code' => $subject->currency_code, 'amount' => $amount, 'maker_id' => $subject->maker_id, 'hash' => $subject->content_hash, 'created_action' => 'cash.created'];
        }
        if (! $subject instanceof ReconciliationCase) {
            throw new DomainException('APPROVAL_SUBJECT_INVALID');
        }
        $amount = match ($subject->module) {
            'ar','ap' => $p['summary']['document_total'] ?? null,'ap_hold' => $p['amount'] ?? null,default => ($p['kind'] ?? '') === 'transfer' ? ($p['legs'][0]['amount'] ?? null) : D::sum(array_column($p['allocations'] ?? [], 'amount'))
        };

        return ['field' => 'reconciliation_case_id', 'id' => $subject->id, 'type' => $subject->module, 'companies' => $p['company_ids'] ?? [$subject->company_id], 'environment' => $subject->environment, 'currency_code' => $subject->currency_code, 'amount' => $amount, 'maker_id' => $subject->maker_id, 'hash' => $subject->content_hash, 'created_action' => 'recon.created'];
    }

    private function namespaceFor(Model $subject): array
    {
        if ($subject instanceof CreditCardStatement) {
            return ['company_id' => $subject->company_id, 'source_id' => $subject->sap_data_source_id,
                'environment' => $subject->environment, 'company_db' => $subject->company_db,
                'credit_card_account_id' => $subject->credit_card_account_id, 'cutoff' => $subject->period_end];
        }
        if ($subject instanceof BankStatement) {
            $account = BankAccount::findOrFail($subject->bank_account_id);
            $source = $account->sap_data_source_id === null ? null : SapDataSource::findOrFail($account->sap_data_source_id);

            return ['company_id' => $subject->company_id, 'source_id' => $account->sap_data_source_id, 'environment' => $subject->environment, 'company_db' => $source?->company_db, 'bank_account_id' => $account->id, 'cutoff' => $subject->period_end];
        }

        return ['company_id' => $subject->company_id, 'source_id' => $subject->sap_data_source_id, 'environment' => $subject->environment, 'company_db' => $subject->company_db, 'bank_account_id' => $subject->bank_account_id, 'cutoff' => $subject->cutoff];
    }

    public function bind(Model $subject, User $actor): void
    {
        if (DB::transactionLevel() < 1) {
            throw new \LogicException('Policy binding requires owning transaction.');
        }
        $c = $this->context($subject);
        $c['namespace'] = $this->namespaceFor($subject);
        $companies = $c['companies'];
        sort($companies);
        foreach ($companies as $company) {
            Company::whereKey($company)->lockForUpdate()->firstOrFail();
            if (DB::table('approval_policy_bindings')->where($c['field'], $c['id'])->where('company_id', $company)->exists()) {
                continue;
            }
            $policies = DB::table('approval_workflows')->where('company_id', $company)->where('transaction_type', $c['type'])->where('environment', $c['environment'])->where('currency_code', $c['currency_code'])->where('is_active', true)->orderBy('id')->lockForUpdate()->get();
            if ($policies->isEmpty()) {
                continue;
            }
            if ($c['amount'] === null) {
                throw new DomainException('APPROVAL_AUTHORITY_AMOUNT_UNKNOWN');
            }
            $selected = null;
            foreach ($policies as $w) {
                $v = DB::table('approval_workflow_versions')->where('id', $w->current_version_id)->where('workflow_id', $w->id)->firstOrFail();
                $d = $this->definition($v);
                if (D::cmp($c['amount'], $d['min_amount']) >= 0 && ($d['max_amount'] === null || D::cmp($c['amount'], $d['max_amount']) < 0)) {
                    if ($selected) {
                        throw new DomainException('APPROVAL_AUTHORITY_AMBIGUOUS');
                    }$selected = $v;
                }
            }
            if (! $selected) {
                throw new DomainException('APPROVAL_AUTHORITY_UNCOVERED');
            }
            $definition = $c + ['company_id' => $company, 'version_id' => $selected->id, 'version_hash' => $selected->content_hash];
            $id = (string) Str::uuid();
            $hash = app(SnapshotEvidence::class)->hash($definition);
            $event = app(AuditTrailService::class)->append('security', 'approval.bound', 'approval_binding', $id, $actor->id, $company, after: ['checksum' => $hash, 'version' => $selected->id, 'entity_ids' => [$subject->id]]);
            DB::table('approval_policy_bindings')->insert(['id' => $id, 'version_id' => $selected->id, 'company_id' => $company, $c['field'] => $c['id'], 'definition' => json_encode($definition, JSON_THROW_ON_ERROR), 'content_hash' => $hash, 'bound_at' => now('UTC'), 'audit_event_id' => $event]);
        }
        $this->enforce($subject, $actor, 'preparer');
    }

    public function enforce(Model $subject, User $actor, string $stage): void
    {
        $c = $this->context($subject);
        $c['namespace'] = $this->namespaceFor($subject);
        foreach ($c['companies'] as $company) {
            $binding = DB::table('approval_policy_bindings')->where($c['field'], $c['id'])->where('company_id', $company)->first();
            if (! $binding) {
                $published = DB::table('approval_workflow_versions as v')->join('approval_workflows as w', 'w.id', '=', 'v.workflow_id')->where('w.company_id', $company)->where('w.transaction_type', $c['type'])->where('w.environment', $c['environment'])->where('w.currency_code', $c['currency_code'])->where('v.status', 'published')->select('v.*')->get();
                if ($published->isEmpty()) {
                    continue;
                }
                foreach ($published as $publishedVersion) {
                    $this->definition($publishedVersion, true, false);
                }
                $first = AuditEvent::whereIn('id', $published->pluck('audit_event_id'))->orderBy('sequence')->firstOrFail();
                $created = AuditEvent::where('entity_id', $subject->id)->where('action', $c['created_action'])->orderBy('sequence')->first();
                if ($created && app(AuditTrailService::class)->authenticate($created->id) && $created->sequence < $first->sequence) {
                    continue;
                }
                throw new DomainException('APPROVAL_BINDING_MISSING');
            }
            $d = json_decode($binding->definition, true, flags: JSON_THROW_ON_ERROR);
            $v = DB::table('approval_workflow_versions')->where('id', $binding->version_id)->firstOrFail();
            $policy = $this->definition($v);
            $audit = AuditEvent::find($binding->audit_event_id);
            if (! hash_equals($binding->content_hash, app(SnapshotEvidence::class)->hash($d)) || ! $audit || ! app(AuditTrailService::class)->authenticate($audit->id) || $audit->action !== 'approval.bound' || $audit->entity_id !== $binding->id || ($audit->after_data['checksum'] ?? null) !== $binding->content_hash || $d['company_id'] !== $company || $d['id'] !== $subject->id || $d['field'] !== $c['field'] || $d['version_id'] !== $v->id || $d['version_hash'] !== $v->content_hash) {
                throw new DomainException('APPROVAL_BINDING_INTEGRITY');
            }
            foreach (['type', 'environment', 'currency_code', 'maker_id', 'hash', 'namespace'] as $key) {
                if ($d[$key] !== $c[$key]) {
                    throw new DomainException('APPROVAL_BOUND_SCOPE_CHANGED');
                }
            }
            if ($c['amount'] === null || D::cmp($c['amount'], $policy['min_amount']) < 0 || $policy['max_amount'] !== null && D::cmp($c['amount'], $policy['max_amount']) >= 0) {
                throw new DomainException('APPROVAL_AUTHORITY_UNCOVERED');
            }
            $step = collect($policy['steps'])->firstWhere('stage', $stage);
            if (! $step || ! $actor->roles()->where('roles.id', $step['role_id'])->where('roles.is_active', true)->exists()) {
                throw new DomainException('APPROVAL_REQUIRED_ROLE_MISSING');
            }
            app(AccessControl::class)->lockForMutation($actor, $step['permission_code'], $company);
        }
    }
}
