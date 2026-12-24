<?php

namespace App\Jobs;

use App\Models\User;
use App\Services\Closing\ClosingPublicationPreparation;
use Illuminate\Contracts\Queue\{ShouldBeUnique, ShouldQueue};
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Cache;

/** Small publication batch; yields between originals without raising worker limits. */
class PrepareClosingPublication implements ShouldQueue, ShouldBeUnique
{
    use Queueable;

    public int $tries = 1;
    public int $timeout = 540;
    public int $uniqueFor = 600;

    public function __construct(public int $actorId, public array $task, public array $input, public array $scope, public string $kind, public array $filter, public string $version) {}

    public function uniqueVia() { return Cache::store('file'); }
    public function uniqueId(): string { return hash('sha256', $this->actorId.'|'.json_encode(array_column($this->tasks(), 'key'), JSON_THROW_ON_ERROR)); }

    public function tasks(): array { return $this->task['batch'] ?? [$this->task]; }

    public function handle(): void
    {
        try {
            $tasks = $this->tasks();
            if (!$tasks || count($tasks) > 8) { throw new \DomainException('CLOSING_PREPARATION_BATCH_INVALID'); }
            $started = hrtime(true);
            foreach ($tasks as $i => $task) {
                app(ClosingPublicationPreparation::class)->prepare(User::findOrFail($this->actorId), $this->input['tab'], $this->kind !== 'report', $task);
                $state = app(ClosingPublicationPreparation::class)->state($task);
                if (in_array($state['status'], ['READY', 'FAILED'], true)) {
                    app(\App\Services\AuditTrailService::class)->append('closing', 'closing.publication_prepared', 'sap_snapshot', $task['snapshot_id'], $this->actorId, $task['source']['company_id'],
                        after: ['source_id' => $task['source']['id'], 'checksum' => hash('sha256', $task['key']), 'status' => 'SOURCE_PREPARATION_'.$state['status']] + (isset($state['code']) ? ['reason_code' => $state['code']] : []));
                }
                if ((hrtime(true) - $started) / 1000000000 >= 45 && $i + 1 < count($tasks)) {
                    self::dispatch($this->actorId, ['batch' => array_slice($tasks, $i + 1)], $this->input, $this->scope, $this->kind, $this->filter, $this->version)
                        ->onQueue(config('v2.display_queue', 'reconciliation_display'))->afterCommit();
                    break;
                }
            }
            WarmClosingDisplay::dispatch($this->actorId, $this->input, $this->scope, $this->kind, $this->filter, $this->version)
                ->onQueue(config('v2.display_queue', 'reconciliation_display'))->delay(1)->afterCommit();
        } catch (\Throwable $e) {
            if ($e instanceof \DomainException && in_array($e->getMessage(), ['CLOSING_SOURCE_CHANGED', 'CLOSING_SOURCE_PREPARATION_SUPERSEDED'], true)) { return; }
            throw new \RuntimeException($e instanceof \DomainException && preg_match('/^[A-Z0-9_]{1,80}$/D', $e->getMessage()) ? $e->getMessage() : 'CLOSING_SOURCE_PREPARATION_FAILED');
        }
    }
}
