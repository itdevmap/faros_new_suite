<?php

namespace App\Providers;

use App\Models\CashReport;
use App\Models\ManagementReport;
use App\Models\User;
use App\Services\AccessControl;
use App\Services\GlobalSourceContext;
use App\Services\TestDatabaseGuard;
use Illuminate\Foundation\Console\ServeCommand;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        if (PHP_OS_FAMILY === 'Windows' && $this->app->runningInConsole()) {
            // Reloadable artisan serve filters the child environment. Symfony's
            // Windows process pipes need the user's writable temporary directory.
            ServeCommand::$passthroughVariables = array_values(array_unique([
                ...ServeCommand::$passthroughVariables,
                'TEMP',
                'TMP',
            ]));
        }

        $this->app->scoped(\App\Services\EvidencePayloadStore::class);
        $this->app->scoped(\App\Services\Reconciliation\ArMatchedReviewEvidence::class);
        $this->app->scoped(\App\Services\Reconciliation\BankDisplayReadScope::class);
        $this->app->bind(\App\Services\Reconciliation\BankGlOpeningEvidence::class,fn()=>app(\App\Services\Reconciliation\BankDisplayReadScope::class)->remember('opening-proof-reader',fn()=>new \App\Services\Reconciliation\BankGlOpeningEvidence));
        $this->app->singleton(\App\Services\ManagedJobLease::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        \App\Models\SapSyncRun::observe(\App\Services\Closing\ClosingBackfillContinuation::class);
        // Fence a lost queue owner before a business query can execute, including
        // a handler's catch/failure path. Reservation renewal uses independent PDO.
        \Illuminate\Support\Facades\DB::connection()->beforeExecuting(fn()=>app(\App\Services\ManagedJobLease::class)->pulse());
        \Illuminate\Support\Facades\DB::listen(function ($event) {
            app(\App\Services\Reconciliation\BankDisplayReadScope::class)->query($event->sql);
            app(\App\Services\ManagedJobLease::class)->query((float)$event->time);
            if (app()->bound('faros.request.timing')) {
                $timing=app('faros.request.timing'); $timing->queries++; $timing->queryMs+=(float)$event->time;
            }
        });
        foreach([\Illuminate\Database\Events\TransactionRolledBack::class] as $transactionEvent){
            \Illuminate\Support\Facades\Event::listen($transactionEvent,fn()=>app(\App\Services\Reconciliation\BankDisplayReadScope::class)->invalidate());
        }
        \Illuminate\Support\Facades\Queue::createPayloadUsing(function () {
            $request=request(); $context=$request->attributes->get('faros.context',[]);
            return ['faros_telemetry'=>['request_id'=>$request->attributes->get('request_id'),'company_id'=>$context['company_id']??null,'source_id'=>$context['source_id']??null,'environment'=>$context['environment']??null]];
        });
        \Illuminate\Support\Facades\Queue::before(fn($event)=>app(\App\Services\ManagedJobLease::class)->begin($event->job));
        \Illuminate\Support\Facades\Queue::after(fn()=>app(\App\Services\ManagedJobLease::class)->finish());
        \Illuminate\Support\Facades\Queue::exceptionOccurred(fn()=>app(\App\Services\ManagedJobLease::class)->finish(true));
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
                if ($row instanceof \App\Models\SapSnapshot && \Illuminate\Support\Facades\DB::table('sap_sync_runs')->where('id', $row->sap_sync_run_id)->whereIn('id', \App\Services\Sap\SapPublicationPurpose::closingRunIds())->exists()) { return; }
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
