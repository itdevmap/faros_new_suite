<?php
use Illuminate\Support\Facades\{Artisan,DB,Queue};
use App\Services\Sap\SapRuntime;

Artisan::command('faros:sap:health',function(){
    $ready=config('queue.default')==='database'&&config('queue.connections.database.retry_after')>600;
    $this->line(json_encode(['worker'=>app(SapRuntime::class)->worker(),'connection'=>config('queue.default'),'retry_after'=>config('queue.connections.database.retry_after')]));return $ready?0:1;
});
Artisan::command('faros:sap:stop',function(){file_put_contents(app(SapRuntime::class)->path().'.stop','stop',LOCK_EX);$this->info('SAP worker stops after its current job; source evidence retained.');});
Artisan::command('faros:sap:archive-snapshots {partition} {--restore-batch=}', function () {
    $partition = (string) $this->argument('partition');
    $restore = $this->option('restore-batch');
    if ($partition !== config('faros.data_partition') || ($restore !== null && ! \Illuminate\Support\Str::isUuid($restore))) {
        $this->error('Specify the active SAP partition and, for restoration, its archive batch UUID.');

        return 1;
    }

    $batch = $restore ?? (string) \Illuminate\Support\Str::uuid();
    try {
        $count = DB::transaction(function () use ($partition, $restore, $batch): int {
            \App\Models\SapDataSource::where('environment', $partition)->orderBy('id')->lockForUpdate()->get(['id']);
            if (\App\Models\SapSyncRun::where('environment', $partition)->whereIn('status', ['queued', 'running'])->lockForUpdate()->first(['id'])) {
                throw new \DomainException('SAP_ACTIVE_SYNC');
            }

            $snapshots = \App\Models\SapSnapshot::where('environment', $partition);
            $audit = app(\App\Services\AuditTrailService::class);
            if ($restore !== null) {
                $archived = \App\Models\AuditEvent::where('action', 'sync.snapshot_archived')
                    ->where('after_data->entity_ids->archive_batch', $batch)->get();
                foreach ($archived as $event) {
                    if (! $audit->authenticate($event->id)) {
                        throw new \DomainException('SAP_ARCHIVE_PROOF');
                    }
                }
                $snapshots->withoutGlobalScope(\App\Models\SapSnapshot::ACTIVE_PUBLICATION)->whereKey($archived->pluck('entity_id')->all());
            }

            $count = 0;
            foreach ($snapshots->orderBy('id')->get() as $snapshot) {
                if ($restore !== null) {
                    $last = \App\Models\AuditEvent::where('entity_id', $snapshot->id)
                        ->whereIn('action', ['sync.snapshot_archived', 'sync.snapshot_restored'])->latest('sequence')->first();
                    if ($last?->action !== 'sync.snapshot_archived' || ($last->after_data['entity_ids']['archive_batch'] ?? null) !== $batch) {
                        continue;
                    }
                }
                $audit->append('sap', $restore === null ? 'sync.snapshot_archived' : 'sync.snapshot_restored', 'sap_snapshot',
                    $snapshot->id, companyId: $snapshot->company_id, after: [
                        'environment' => $partition,
                        'source_id' => $snapshot->sap_data_source_id,
                        'checksum' => $snapshot->content_hash,
                        'entity_ids' => ['archive_batch' => $batch],
                    ]);
                $count++;
            }

            return $count;
        }, 3);
    } catch (\DomainException $error) {
        $this->error($error->getMessage() === 'SAP_ACTIVE_SYNC'
            ? 'Wait for the active SAP sync before changing snapshot visibility.'
            : 'Archive proof verification failed.');

        return 1;
    }

    $this->line(json_encode(['partition' => $partition, 'batch' => $batch, $restore === null ? 'archived' : 'restored' => $count]));

    return 0;
});
Artisan::command('faros:sap:work {--once} {--stop-when-empty} {--runtime-key=}',function(){
    $expected=$this->option('runtime-key');
    if($expected!==null&&!hash_equals(app(SapRuntime::class)->identity(),(string)$expected)){$this->error('Worker runtime target differs; startup refused.');return 1;}
    if(config('queue.default')!=='database'||config('queue.connections.database.retry_after')<=600){$this->error('Database queue with retry_after > 600 required.');return 1;}
    if(!app(SapRuntime::class)->prepareMemory()){$this->error('SAP worker requires a finite PHP memory_limit of at least 512M; startup refused before consuming jobs.');return 1;}
    $path=app(SapRuntime::class)->path();if(\App\Support\RuntimePause::paused($path))return 0;$lock=fopen($path.'.lock','c+');if(!$lock||!flock($lock,LOCK_EX|LOCK_NB)){$this->info('SAP worker already active.');return 0;}
    if(is_file($path.'.stop'))unlink($path.'.stop');
    $runtime=app(SapRuntime::class);
    $pulse=static fn(int $busy=0)=>$runtime->pulse($busy);
    DB::listen(static fn()=>$runtime->keepAlive());
    Queue::looping(function()use($path,$pulse){$pulse();if(is_file($path.'.stop')||\App\Support\RuntimePause::paused($path)){app('queue.worker')->shouldQuit=true;return false;}});
    Queue::before(fn()=>$pulse(610));Queue::after(fn()=>$pulse());Queue::exceptionOccurred(fn()=>$pulse());
    try{$pulse();return Artisan::call('queue:work',['connection'=>'database','--queue'=>'sap','--memory'=>384,'--max-time'=>3600,'--sleep'=>2,'--tries'=>1,'--timeout'=>600,'--once'=>(bool)$this->option('once'),'--stop-when-empty'=>(bool)$this->option('stop-when-empty')],$this->output);}
    finally{$pulse();flock($lock,LOCK_UN);fclose($lock);}
});
