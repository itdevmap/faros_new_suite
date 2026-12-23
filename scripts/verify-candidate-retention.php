<?php

/** Verify original signed manifests against the union of live and archived candidate identities. */
if (PHP_SAPI !== 'cli') {
    exit(1);
}
require __DIR__.'/../faros-app/vendor/autoload.php';
$app = require __DIR__.'/../faros-app/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

use App\Models\BankMatchResult;
use App\Services\BankCandidateRetention;
use App\Services\Reconciliation\SmartBankMatching;
use Illuminate\Support\Facades\DB;

$config = config('database.connections.mysql');
if ($config['host'] !== '127.0.0.1' || (int) $config['port'] !== 3306 || $config['database'] !== 'faros_phase01_local' || ! empty($config['url'])) {
    throw new DomainException('EXACT_FAROS_LOCAL_REQUIRED');
}
$stats = ['signed_results_verified' => 0, 'candidate_identities_verified' => 0, 'archived_payload_samples_verified' => 0];
BankMatchResult::orderBy('id')->chunkById(40, function ($results) use (&$stats) {
    $identities = [];
    foreach (['bank_match_candidates', 'bank_candidate_archives'] as $table) {
        foreach (DB::table($table)->whereIn('bank_match_result_id', $results->modelKeys())->get(['id', 'bank_match_result_id', 'content_hash']) as $row) {
            if (isset($identities[$row->bank_match_result_id][$row->id])) {
                throw new DomainException('DUPLICATE_CANDIDATE_IDENTITY');
            }
            $identities[$row->bank_match_result_id][$row->id] = $row->content_hash;
        }
    }
    foreach ($results as $result) {
        $proof = app(SmartBankMatching::class)->resultIntegrity($result);
        $expected = $proof['candidate_hashes'];
        $actual = $identities[$result->id] ?? [];
        ksort($expected);
        ksort($actual);
        if ($expected !== $actual) {
            throw new DomainException('CANDIDATE_HISTORY_MANIFEST_MISMATCH');
        }
        $stats['signed_results_verified']++;
        $stats['candidate_identities_verified'] += count($actual);
    }
});
$samples = DB::table('bank_candidate_archives')->orderBy('id')->limit(40)->pluck('id');
foreach ($samples as $id) {
    app(BankCandidateRetention::class)->evidence($id);
    $stats['archived_payload_samples_verified']++;
}
echo json_encode(['status' => 'PASS', ...$stats], JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR), PHP_EOL;
