<?php

namespace App\Jobs;

use App\Models\SapDataSource;
use App\Models\SapSnapshot;
use App\Models\SapSyncRun;
use App\Models\User;
use App\Services\AuditTrailService;
use App\Services\Sap\SapAccountDiscovery;
use App\Services\Sap\SapSync;
use DomainException;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Throwable;

final class DiscoverSapAccounts implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public int $timeout = 600;

    public function __construct(public string $snapshotId) {}

    public function handle(SapAccountDiscovery $discovery): void
    {
        $snapshot = SapSnapshot::findOrFail($this->snapshotId);
        $run = SapSyncRun::findOrFail($snapshot->sap_sync_run_id);
        $actor = User::findOrFail($run->actor_id);
        $source = SapDataSource::findOrFail($run->sap_data_source_id);
        try {
            $discovery->run($actor, $source, false, $snapshot->id, kind: SapSync::COA_DISCOVERY[$run->coverage_mode] ?? null);
        } catch (Throwable $error) {
            $reason = $error instanceof DomainException && preg_match('/^(?:DISCOVERY|RECON|SAP)_[A-Z0-9_]+$/D', $error->getMessage())
                ? $error->getMessage() : 'DISCOVERY_FAILED';
            $this->fail(new DomainException($reason));
        }
    }

    public function failed(?Throwable $error): void
    {
        $snapshot = SapSnapshot::find($this->snapshotId);
        if ($snapshot) {
            app(AuditTrailService::class)->append('master_data', 'sap_discovery.failed', 'sap_data_source', $snapshot->sap_data_source_id,
                companyId: $snapshot->company_id, after: [
                    'reason_code' => $error instanceof DomainException && preg_match('/^(?:DISCOVERY|RECON|SAP)_[A-Z0-9_]+$/D', $error->getMessage())
                        ? $error->getMessage() : 'DISCOVERY_FAILED',
                    'entity_ids' => [$snapshot->id], 'counts' => ['failed' => 1],
                ]);
        }
    }
}
