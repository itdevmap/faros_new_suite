<?php

namespace App\Services;

use App\Models\BankMatchCandidate;
use App\Models\BankMatchResult;
use App\Services\Reconciliation\MatchingEvidence;
use App\Services\Reconciliation\SmartBankMatching;
use DomainException;
use Illuminate\Support\Facades\DB;

/** Remove excess recommendations from active storage while retaining original evidence. */
class BankCandidateRetention
{
    public function archive(int $limit = 100, string $after = '', bool $apply = false): array
    {
        if (! app()->runningInConsole()) {
            throw new DomainException('CANDIDATE_RETENTION_CLI_ONLY');
        }
        $stats = ['selected' => 0, 'archived' => 0, 'protected' => 0, 'original_bytes' => 0, 'next' => $after];
        $lock = 'faros-cand-'.substr(hash('sha256', DB::connection()->getDatabaseName()), 0, 40);
        if ($apply && (int) DB::selectOne('SELECT GET_LOCK(?, 0) acquired', [$lock])->acquired !== 1) {
            throw new DomainException('CANDIDATE_RETENTION_BUSY');
        }
        try {
            return DB::transaction(function () use ($limit, $after, $apply, $stats) {
                $query = BankMatchCandidate::where('rank', '>', SmartBankMatching::CANDIDATE_LIMIT)
                    ->where('id', '>', $after)->orderBy('id')->limit(max(1, min(100, $limit)));
                $ids = (clone $query)->pluck('id');
                $rows = $ids->isEmpty() ? collect() : BankMatchCandidate::whereIn('id', $ids)->orderBy('id')->lockForUpdate()->get();
                $protected = [];
                if (app(\App\Services\Reconciliation\BankCandidateRecords::class)->ready()) {
                    foreach (DB::table('bank_match_candidate_links')->whereIn('candidate_id', $ids)->pluck('candidate_id') as $id) {
                        $protected[$id] = true;
                    }
                }
                foreach (DB::table('audit_events')->where('action', 'matching.manual_review_linked')->get(['after_data']) as $event) {
                    $metadata = json_decode($event->after_data, true, flags: JSON_THROW_ON_ERROR);
                    if (isset($metadata['entity_ids'][1])) {
                        $protected[$metadata['entity_ids'][1]] = true;
                    }
                }
                $results = [];
                $archive = [];
                $bytes = 0;
                foreach ($rows as $row) {
                    $size = strlen($row->getRawOriginal('payload'));
                    if ($archive && $bytes + $size > 8 * 1024 * 1024) {
                        break;
                    }
                    $bytes += $size;
                    $stats['next'] = $row->id;
                    $stats['selected']++;
                    $proof = $results[$row->bank_match_result_id] ??= app(SmartBankMatching::class)
                        ->resultIntegrity(BankMatchResult::findOrFail($row->bank_match_result_id));
                    if (($proof['candidate_hashes'][$row->id] ?? null) !== $row->content_hash
                        || ! hash_equals($row->content_hash, app(MatchingEvidence::class)->hash($row->payload))) {
                        throw new DomainException('BANK_MATCH_CANDIDATE_INTEGRITY');
                    }
                    // Selected matches and explicit human references keep their
                    // original live row, even if an old rank is outside the cap.
                    if (($proof['selected_economic_key'] ?? null) === $row->economic_key || isset($protected[$row->id])) {
                        $stats['protected']++;

                        continue;
                    }
                    $stats['original_bytes'] += $size;
                    $archive[] = $row;
                }
                if (! $apply || ! $archive) {
                    return $stats;
                }
                $store = app(EvidencePayloadStore::class);
                $pointers = $store->putBatch($archive);
                foreach ($archive as $row) {
                    DB::table('bank_candidate_archives')->insert([
                        ...$row->only(['id', 'bank_match_result_id', 'economic_key', 'rank', 'score', 'eligible', 'document_type', 'content_hash']),
                        'original_cipher_hash' => hash('sha256', $row->getRawOriginal('payload')),
                        'payload_version_id' => substr($pointers[$row->id], strlen(EvidencePayloadStore::PREFIX)),
                        'archived_at' => now('UTC'),
                    ]);
                }
                $stats['archived'] = DB::table('bank_match_candidates')->whereIn('id', array_map(fn ($r) => $r->id, $archive))->delete();
                if ($stats['archived'] !== count($archive)) {
                    throw new DomainException('CANDIDATE_RETENTION_COUNT');
                }
                app(AuditTrailService::class)->append('system', 'storage.bank_candidates_archived', 'bank_candidate_archive', after: [
                    'counts' => ['archived' => $stats['archived'], 'protected' => $stats['protected'], 'original_bytes' => $stats['original_bytes']],
                    'checksum' => hash('sha256', json_encode($pointers, JSON_THROW_ON_ERROR)),
                    'description' => 'User-requested top-five active candidates; original signed payloads retained in compressed immutable evidence storage. No matching, allocation or approval changes.',
                ]);

                return $stats;
            }, 3);
        } finally {
            if ($apply) {
                DB::select('SELECT RELEASE_LOCK(?)', [$lock]);
            }
        }
    }

    /** Administrative evidence reading; never used as a new recommendation. */
    public function evidence(string $id): array
    {
        $raw = (array) DB::table('bank_candidate_archives')->where('id', $id)->firstOrFail();
        $pointer = EvidencePayloadStore::PREFIX.$raw['payload_version_id'];
        $candidate = (new BankMatchCandidate)->newFromBuilder([...$raw, 'payload' => $pointer]);
        $payload = $candidate->payload;
        $result = app(SmartBankMatching::class)->resultIntegrity(BankMatchResult::findOrFail($raw['bank_match_result_id']));
        if (($result['candidate_hashes'][$id] ?? null) !== $raw['content_hash']
            || ! hash_equals($raw['content_hash'], app(MatchingEvidence::class)->hash($payload))) {
            throw new DomainException('BANK_MATCH_CANDIDATE_INTEGRITY');
        }

        return $payload;
    }
}
