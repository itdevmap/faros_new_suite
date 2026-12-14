<?php

namespace App\Jobs;

use App\Models\User;
use App\Services\Reconciliation\BankWorkspaceProjection;
use Illuminate\Contracts\Queue\{ShouldBeUnique, ShouldQueue};
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Cache;

/** Display evidence only; never starts matching, creates a case or approves finance. */
class WarmBankWorkspaceProjection implements ShouldQueue, ShouldBeUnique
{
    use Queueable;
    public int $tries = 1;
    public int $timeout = 480;
    public int $uniqueFor = 900;
    public ?string $scopeVersion = null;
    public function __construct(public int $actorId, public int $accountId, public string $snapshotId, public string $cutoff, ?string $scopeVersion = null) { $this->scopeVersion=$scopeVersion; }
    public function uniqueId(): string { return hash('sha256', json_encode(['bank-display',app()->environment(),config('database.connections.mysql.host'),config('database.connections.mysql.port'),config('database.connections.mysql.database'),$this->accountId,$this->snapshotId,$this->cutoff,$this->scopeVersion])); }
    public function uniqueVia() { return Cache::store('file'); }
    public function handle(): void
    {
        try {
            $p=app(BankWorkspaceProjection::class)->read(User::findOrFail($this->actorId),$this->accountId,$this->snapshotId,$this->cutoff);
            app(\App\Services\ManagedJobLease::class)->counts(count($p['lines']));
            app(\App\Services\AuditTrailService::class)->append('bank','bank.display_evidence_prepared','bank_account',$this->accountId,$this->actorId,$p['evidence']['snapshot']->company_id,after:['source_id'=>$p['evidence']['snapshot']->sap_data_source_id,'counts'=>['bank_lines'=>count($p['lines'])]]);
        } catch (\Throwable $e) {
            $code=$e instanceof \DomainException && preg_match('/^[A-Z_]+$/D',$e->getMessage())?$e->getMessage():'BANK_DISPLAY_PREPARATION_FAILED';
            throw new \RuntimeException($code); // No raw SQL/provider payload in failed job details.
        }
    }
}
