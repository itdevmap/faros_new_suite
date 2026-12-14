<?php
namespace App\Jobs;

use App\Services\Reconciliation\BankGlOpeningEvidence;
use Illuminate\Contracts\Queue\{ShouldBeUnique, ShouldQueue};
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Cache;

class PrepareBankGlOpening implements ShouldQueue, ShouldBeUnique
{
    use Queueable;
    public int $tries = 100;
    public int $timeout = 580;
    public int $uniqueFor = 14400;
    public function __construct(public int $actorId, public string $snapshotId, public string $runId) {}
    public function uniqueId(): string { return hash('sha256', json_encode([app()->environment(), config('database.connections.mysql.database'), $this->snapshotId, $this->runId])); }
    public function uniqueVia() { return Cache::store('file'); }
    public function handle(): void {
        $service=app(BankGlOpeningEvidence::class);
        $service->execute($this->actorId, $this->snapshotId, $this->runId);
        if ($service->state($this->snapshotId)['status']==='queued') { $this->release(2); }
    }
    public function failed(?\Throwable $e): void { app(BankGlOpeningEvidence::class)->failed($this->actorId, $this->snapshotId, $this->runId); }
}
