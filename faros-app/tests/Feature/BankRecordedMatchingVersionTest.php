<?php

namespace Tests\Feature;

use App\Models\BankMatchingRun;
use App\Services\AuditTrailService;
use App\Services\Reconciliation\BankMatchingState;
use App\Services\Reconciliation\MatchingEvidence;
use App\Services\Reconciliation\SmartBankMatching;
use App\Services\Reconciliation\SnapshotEvidence;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Str;
use Tests\Support\ReconciliationFixture;
use Tests\TestCase;

class BankRecordedMatchingVersionTest extends TestCase
{
    use DatabaseTransactions, ReconciliationFixture;

    protected function setUp(): void
    {
        parent::setUp();
        config(['v2.matching' => true, 'v2.automatic_matching' => false]);
        $this->financeFixture();
    }

    /** Authenticated historical run fixture; created only in the isolated Testing database. */
    private function recordedRun(): BankMatchingRun
    {
        $current = app(SmartBankMatching::class)->request($this->maker, [
            'bank_account_id' => $this->account->id, 'sap_snapshot_id' => $this->sap->id,
            'cutoff' => '2026-11-02', 'request_key' => (string) Str::uuid(),
        ]);
        $values = $current->only(['id', 'company_id', 'sap_data_source_id', 'bank_account_id', 'environment', 'company_db',
            'source_version', 'generation', 'actor_id', 'sap_snapshot_id', 'cutoff', 'policy_version', 'policy', 'request_key']);
        $values['id'] = (string) Str::uuid();
        $values['generation']++;
        $values['request_key'] = hash('sha256', (string) Str::uuid());
        $values['policy']['engine_version'] = 'bank-v2.9';
        $values['policy_version'] = 'bank-v2.9';
        $run = BankMatchingRun::create($values + ['status' => 'queued', 'content_hash' => app(MatchingEvidence::class)->hash($values)]);
        app(AuditTrailService::class)->append('bank', 'matching.queued', 'bank_matching_run', $run->id, $this->maker->id,
            $this->company->id, after: ['checksum' => $run->content_hash, 'status' => 'queued', 'source_id' => $this->source->id]);
        app(SmartBankMatching::class)->runIntegrity($run);

        return $run;
    }

    public function test_recorded_results_remain_readable_after_a_matching_engine_update(): void
    {
        $run = $this->recordedRun();
        $reference = $run->policy['reference_exception'] ?? null;
        $context = app(SnapshotEvidence::class)->publishedContext($this->sap->id, ['JournalEntries', 'ChartOfAccounts'], $run->cutoff);
        $state = app(BankMatchingState::class);

        $this->assertTrue($state->usesEvidence($run, $context, $reference));
        $this->assertTrue($state->evidenceRuns($this->account, $this->sap->id, $this->source->version, $reference)->whereKey($run->id)->exists());
        $current = BankMatchingRun::where('bank_account_id', $this->account->id)->where('policy->engine_version', SmartBankMatching::ENGINE)->sole();
        app(SmartBankMatching::class)->runIntegrity($current);
        $this->assertTrue($state->usesEvidence($current, $context, $reference));
        $this->assertSame('queued', $run->fresh()->status);
    }

    public function test_display_compatibility_does_not_ignore_changed_source_or_reference_policy(): void
    {
        $run = $this->recordedRun();
        $reference = $run->policy['reference_exception'] ?? null;
        $context = app(SnapshotEvidence::class)->publishedContext($this->sap->id, ['JournalEntries', 'ChartOfAccounts'], $run->cutoff);
        $state = app(BankMatchingState::class);
        $this->assertFalse($state->usesEvidence($run, $context, ['event_id' => 'different-policy', 'definition' => []]));
        $run->source_version++;
        $this->assertFalse($state->usesEvidence($run, $context, $reference));
        $run->source_version--;
        $policy = $run->policy;
        $policy['engine_version'] = 'unrecognized-engine';
        $run->policy = $policy;
        $this->assertFalse($state->usesEvidence($run, $context, $reference));
    }

    public function test_reading_recorded_results_does_not_allow_execution_by_an_old_engine(): void
    {
        $run = $this->recordedRun();
        $this->partialMock(SnapshotEvidence::class)->shouldNotReceive('readBank');
        app(SmartBankMatching::class)->execute($run->id);

        $this->assertSame('failed', $run->fresh()->status);
        $this->assertSame('BANK_MATCH_ENGINE_CHANGED', $run->fresh()->error_code);
    }
}
