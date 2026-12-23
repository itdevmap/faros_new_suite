<?php

namespace Tests\Feature;

use App\Models\BankMatchCandidate;
use App\Models\BankMatchResult;
use App\Services\AuditTrailService;
use App\Services\BankCandidateRetention;
use App\Services\EvidencePayloadStore;
use App\Services\Reconciliation\MatchingEvidence;
use App\Services\Reconciliation\SmartBankMatching;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Support\ReconciliationFixture;
use Tests\TestCase;

class BankCandidateRetentionTest extends TestCase
{
    use DatabaseTransactions, ReconciliationFixture;

    private function legacyCandidates(): array
    {
        $this->financeFixture();
        config(['v2.matching' => true]);
        $snapshot = $this->snapshot($this->objects, '2026-10-20', '2026-11-02');
        $run = app(SmartBankMatching::class)->request($this->maker, [
            'bank_account_id' => $this->account->id, 'sap_snapshot_id' => $snapshot->id,
            'cutoff' => '2026-11-02', 'request_key' => (string) Str::uuid(),
        ]);
        $hashes = $rows = [];
        foreach ([1, 6, 7, 8] as $rank) {
            $id = (string) Str::uuid();
            $payload = ['key' => 'journal:'.$rank, 'economic_key' => $run->sap_data_source_id.':journal:'.$rank, 'suggested_amount' => '100.0000'];
            $hashes[$id] = app(MatchingEvidence::class)->hash($payload);
            $rows[$rank] = ['id' => $id, 'economic_key' => $payload['economic_key'], 'rank' => $rank,
                'score' => 10, 'eligible' => false, 'document_type' => 'JournalEntries', 'content_hash' => $hashes[$id], 'payload' => $payload];
        }
        $id = (string) Str::uuid();
        $payload = ['run_id' => $run->id, 'bank_transaction_id' => $this->tx[0]->id,
            'company_id' => $run->company_id, 'source_id' => $run->sap_data_source_id,
            'environment' => $run->environment, 'matching_status' => 'NEEDS_REVIEW',
            'reason_code' => 'HARD_CONSTRAINT_REVIEW', 'candidate_hashes' => $hashes,
            'selected_economic_key' => $rows[7]['economic_key']];
        $result = BankMatchResult::create(['id' => $id, 'bank_matching_run_id' => $run->id,
            'bank_transaction_id' => $this->tx[0]->id, 'company_id' => $run->company_id,
            'sap_data_source_id' => $run->sap_data_source_id, 'environment' => $run->environment,
            'matching_status' => 'NEEDS_REVIEW', 'reason_code' => $payload['reason_code'],
            'candidate_count' => 4, 'payload' => $payload, 'content_hash' => app(MatchingEvidence::class)->hash($payload), 'created_at' => now('UTC')]);
        app(AuditTrailService::class)->append('bank', 'matching.evaluated', 'bank_match_result', $id,
            $this->maker->id, $run->company_id, after: ['checksum' => $result->content_hash, 'status' => 'NEEDS_REVIEW', 'counts' => ['candidates' => 4]]);
        foreach ($rows as $row) {
            BankMatchCandidate::create(['bank_match_result_id' => $id, ...$row]);
        }
        app(AuditTrailService::class)->append('bank', 'matching.manual_review_linked', 'reconciliation_case', after: ['entity_ids' => [$id, $rows[8]['id']]]);

        return [$result->fresh(), $rows];
    }

    public function test_tail_archival_preserves_selected_human_linked_and_signed_evidence(): void
    {
        [$result, $rows] = $this->legacyCandidates();
        $service = app(BankCandidateRetention::class);
        $dry = $service->archive();
        $this->assertSame(0, $dry['archived']);
        $this->assertSame(2, $dry['protected']);
        $this->assertSame(4, BankMatchCandidate::where('bank_match_result_id', $result->id)->count());
        $before = $result->getAttributes();
        $stats = $service->archive(apply: true);
        $this->assertSame(1, $stats['archived']);
        $this->assertSame(2, $stats['protected']);
        $this->assertSame(3, BankMatchCandidate::where('bank_match_result_id', $result->id)->count());
        $this->assertNull(BankMatchCandidate::find($rows[6]['id']));
        $this->assertSame($rows[6]['payload'], $service->evidence($rows[6]['id']));
        $this->assertSame($before, $result->fresh()->getAttributes());
        $this->assertSame($result->payload, app(SmartBankMatching::class)->resultIntegrity($result->fresh()));
        $this->assertSame(0, $service->archive(apply: true)['archived']);
        $this->assertSame(1, DB::table('audit_events')->where('action', 'storage.bank_candidates_archived')->count());
        foreach ([1, 7, 8] as $rank) {
            $this->assertNotNull(BankMatchCandidate::find($rows[$rank]['id']));
        }
    }

    public function test_unregistered_candidate_deletion_and_archive_tampering_stay_blocked(): void
    {
        [$result, $rows] = $this->legacyCandidates();
        foreach ([1, 6] as $rank) {
            try {
                DB::table('bank_match_candidates')->where('id', $rows[$rank]['id'])->delete();
                $this->fail('Unregistered deletion succeeded');
            } catch (QueryException $error) {
                $this->assertSame('45000', $error->errorInfo[0]);
            }
        }
        app(BankCandidateRetention::class)->archive(apply: true);
        foreach (['update', 'delete'] as $operation) {
            try {
                $query = DB::table('bank_candidate_archives')->where('id', $rows[6]['id']);
                $operation === 'update' ? $query->update(['content_hash' => str_repeat('0', 64)]) : $query->delete();
                $this->fail('Archived evidence changed');
            } catch (QueryException $error) {
                $this->assertSame('45000', $error->errorInfo[0]);
            }
        }
        $this->assertSame($rows[6]['payload'], app(BankCandidateRetention::class)->evidence($rows[6]['id']));
    }

    public function test_storage_failure_rolls_back_without_deleting_candidates_and_releases_lock(): void
    {
        [$result, $rows] = $this->legacyCandidates();
        $this->partialMock(EvidencePayloadStore::class, function ($mock) {
            $mock->shouldReceive('putBatch')->once()->andThrow(new \DomainException('TEST_STORAGE_FAILURE'));
        });
        try {
            app(BankCandidateRetention::class)->archive(apply: true);
            $this->fail('Storage failure was ignored');
        } catch (\DomainException $error) {
            $this->assertSame('TEST_STORAGE_FAILURE', $error->getMessage());
        }
        $this->assertSame(4, BankMatchCandidate::where('bank_match_result_id', $result->id)->count());
        $this->assertSame(0, DB::table('bank_candidate_archives')->where('id', $rows[6]['id'])->count());
        $this->assertSame(0, DB::table('audit_events')->where('action', 'storage.bank_candidates_archived')->count());
        $lock = 'faros-cand-'.substr(hash('sha256', DB::connection()->getDatabaseName()), 0, 40);
        $this->assertSame(1, (int) DB::selectOne('SELECT IS_FREE_LOCK(?) free', [$lock])->free);
    }
}
