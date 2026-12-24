<?php

// CLI-only, SELECT-only diagnostic of the current server's audit index choices.
if (PHP_SAPI !== 'cli') { exit(2); }
require __DIR__.'/../faros-app/vendor/autoload.php';
$app = require __DIR__.'/../faros-app/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
use Illuminate\Support\Facades\DB;

$company = DB::table('bank_accounts')->orderBy('id')->value('company_id');
$query = fn () => DB::table('audit_events')->where('company_id', $company)->where(function ($q) {
    foreach (['matching.', 'recon.', 'statement.', 'bank.gl_opening_', 'sync.', 'ar.analysis_', 'ap.analysis_'] as $prefix) {
        $q->orWhere('action', 'like', $prefix.'%');
    }
});
$results = [];
DB::statement('SET TRANSACTION READ ONLY');
DB::beginTransaction();
try {
    $expected = null;
    for ($pass = 0; $pass < 3; $pass++) {
        foreach (['ordered', 'aggregate', 'covered_aggregate', 'sequence_scan'] as $kind) {
            $read = $query();
            if ($kind === 'sequence_scan') { $read->forceIndex('audit_events_sequence_unique'); }
            if ($kind === 'covered_aggregate') { $read->forceIndex('v2_audit_action_sequence_company'); }
            $time = microtime(true);
            $actual = str_contains($kind, 'aggregate') ? $read->max('sequence') : $read->orderByDesc('sequence')->value('sequence');
            $ms = round((microtime(true) - $time) * 1000, 2);
            $expected ??= $actual;
            if ($actual !== $expected) { throw new RuntimeException('AUDIT_QUERY_PARITY'); }
            $results[] = compact('pass', 'kind', 'ms');
        }
    }
} finally {
    DB::rollBack();
}
file_put_contents(__DIR__.'/../docs/evidence/db-server-performance/2026-12-24/audit-plan-comparison.json', json_encode($results, JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR));
echo json_encode($results, JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR).PHP_EOL;
