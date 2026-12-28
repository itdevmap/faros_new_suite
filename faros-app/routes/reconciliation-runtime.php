<?php
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Queue;
Artisan::command('faros:v2:initialize-current {--company=}', function () {
    $company=$this->option('company');
    if(!app()->environment(['local','testing'])||!ctype_digit((string)$company)||!$company){$this->error('Explicit local/Testing company required.');return 1;}
    $company=(int)$company;\App\Models\Company::whereKey($company)->where('is_active',true)->firstOrFail();
    if(\App\Models\BankAllocation::whereIn('bank_transaction_id',\App\Models\BankTransaction::select('id')->where('company_id',$company)->where('environment','Testing'))->exists()){$this->error('Historical allocations require independent verified initialization.');return 1;}
    $accounts=\App\Models\BankAccount::where('company_id',$company)->where('environment','Testing')->where('is_active',true)->pluck('id');
    $query=\App\Models\BankTransaction::where('company_id',$company)->where('environment','Testing')->whereIn('bank_account_id',$accounts)->whereNotIn('id',\App\Models\BankMatchCurrent::select('bank_transaction_id'));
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
    if(!app()->environment(['local','testing'])){$this->error('Pilot local/Testing only.');return 1;}
    $id=$this->argument('batch');$batch=\App\Models\ReconciliationBatch::findOrFail($id);app(\App\Services\Reconciliation\ReconciliationBatches::class)->verify($batch);
    if($batch->status!=='interrupted'){$this->error('Only an interrupted batch can be resumed.');return 1;}
    app(\App\Services\AuditTrailService::class)->append('reconciliation','recon.batch_resume_requested','reconciliation_batch',$id,$batch->actor_id,$batch->company_id,after:['checksum'=>$batch->content_hash,'reason_code'=>'OWNED_QUEUE_RECOVERY']);
    \App\Jobs\ProcessReconciliationBatch::dispatch($id)->onQueue('reconciliation_batches');$this->info('Pending items requeued; completed items are not replayed.');return 0;
});
Artisan::command('faros:reconciliation:health', function () {
    $state=['worker'=>app(\App\Services\Reconciliation\ReconciliationRuntime::class)->worker(),'enabled'=>(bool)config('v2.matching'),'batch_enabled'=>(bool)config('v2.batch_actions'),'connection'=>config('queue.default'),'retry_after'=>config('queue.connections.database.retry_after')];
    $this->line(json_encode($state));return $state['connection']==='database'&&$state['retry_after']>600?0:1;
});
Artisan::command('faros:reconciliation:work {--once} {--stop-when-empty} {--display-only} {--dashboard-only} {--closing-only}', function () {
    if (config('queue.default') !== 'database' || config('queue.connections.database.retry_after') <= 600) {
        $this->error('Database queue with retry_after > 600 required.');

        return 1;
    }
    if($this->option('closing-only'))app()->instance(\App\Services\Reconciliation\ReconciliationRuntime::class,app(\App\Services\Reconciliation\ClosingRuntime::class));
    elseif($this->option('dashboard-only'))app()->instance(\App\Services\Reconciliation\ReconciliationRuntime::class,app(\App\Services\Reconciliation\DashboardRuntime::class));
    elseif($this->option('display-only'))app()->instance(\App\Services\Reconciliation\ReconciliationRuntime::class,app(\App\Services\Reconciliation\DisplayRuntime::class));
    if(app(\App\Services\Reconciliation\ReconciliationRuntime::class) instanceof \App\Services\Reconciliation\DisplayRuntime)app(\App\Services\Reconciliation\ReconciliationRuntime::class)->prepareCapacity();
    $path = app(\App\Services\Reconciliation\ReconciliationRuntime::class)->path();
    $lock = fopen($path.'.lock', 'c+');
    if (! $lock || ! flock($lock, LOCK_EX | LOCK_NB)) {
        $this->info('Reconciliation worker already active.');

        return 0;
    }
    if(\App\Support\RuntimePause::paused($path)){flock($lock,LOCK_UN);fclose($lock);return 0;}
    if (is_file($path.'.stop')) {
        unlink($path.'.stop');
    }
    $pulse = static function (int $busy = 0) use ($path) {
        file_put_contents($path.'.json', json_encode(['pid' => getmypid(), 'heartbeat' => time(), 'busy_until' => $busy ? time() + $busy : 0]), LOCK_EX);
    };
    app()->instance('faros.reconciliation.pulse',$pulse);
    Queue::looping(function () use ($pulse, $path) {
        $pulse();
        if (\App\Support\RuntimePause::paused($path) || is_file($path.'.stop')) {
            app('queue.worker')->shouldQuit = true;

            return false;
        }
    });
    Queue::before(fn () => $pulse(610));
    Queue::after(fn () => $pulse());
    Queue::exceptionOccurred(fn () => $pulse());
    try {
        $pulse();

        return Artisan::call('queue:work', ['connection' => 'database', '--queue' => $this->option('closing-only')?config('closing.queue','closing_display'):($this->option('dashboard-only')?config('v2.dashboard_queue','reconciliation_dashboard'):($this->option('display-only')?implode(',',array_unique([config('closing.queue','closing_display'),config('v2.display_queue','reconciliation_display')])):'bank_matching,reconciliation_batches')), '--max-jobs'=>($this->option('display-only')||$this->option('dashboard-only'))?1:0, '--memory' => 384, '--max-time'=>3600, '--sleep' => $this->option('closing-only')?1:2, '--tries' => 1, '--timeout' => $this->option('closing-only')?0:600,
            '--once' => (bool) $this->option('once'), '--stop-when-empty' => (bool) $this->option('stop-when-empty')], $this->output);
    } finally {
        app()->forgetInstance('faros.reconciliation.pulse');
        $pulse();
        flock($lock, LOCK_UN);
        fclose($lock);
    }
});

Artisan::command('faros:reconciliation:stop', function () {
    file_put_contents(app(\App\Services\Reconciliation\ReconciliationRuntime::class)->path().'.stop', 'stop', LOCK_EX);
    $this->info('Stop requested for this environment/database after the current job.');
});
