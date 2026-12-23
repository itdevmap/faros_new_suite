<?php

namespace App\Services\Reconciliation;

use App\Models\BankMatchCandidate;
use App\Models\BankMatchingRun;
use DomainException;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

class BankCandidateRecords
{
    private ?bool $schemaReady = null;

    public function ready(): bool
    {
        return $this->schemaReady ??= DB::table('migrations')->where('migration', '2026_12_22_000004_share_bank_candidate_records')->exists();
    }

    /** Resolve immutable versions only after the fresh evaluator has produced its full result. */
    public function reuse(BankMatchingRun $run, string $transactionId, array $rows): array
    {
        if (! $this->ready() || ! $rows) {
            return [$rows, $rows, 0];
        }
        $existing = BankMatchCandidate::query()->join('bank_match_results as origin', 'origin.id', '=', 'bank_match_candidates.bank_match_result_id')
            ->join('bank_matching_runs as run', 'run.id', '=', 'origin.bank_matching_run_id')
            ->where('origin.bank_transaction_id', $transactionId)->where('run.company_id', $run->company_id)
            ->where('run.sap_data_source_id', $run->sap_data_source_id)->where('run.environment', $run->environment)
            ->where('run.company_db', $run->company_db)->where('run.source_version', $run->source_version)
            ->where('run.bank_account_id', $run->bank_account_id)->whereIn('bank_match_candidates.content_hash', array_column($rows, 'content_hash'))
            ->select('bank_match_candidates.*')->get()->groupBy('content_hash');
        $insert = [];
        $reused = 0;
        foreach ($rows as &$row) {
            $old = $existing->get($row['content_hash'])?->first();
            if ($old) {
                if ($old->payload !== $row['payload'] || $old->economic_key !== $row['economic_key']
                    || $old->score !== $row['score'] || $old->eligible !== $row['eligible'] || $old->document_type !== $row['document_type']) {
                    throw new DomainException('BANK_MATCH_CANDIDATE_INTEGRITY');
                }
                $row['id'] = $old->id;
                $reused++;
            } else {
                $insert[] = $row;
            }
        }
        unset($row);

        return [$rows, $insert, $reused];
    }

    public function link(string $resultId, array $rows): void
    {
        if (! $this->ready() || ! $rows) {
            return;
        }
        DB::table('bank_match_candidate_links')->insert(array_map(fn ($row) => [
            'bank_match_result_id' => $resultId, 'candidate_id' => $row['id'], 'rank' => $row['rank'],
        ], $rows));
    }

    public function query(): Builder
    {
        return DB::table(($this->ready() ? 'bank_logical_match_candidates' : 'bank_match_candidates').' as bank_match_candidates');
    }
}
