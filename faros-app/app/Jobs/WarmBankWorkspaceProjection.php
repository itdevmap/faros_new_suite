<?php

namespace App\Jobs;

use App\Models\User;
use App\Models\BankAccount;
use App\Models\SapSnapshot;
use App\Services\AccessControl;
use App\Services\Reconciliation\BankIssueSnapshot;
use App\Services\Reconciliation\BankDisplayReadScope;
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
    public string $projectionKind = 'documents';
    public function __construct(public int $actorId, public int $accountId, public string $snapshotId, public string $cutoff, ?string $scopeVersion = null, string $projectionKind = 'documents') { $this->scopeVersion=$scopeVersion;$this->projectionKind=$projectionKind; }
    public function uniqueId(): string
    {
        $kind = in_array($this->projectionKind, ['lines', 'daily', 'allocation'], true) ? $this->projectionKind : 'catalog';
        $accountScope = $kind === 'daily' ? [] : [$this->accountId, $this->scopeVersion];

        return hash('sha256', json_encode(['bank-display', app()->environment(), config('database.connections.mysql.host'), config('database.connections.mysql.port'), config('database.connections.mysql.database'), $this->snapshotId, $this->cutoff, $kind, $accountScope]));
    }
    public function uniqueVia() { return Cache::store('file'); }
    public function handle(): void
    {
        try {
            if(!in_array($this->projectionKind,['full','documents','lines','partners','daily','allocation'],true))throw new \DomainException('BANK_PROJECTION_KIND_INVALID');
            $projection = app(BankWorkspaceProjection::class);
            $actor = User::findOrFail($this->actorId);
            if ($this->projectionKind === 'allocation') {
                $this->prepareAllocation($actor);
                return;
            }
            $p = $this->projectionKind === 'daily'
                ? $projection->warmDaily($actor, $this->accountId, $this->snapshotId, $this->cutoff, $this->scopeVersion)
                : $projection->read($actor, $this->accountId, $this->snapshotId, $this->cutoff,
                    partnerOnly: $this->projectionKind === 'partners', documentsOnly: $this->projectionKind === 'documents',
                    linesOnly: $this->projectionKind === 'lines', expectedScope: $this->scopeVersion);
            $counts = $p['counts'] ?? ['bank_lines' => count($p['lines'])];
            app(\App\Services\ManagedJobLease::class)->counts($counts['bank_lines']);
            app(\App\Services\AuditTrailService::class)->append('bank','bank.display_evidence_prepared','bank_account',$this->accountId,$this->actorId,$p['evidence']['snapshot']->company_id,after:['source_id'=>$p['evidence']['snapshot']->sap_data_source_id,'counts'=>$counts]);
        } catch (\Throwable $e) {
            if ($e instanceof \DomainException && $e->getMessage()==='BANK_DISPLAY_SUPERSEDED') {
                app(\App\Services\AuditTrailService::class)->append('bank','bank.display_evidence_superseded','bank_account',$this->accountId,
                    after:['reason_code'=>'BANK_DISPLAY_SUPERSEDED','entity_ids'=>['requested_by'=>$this->actorId,'company'=>\App\Models\BankAccount::findOrFail($this->accountId)->company_id]]);
                return;
            }
            $code=$e instanceof \DomainException && preg_match('/^[A-Z_]+$/D',$e->getMessage())?$e->getMessage():'BANK_DISPLAY_PREPARATION_FAILED';
            throw new \RuntimeException($code); // No raw SQL/provider payload in failed job details.
        }
    }

    private function prepareAllocation(User $actor): void
    {
        $account = BankAccount::where('is_active', true)->findOrFail($this->accountId);
        app(AccessControl::class)->authorize($actor, 'bank.match.view', $account->company_id);
        app(BankDisplayReadScope::class)->run(fn () => app(BankIssueSnapshot::class)
            ->read($account, SapSnapshot::findOrFail($this->snapshotId), $this->cutoff));
    }
}
