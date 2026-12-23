<?php

/** Read-only size sample. Never output document contents, identities, or connection settings. */
require __DIR__.'/../faros-app/vendor/autoload.php';
$app = require __DIR__.'/../faros-app/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

use App\Services\EvidencePayloadCodec;
use App\Services\EvidencePayloadStore;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;

$codec = app(EvidencePayloadCodec::class);
$sample = ['rows' => 0, 'plain_bytes' => 0, 'stored_bytes' => 0, 'new_format_bytes' => 0];
$rows = DB::table('sap_snapshot_rows')->where('payload', 'not like', 'FAROS:EPV1:%')
    ->orderByDesc('id')->limit(100)->get(['payload', 'version_hash']);
foreach ($rows as $row) {
    $plain = $codec->decode($row->payload);
    if (! hash_equals($row->version_hash, hash('sha256', $plain))) {
        throw new RuntimeException('Size profile source verification failed');
    }
    $stored = $codec->encode($plain);
    if ($codec->decode($stored) !== $plain) {
        throw new RuntimeException('Size profile round-trip failed');
    }
    $sample['rows']++;
    $sample['plain_bytes'] += strlen($plain);
    $sample['stored_bytes'] += strlen($row->payload);
    $sample['new_format_bytes'] += strlen($stored);
}
$shared = ['rows' => 0, 'stored_bytes' => 0, 'new_format_bytes' => 0];
foreach (DB::table('evidence_payload_versions')->orderByDesc('plain_bytes')->limit(80)->get(['payload', 'payload_hash']) as $row) {
    $plain = $codec->decode($row->payload, legacyShared: true, maximum: 16 * 1024 * 1024);
    if (! hash_equals($row->payload_hash, hash('sha256', $plain))) {
        throw new RuntimeException('Size profile shared verification failed');
    }
    $shared['rows']++;
    $shared['stored_bytes'] += strlen($row->payload);
    $shared['new_format_bytes'] += strlen($codec->encode($plain));
}
$buffer = ['rows' => 0, 'level3_bytes' => 0, 'level9_bytes' => 0];
foreach ($rows->take(30) as $row) {
    $plain = $codec->decode($row->payload);
    $buffer['rows']++;
    $buffer['level3_bytes'] += strlen(Crypt::encryptString(gzdeflate($plain, 3)));
    $buffer['level9_bytes'] += strlen(Crypt::encryptString(gzdeflate($plain, 9)));
}
echo json_encode(['mode' => 'READ_ONLY_SAMPLE', 'shared_payloads_enabled' => (bool) config('performance.shared_payloads'),
    'shared_storage_ready' => app(EvidencePayloadStore::class)->schemaReady(), 'inline_row_sample' => $sample, 'shared_versions' => $shared,
    'temporary_buffer_sample' => $buffer, 'notes' => 'All sampled bytes round-trip exactly. No database changes; sizes exclude indices and unrelated tables. Transfer compression requires SAP server support.'], JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR), PHP_EOL;
