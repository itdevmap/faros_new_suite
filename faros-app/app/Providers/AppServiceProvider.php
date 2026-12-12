<?php

namespace App\Providers;

use App\Models\CashReport;
use App\Models\ManagementReport;
use App\Models\User;
use App\Services\AccessControl;
use App\Services\GlobalSourceContext;
use App\Services\Sap\SapLocalCurrency;
use App\Services\TestDatabaseGuard;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->scoped(SapLocalCurrency::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        foreach (GlobalSourceContext::MODELS as $name => $kind) {
            $model = 'App\\Models\\'.$name;
            $model::addGlobalScope('workspace_source', fn ($query) => app(GlobalSourceContext::class)->scope($query, $kind));
        }
        foreach ([ManagementReport::class, CashReport::class] as $model) {
            $model::creating(fn ($row) => app(GlobalSourceContext::class)->bindCapture($row));
            $model::retrieved(fn ($row) => app(GlobalSourceContext::class)->guardCapture($row));
        }
        Gate::define('faros', fn (User $user, string $permission, ?int $companyId = null) => app(AccessControl::class)->allows($user, $permission, $companyId));
        foreach ([\App\Models\SapSnapshot::class, \App\Models\ApprovedStatementSnapshot::class] as $publication) {
            $publication::created(function ($row) {
                if ($row->environment !== config('faros.data_partition') || ! config('v2.automatic_matching')) { return; }
                if ($row instanceof \App\Models\SapSnapshot && \App\Models\SapSyncRun::whereKey($row->sap_sync_run_id)
                    ->whereIn('coverage_mode', array_keys(\App\Services\Sap\SapSync::COA_DISCOVERY))->exists()) {
                    return;
                }
                $accountId = $row instanceof \App\Models\ApprovedStatementSnapshot ? $row->bank_account_id : null;
                $sourceId = $accountId ? \App\Models\BankAccount::find($accountId)?->sap_data_source_id : $row->sap_data_source_id;
                if ($sourceId) { \App\Jobs\ProcessBankAutomationPublication::dispatch((int) $sourceId, $accountId)->onQueue(config('v2.batch_queue', 'reconciliation_batches'))->afterCommit(); }
            });
        }
        if ($this->app->environment('testing')) {
            TestDatabaseGuard::assertSafe(
                $this->app->environment(),
                config('database.connections.'.config('database.default')),
                $this->app->configurationIsCached(),
            );
        } elseif (TestDatabaseGuard::isIsolatedDatabase(config('database.connections.'.config('database.default').'.database'))) {
            throw new \LogicException('An isolated FAROS test schema cannot be used by the operational runtime.');
        }
        if (config('faros.e2e_uat')) {
            app(\App\Services\Uat\UatRuntime::class)->boot();
        }
    }
}
