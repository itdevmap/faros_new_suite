<?php

namespace App\Providers;

use App\Models\CashReport;
use App\Models\ManagementReport;
use App\Models\User;
use App\Services\AccessControl;
use App\Services\GlobalSourceContext;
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
        //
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
                if (! config('v2.automatic_approval')) { return; }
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
        }
    }
}
