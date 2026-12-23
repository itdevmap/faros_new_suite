<?php

namespace App\Services\Reconciliation;

use App\Models\AuditEvent;
use App\Models\BankMatchingRun;
use App\Models\BankTransaction;
use App\Models\SapSnapshot;
use App\Services\AuditTrailService;
use Illuminate\Support\Facades\DB;

/** Conservative no-op reuse: full source equality, exact policies and unchanged financial state. */
class BankMatchingReuse
{
    public function code(): string
    {
        $paths = array_merge(glob(__DIR__.'/Bank*.php'), [__DIR__.'/SmartBankMatching.php', __DIR__.'/SnapshotEvidence.php',
            __DIR__.'/FinancialEvidenceProjection.php', __DIR__.'/PaymentInstruments.php', __DIR__.'/DocumentSettlement.php',
            __DIR__.'/PublicationIdentity.php', app_path('Support/Decimal.php')]);
        sort($paths);

        return hash('sha256', implode('', array_map(fn ($path) => hash_file('sha256', $path), $paths)));
    }

    public function bankRows(int $accountId, string $start, string $cutoff): string
    {
        return app(MatchingEvidence::class)->hash(BankTransaction::where('bank_account_id', $accountId)
            ->whereBetween('transaction_date', [$start, $cutoff])->orderBy('id')->get(['id', 'fingerprint'])->toArray());
    }

    private function state(BankMatchingRun $run): string
    {
        $state = [];
        // Source-wide capacity changes can affect any competing GL allocation.
        foreach (['bank_match_current', 'bank_allocation_reservations', 'bank_allocations'] as $table) {
            $digest = hash_init('sha256');
            $key = $table === 'bank_match_current' ? 'bank_transaction_id' : 'id';
            foreach (DB::table($table)->where('sap_data_source_id', $run->sap_data_source_id)->lazyById(250, $key) as $row) {
                hash_update($digest, app(MatchingEvidence::class)->hash((array) $row)."\n");
            }
            $state[$table] = hash_final($digest);
        }
        $state['financial_epoch'] = AuditEvent::where('company_id', $run->company_id)
            ->where(fn ($q) => $q->where('action', 'like', 'recon.%')->orWhere('action', 'like', 'matching.manual%')
                ->orWhere('action', 'like', 'bank.%'))->max('sequence');

        return app(MatchingEvidence::class)->hash($state);
    }

    public function checkpoint(BankMatchingRun $run): void
    {
        if (! isset($run->policy['bank_rows_hash'])) {
            return;
        }
        app(AuditTrailService::class)->append('bank', 'matching.reuse_checkpoint', 'bank_matching_run', $run->id,
            $run->actor_id, $run->company_id, after: ['checksum' => $this->state($run), 'entity_ids' => ['run_checksum' => $run->content_hash]]);
    }

    public function find(BankMatchingRun $prospective, ?string $automationPolicyId = null): ?BankMatchingRun
    {
        $old = BankMatchingRun::where('bank_account_id', $prospective->bank_account_id)->orderByDesc('generation')->first();
        if (! $old || $old->status !== 'completed' || $old->actor_id !== $prospective->actor_id || $old->cutoff !== $prospective->cutoff
            || $old->source_version !== $prospective->source_version || $old->policy_version !== $prospective->policy_version
            || ! isset($old->policy['bank_rows_hash'])) {
            return null;
        }
        if ($automationPolicyId !== null) {
            $automation = AuditEvent::where('action', 'matching.automation_requested')->where('entity_id', $old->id)->first();
            if ($automation && ($automation->after_data['entity_ids']['policy'] ?? null) !== $automationPolicyId) {
                return null;
            }
        }
        $before = $old->policy;
        $after = $prospective->policy;
        foreach (['source_snapshot_hash', 'source_snapshot_sequence'] as $key) {
            unset($before[$key], $after[$key]);
        }
        if (app(MatchingEvidence::class)->hash($before) !== app(MatchingEvidence::class)->hash($after)
            || ! app(PublicationIdentity::class)->same(SapSnapshot::findOrFail($old->sap_snapshot_id), SapSnapshot::findOrFail($prospective->sap_snapshot_id))) {
            return null;
        }
        $proof = AuditEvent::where('action', 'matching.reuse_checkpoint')->where('entity_id', $old->id)->orderByDesc('sequence')->first();
        if (! $proof || ! app(AuditTrailService::class)->authenticate($proof->id)
            || ($proof->after_data['entity_ids']['run_checksum'] ?? null) !== $old->content_hash
            || ($proof->after_data['checksum'] ?? null) !== $this->state($old)) {
            return null;
        }
        app(SmartBankMatching::class)->runIntegrity($old);
        app(MatchingEvidence::class)->event('matching.completed', $old->id, $old->content_hash);
        app(PublicationIdentity::class)->authenticate(SapSnapshot::findOrFail($prospective->sap_snapshot_id));

        return $old;
    }
}
