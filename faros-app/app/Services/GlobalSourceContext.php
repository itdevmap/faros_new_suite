<?php

namespace App\Services;

use App\Models\Company;
use App\Models\SapDataSource;
use App\Models\User;
use App\Services\Reconciliation\SnapshotEvidence;
use DomainException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class GlobalSourceContext
{
    public const KEY = 'faros.global_source';

    public const MODELS = [
        'ArAnalysisRun'=>'direct','ArAllocationClaim'=>'direct','ArExceptionTask'=>'direct',
        'ApAnalysisRun'=>'direct','ApAllocationClaim'=>'direct','ApExceptionTask'=>'direct',
        'SapDataSource' => 'source',
        'SapMetadataContract' => 'direct',
        'BankMatchingRun' => 'direct', 'BankMatchResult' => 'direct', 'BankMatchCurrent' => 'direct', 'BankAllocationReservation' => 'direct',
        'ReconciliationTask' => 'direct', 'StatementExpectationRule' => 'direct',
        'BankAccount' => 'direct', 'SapSnapshot' => 'direct', 'SapSyncRun' => 'direct',
        'ReconciliationCase' => 'direct', 'ReconciliationSnapshot' => 'direct',
        'CashWorkflow' => 'direct', 'CashSnapshot' => 'direct', 'ArSettlement' => 'direct', 'ApSettlement' => 'direct',
        'StatementImport' => 'account', 'BankStatement' => 'account', 'BankTransaction' => 'account',
        'StatementImportRow' => 'direct', 'ReconciliationBatch' => 'direct',
        'ApprovedStatementSnapshot' => 'account', 'MailboxConnection' => 'account',
        'MailFetchRun' => 'mail',
        'ManagementReport' => 'member_company_ids', 'CashReport' => 'company_ids',
    ];

    public function companyIds(User $user): array
    {
        $access = app(AccessControl::class);
        if ($access->allows($user, 'admin.companies') || $access->allows($user, 'sap.connection.manage')) {
            return Company::where('is_active', true)->pluck('id')->map(fn ($id) => (int) $id)->all();
        }
        $codes = $access->permissionCodes($user);
        $eligible = array_filter($codes, fn ($code) => preg_match('/^(bank\.|ar\.|ap\.|working_capital\.|reports\.|closing\.|sap\.)/', $code) && (str_ends_with($code, '.view') || str_starts_with($code, 'sap.sync')));
        if (! $eligible) {
            return [];
        }

        return DB::table('user_company_access')->join('companies', 'companies.id', '=', 'user_company_access.company_id')->where('user_id', $user->id)->where('can_view', true)->where('companies.is_active', true)->pluck('company_id')->map(fn ($id) => (int) $id)->all();
    }

    public function options(User $user): array
    {
        $ids = $this->companyIds($user);
        $companies = Company::whereIn('id', $ids)->orderBy('company_code')->get(['id', 'company_code']);
        $sources = SapDataSource::withoutGlobalScope('workspace_source')->whereIn('company_id', $ids)->where('is_active', true)->whereIn('environment', app(\App\Services\Sap\SapPolicy::class)->environments())->orderBy('id')->get(['id', 'company_id', 'company_db', 'environment', 'version', 'last_test_at']);

        return compact('companies', 'sources');
    }

    public function select(User $user, string $choice, ?int $company): array
    {
        $context = ['actor_id' => $user->id, 'revision' => (string) Str::uuid(), 'mode' => 'operational', 'company_id' => $company, 'source_id' => null, 'environment' => app()->environment('production') ? 'Production' : 'Testing'];
        if ($choice === 'preview') {
            if (! app()->environment(['local', 'testing'])) {
                throw new DomainException('CONTEXT_PREVIEW_DISABLED');
            }

            return array_replace($context, ['mode' => 'preview', 'company_id' => null]);
        }
        $ids = $this->companyIds($user);
        if (! $ids || $company !== null && ! in_array($company, $ids, true)) {
            throw new DomainException('CONTEXT_NOT_ALLOWED');
        }
        if (preg_match('/^faros:(Testing|Production)$/D', $choice, $match)) {
            $context['environment'] = $match[1];

            return $context;
        }
        if (! preg_match('/^sap:([1-9][0-9]*)$/D', $choice, $match)) {
            throw new DomainException('CONTEXT_NOT_ALLOWED');
        }
        $source = SapDataSource::whereKey($match[1])->whereIn('company_id', $ids)->where('is_active', true)->whereIn('environment', app(\App\Services\Sap\SapPolicy::class)->environments())->first();
        if (! $source || $company !== null && $source->company_id !== $company) {
            throw new DomainException('CONTEXT_NOT_ALLOWED');
        }

        return array_replace($context, ['company_id' => (int) $source->company_id, 'source_id' => (int) $source->id, 'source_version' => $source->version, 'environment' => $source->environment]);
    }

    public function resolve(Request $request): ?array
    {
        $stored = $request->session()->get(self::KEY);
        if (! is_array($stored)) {
            return null;
        }
        if (($stored['actor_id'] ?? null) !== $request->user()->id) {
            throw new DomainException('CONTEXT_STALE');
        }
        $choice = $stored['mode'] === 'preview' ? 'preview' : (! empty($stored['source_id']) ? 'sap:'.$stored['source_id'] : 'faros:'.$stored['environment']);
        $fresh = $this->select($request->user(), $choice, $stored['company_id']);
        if (($stored['source_version'] ?? null) !== ($fresh['source_version'] ?? null)) {
            throw new DomainException('CONTEXT_STALE');
        }

        return $stored;
    }

    public function current(): ?array
    {
        return request()->attributes->get('faros.context');
    }

    public function scope(Builder $query, string $kind): void
    {
        $context = $this->current();
        if (! $context || $context['mode'] !== 'operational' || ! request()->attributes->get('faros.scope_financial')) {
            return;
        }
        $table = $query->getModel()->getTable();
        $query->where($table.'.environment', $context['environment']);
        if (in_array($kind, ['member_company_ids', 'company_ids'], true)) {
            if ($context['company_id']) {
                $query->whereRaw('JSON_CONTAINS(?, '.$table.'.'.$kind.')', [json_encode([$context['company_id']])]);
            }

            return;
        }
        if ($context['company_id']) {
            $query->where($table.'.company_id', $context['company_id']);
        }
        if ($context['source_id']) {
            if ($kind === 'source') {
                $query->where($table.'.id', $context['source_id']);
            } elseif ($kind === 'direct') {
                $query->where($table.'.sap_data_source_id', $context['source_id']);
            } elseif ($kind === 'mail') {
                $query->whereIn($table.'.mailbox_connection_id', DB::table('mailbox_connections')->select('mailbox_connections.id')->join('bank_accounts', 'bank_accounts.id', '=', 'mailbox_connections.bank_account_id')->where('bank_accounts.sap_data_source_id', $context['source_id'])->where('bank_accounts.company_id', $context['company_id'])->where('bank_accounts.environment', $context['environment']));
            } else {
                $query->whereIn($table.'.bank_account_id', DB::table('bank_accounts')->select('id')->where('sap_data_source_id', $context['source_id'])->where('environment', $context['environment'])->where('company_id', $context['company_id']));
            }
        }
    }

    public function bindCapture(Model $model): void
    {
        $context = $this->current();
        if (! $context || $context['mode'] !== 'operational' || ! request()->attributes->get('faros.scope_financial')) {
            return;
        }
        $payload = $model->payload;
        $payload['global_source_context'] = array_intersect_key($context, array_flip(['mode', 'company_id', 'source_id', 'environment', 'source_version']));
        $model->payload = $payload;
        $model->content_hash = app(SnapshotEvidence::class)->hash($payload);
    }

    public function guardCapture(Model $model): void
    {
        $context = $this->current();
        if (! $context || ! request()->attributes->get('faros.scope_financial') || ! $context['source_id'] || ! array_key_exists('payload', $model->getAttributes())) {
            return;
        }
        $payload = $model->payload;
        $source = $payload['global_source_context']['source_id'] ?? $payload['parameters']['source_id'] ?? null;
        abort_unless((int) $source === $context['source_id'], 404, 'Capture berasal dari sumber lain atau belum memiliki identitas sumber. Pilih semua sumber untuk meninjau arsip.');
    }
}
