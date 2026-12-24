<?php
/** Move the superseded overbroad candidate capture to encrypted private storage. */
require __DIR__.'/../faros-app/vendor/autoload.php';
$app = require __DIR__.'/../faros-app/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
if (PHP_SAPI !== 'cli' || ! $app->environment('local') || count($argv) !== 2) { exit(2); }
$actor = App\Models\User::findOrFail($argv[1]);
app(App\Services\AccessControl::class)->authorize($actor, 'sap.connection.manage');
$dir = __DIR__.'/../docs/evidence/closing/2026-12-17/automatic-01';
$file = $dir.'/pnl-mapping-candidates.json';
if (is_file($dir.'/candidate-privacy.json')) { exit(3); }
$bytes = file_get_contents($file);
$utf8 = str_starts_with($bytes, "\xff\xfe") ? mb_convert_encoding(substr($bytes, 2), 'UTF-8', 'UTF-16LE') : $bytes;
$data = json_decode($utf8, true, flags: JSON_THROW_ON_ERROR);
$id = (string) Illuminate\Support\Str::uuid();
Illuminate\Support\Facades\Storage::disk('local')->put('closing-automatic/'.$id.'.enc', Illuminate\Support\Facades\Crypt::encryptString($bytes));
$removed = [];
foreach ($data['matrix'] as &$company) {
    foreach ($company['candidates'] ?? [] as $index => $candidate) {
        foreach (array_keys($candidate['udf'] ?? []) as $key) {
            if (preg_match('/^U_AA_T/', $key)) { unset($company['candidates'][$index]['udf'][$key]); $removed[$key] = ($removed[$key] ?? 0) + 1; }
        }
    }
}
unset($company);
$data['superseded'] = true;
$data['privacy_note'] = 'Unnecessary control/author UDFs removed; original retained encrypted, never printed. Use final candidate report.';
file_put_contents($file, json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR));
$event = app(App\Services\AuditTrailService::class)->append('closing', 'closing.candidate_capture_minimized', 'private_evidence', $id, $actor->id,
    after: ['checksum' => hash('sha256', $bytes), 'reason_code' => 'REMOVE_UNNECESSARY_CONTROL_AUTHOR_UDFS', 'counts' => ['fields' => count($removed)]]);
file_put_contents($dir.'/candidate-privacy.json', json_encode(['private_artifact_id' => $id, 'original_sha256' => hash('sha256', $bytes), 'removed_key_counts' => $removed,
    'public_sha256' => hash_file('sha256', $file), 'audit_id' => $event, 'authenticated' => app(App\Services\AuditTrailService::class)->authenticate($event)], JSON_PRETTY_PRINT));
echo "Candidate capture minimized; encrypted original retained.\n";
