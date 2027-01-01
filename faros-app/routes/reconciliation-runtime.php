<?php
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Queue;
Artisan::command('faros:v2:initialize-current {--company=}', function () {
    $company=$this->option('company');
    if(!ctype_digit((string)$company)||!$company){$this->error('Explicit company required.');return 1;}
    $company=(int)$company;\App\Models\Company::whereKey($company)->where('is_active',true)->firstOrFail();
    if(\App\Models\BankAllocation::whereIn('bank_transaction_id',\App\Models\BankTransaction::select('id')->where('company_id',$company)->where('environment', config('faros.data_partition')))->exists()){$this->error('Historical allocations require independent verified initialization.');return 1;}
    $accounts=\App\Models\BankAccount::where('company_id',$company)->where('environment', config('faros.data_partition'))->where('is_active',true)->pluck('id');
    $query=\App\Models\BankTransaction::where('company_id',$company)->where('environment', config('faros.data_partition'))->whereIn('bank_account_id',$accounts)->whereNotIn('id',\App\Models\BankMatchCurrent::select('bank_transaction_id'));
    if((clone $query)->count()>100000){$this->error('Initialization scope too large.');return 1;}$count=0;
    foreach($query->orderBy('id')->cursor() as $tx){
        \Illuminate\Support\Facades\DB::transaction(function()use($tx,&$count){$a=\App\Models\BankAccount::findOrFail($tx->bank_account_id);if($a->sap_data_source_id){$s=\App\Models\SapDataSource::whereKey($a->sap_data_source_id)->lockForUpdate()->firstOrFail();if($s->company_id!==$a->company_id||$s->environment!==$a->environment){throw new \DomainException('BANK_MATCH_NAMESPACE_OR_CUTOFF');}}\App\Models\BankAccount::whereKey($a->id)->lockForUpdate()->firstOrFail();if(!\App\Models\BankMatchCurrent::whereKey($tx->id)->exists()){app(\App\Services\Reconciliation\BankMatchingState::class)->save(null,$tx);$count++;}},3);
    }
    app(\App\Services\AuditTrailService::class)->append('bank','matching.legacy_initialization_completed','company',$company,companyId:$company,after:['reason_code'=>'TECHNICAL_INITIAL_STATE_ONLY_NO_FINANCIAL_APPROVAL','counts'=>['initialized'=>$count]]);
    $this->line(json_encode(['initialized'=>$count,'financial_cases_created'=>0,'financial_allocations_created'=>0]));return 0;
});
Artisan::command('faros:ui:warm', function () {
    $exit=Artisan::call('view:cache');if($exit!==0){return $exit;}
    foreach(glob(base_path('vendor/laravel/framework/src/Illuminate/Pagination/resources/views/*.blade.php')) as $view){foreach(array_unique([$view,realpath($view),dirname(realpath($view)).'/'.basename($view)]) as $variant){app('blade.compiler')->compile($variant);}}
    $this->info('Application and framework pagination Blade templates precompiled.');return 0;
});
Artisan::command('faros:reconciliation:recover-stale', function () {
    if(app(\App\Services\Reconciliation\ReconciliationRuntime::class)->worker()['running']){$this->info('Worker active; no recovery applied.');return 0;}
    \App\Models\BankMatchingRun::whereIn('status',['queued','running'])->where('updated_at','<',now('UTC')->subMinutes(15))->pluck('id')->each(fn($id)=>app(\App\Services\Reconciliation\SmartBankMatching::class)->failed($id,'BANK_MATCH_WORKER_STALE'));
    \App\Models\ReconciliationBatch::whereIn('status',['queued','running'])->where('updated_at','<',now('UTC')->subMinutes(15))->pluck('id')->each(fn($id)=>app(\App\Services\Reconciliation\ReconciliationBatches::class)->interrupted($id));
    $this->info('Stale runs marked failed/interrupted; reservations and completed item evidence retained.');return 0;
});
Artisan::command('faros:reconciliation:resume-batch {batch}', function () {
    $id=$this->argument('batch');$batch=\App\Models\ReconciliationBatch::findOrFail($id);app(\App\Services\Reconciliation\ReconciliationBatches::class)->verify($batch);
    if($batch->status!=='interrupted'){$this->error('Only an interrupted batch can be resumed.');return 1;}
    app(\App\Services\AuditTrailService::class)->append('reconciliation','recon.batch_resume_requested','reconciliation_batch',$id,$batch->actor_id,$batch->company_id,after:['checksum'=>$batch->content_hash,'reason_code'=>'OWNED_QUEUE_RECOVERY']);
    \App\Jobs\ProcessReconciliationBatch::dispatch($id)->onQueue('reconciliation_batches');$this->info('Pending items requeued; completed items are not replayed.');return 0;
});
Artisan::command('faros:reconciliation:health', function () {
    $state=['worker'=>app(\App\Services\Reconciliation\ReconciliationRuntime::class)->worker(),'matching_worker'=>app(\App\Services\Reconciliation\MatchingRuntime::class)->worker(),'matching_supervisor'=>app(\App\Services\ManagedWorkerSupervisor::class)->state('matching'),'enabled'=>(bool)config('v2.matching'),'batch_enabled'=>(bool)config('v2.batch_actions'),'connection'=>config('queue.default'),'retry_after'=>config('queue.connections.database.retry_after')];
    $this->line(json_encode($state));return $state['connection']==='database'&&$state['retry_after']>600?0:1;
});
Artisan::command('faros:reconciliation:work {--once} {--stop-when-empty} {--matching-only} {--display-only} {--dashboard-only} {--dashboard-summary-only} {--closing-only}', function () {
    if (config('queue.default') !== 'database' || config('queue.connections.database.retry_after') <= 600) {
        $this->error('Database queue with retry_after > 600 required.');

        return 1;
    }
    $summaryOnly = $this->option('dashboard-summary-only');
    $dashboardOnly = $summaryOnly || $this->option('dashboard-only');
    if($this->option('matching-only'))app()->instance(\App\Services\Reconciliation\ReconciliationRuntime::class,app(\App\Services\Reconciliation\MatchingRuntime::class));
    elseif($dashboardOnly)app()->instance(\App\Services\Reconciliation\ReconciliationRuntime::class,app(\App\Services\Reconciliation\DashboardRuntime::class));
    elseif($this->option('closing-only'))app()->instance(\App\Services\Reconciliation\ReconciliationRuntime::class,app(\App\Services\Reconciliation\ClosingRuntime::class));
    elseif($this->option('display-only'))app()->instance(\App\Services\Reconciliation\ReconciliationRuntime::class,app(\App\Services\Reconciliation\DisplayRuntime::class));
    if(app(\App\Services\Reconciliation\ReconciliationRuntime::class) instanceof \App\Services\Reconciliation\DisplayRuntime)app(\App\Services\Reconciliation\ReconciliationRuntime::class)->prepareCapacity();
    $path = app(\App\Services\Reconciliation\ReconciliationRuntime::class)->path();
    if (\App\Support\RuntimePause::paused($path)) { $this->info('Reconciliation paused from process controls.'); return 0; }
    $lock = fopen($path.'.lock', 'c+');
    if (! $lock || ! flock($lock, LOCK_EX | LOCK_NB)) {
        $this->info('Reconciliation worker already active.');

        return 0;
    }
    if (is_file($path.'.stop')) {
        unlink($path.'.stop');
    }
    $pulse = static function (int $busy = 0) use ($path) {
        file_put_contents($path.'.json', json_encode(['pid' => getmypid(), 'heartbeat' => time(), 'busy_until' => $busy ? time() + $busy : 0]), LOCK_EX);
    };
    app()->instance('faros.reconciliation.pulse',$pulse);
    Queue::looping(function () use ($pulse, $path) {
        $pulse();
        if (is_file($path.'.stop') || \App\Support\RuntimePause::paused($path)) {
            app('queue.worker')->shouldQuit = true;

            return false;
        }
    });
    Queue::before(fn () => $pulse(610));
    Queue::after(fn () => $pulse());
    Queue::exceptionOccurred(fn () => $pulse());
    try {
        $pulse();

        $queues = match (true) {
            $this->option('matching-only') => app(\App\Services\Reconciliation\MatchingRuntime::class)->queues(),
            $summaryOnly => app(\App\Services\Reconciliation\DashboardRuntime::class)->lightQueues(),
            $dashboardOnly => app(\App\Services\Reconciliation\DashboardRuntime::class)->queues(),
            $this->option('display-only') => [config('v2.display_queue', 'reconciliation_display')],
            default => ['bank_matching', 'reconciliation_batches'],
        };

        return Artisan::call('queue:work', ['connection' => 'database', '--queue' => implode(',', $queues), '--max-jobs'=>($this->option('matching-only')||$this->option('display-only')||$dashboardOnly)?1:0, '--memory' => $summaryOnly ? \App\Services\Reconciliation\DashboardRuntime::SUMMARY_MEMORY_MIB : 384, '--max-time'=>3600, '--sleep' => 2, '--tries' => 1, '--timeout' => 600,
            '--once' => (bool) $this->option('once'), '--stop-when-empty' => (bool) $this->option('stop-when-empty')], $this->output);
    } finally {
        app()->forgetInstance('faros.reconciliation.pulse');
        $pulse();
        flock($lock, LOCK_UN);
        fclose($lock);
    }
});

Artisan::command('faros:reconciliation:stop {--matching-only}', function () {
    $runtime = $this->option('matching-only') ? app(\App\Services\Reconciliation\MatchingRuntime::class) : app(\App\Services\Reconciliation\ReconciliationRuntime::class);
    file_put_contents($runtime->path().'.stop', 'stop', LOCK_EX);
    $this->info('Stop requested for this environment/database after the current job.');
});
