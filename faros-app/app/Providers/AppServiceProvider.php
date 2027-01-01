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
        $this->app->scoped(\App\Support\DisplayCodeDependencies::class);
        $this->app->scoped(\App\Services\AuditReadIndex::class);
        $this->app->scoped(\App\Services\Sap\CurrentSapDocuments::class);
        $this->app->scoped(\App\Services\Reconciliation\AnalysisResultRecords::class);
        $this->app->scoped(\App\Services\Reconciliation\BankCandidateRecords::class);
        $this->app->scoped(\App\Services\Reconciliation\BoundedEvidenceQuery::class);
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
            if (preg_match('/^\s*(ALTER|CREATE|DROP|RENAME|TRUNCATE)\b/i', $event->sql)
                && app()->resolved(\App\Services\AuditReadIndex::class)) {
                app(\App\Services\AuditReadIndex::class)->forget();
            }
            if (preg_match('/^\s*(ALTER|CREATE|DROP|RENAME|TRUNCATE)\b/i', $event->sql)
                && app()->resolved(\App\Services\Reconciliation\BoundedEvidenceQuery::class)) {
                app(\App\Services\Reconciliation\BoundedEvidenceQuery::class)->forgetSchema();
            }
            app(\App\Services\Reconciliation\BankDisplayReadScope::class)->query($event->sql);
            app(\App\Services\ManagedJobLease::class)->query((float)$event->time);
            if (app()->bound('faros.request.timing')) {
                $timing=app('faros.request.timing'); $timing->queries++; $timing->queryMs+=(float)$event->time;
                if ((float) $event->time > ($timing->slowQueryMs ?? 0)) {
                    $timing->slowQueryMs = (float) $event->time;
                    preg_match('/\b(?:from|into|update)\s+[`"]?([a-z_]+)/i', $event->sql, $queryTable);
                    $timing->slowQueryTable = $queryTable[1] ?? 'other';
                    $timing->slowQueryShape = hash('sha256', $event->sql);
                }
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
        // New SAP/statement evidence becomes available for the next explicit matching request.
        // Publication itself must not dispatch a matching run.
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
