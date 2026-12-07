<?php

/** Dedicated loopback migrator. Admin credentials only in environment/memory, never runtime config. */
$phase = null; foreach (['02','03','04','05','06','07','08','09','10'] as $candidate) { if(in_array('--phase='.$candidate,$argv,true)) { if($phase!==null)throw new RuntimeException('One phase required.'); $phase=$candidate; } }
$files = ['02' => ['2026_11_16_000003_create_security_and_audit_tables'], '03' => ['2026_11_16_000004_create_sap_snapshot_tables'], '04' => ['2026_11_17_000005_create_statement_intake_tables','2026_11_17_000006_protect_intake_provenance'], '05'=>['2026_11_17_000007_create_statement_validation_tables'],'06'=>['2026_11_17_000008_create_bank_reconciliation_tables'],'07'=>['2026_11_17_000009_create_ar_settlements_table'],'08'=>['2026_11_17_000010_create_ap_holding_evidence_tables'],'09'=>['2026_11_17_000011_create_working_capital_tables'],'10'=>['2026_11_17_000012_create_management_reports_table']];
if (PHP_SAPI !== 'cli' || ! $phase) {
    fwrite(STDERR, "Explicit authorized phase02–10 required.\n");
    exit(1);
}
$mode = in_array('--testing', $argv, true) ? 'testing' : 'local';
putenv('APP_ENV='.$mode);
$_ENV['APP_ENV'] = $_SERVER['APP_ENV'] = $mode;
$root = dirname(__DIR__).'/faros-app';
require $root.'/vendor/autoload.php';
$app = require $root.'/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
$config = config('database.connections.mysql');
if (($config['host'] ?? '') !== '127.0.0.1' || (int) ($config['port'] ?? 0) !== 3307 || ($config['database'] ?? '') !== 'faros_phase01_'.$mode || ($config['username'] ?? '') !== 'faros_p01_'.$mode || $app->configurationIsCached() || !empty($config['url']) || config('database.default') !== 'mysql') {
    fwrite(STDERR, "Exact local/testing target required; cached/other configuration refused.\n");
    exit(1);
}
config(['database.connections.mysql.username' => getenv('FAROS_SETUP_ADMIN_USER') ?: 'root', 'database.connections.mysql.password' => getenv('FAROS_SETUP_ADMIN_PASSWORD') ?: '']);
Illuminate\Support\Facades\DB::purge('mysql');
try {
    $version = Illuminate\Support\Facades\DB::selectOne('SELECT VERSION() AS version')->version;
    if (! str_starts_with($version, '8.')) {
        throw new RuntimeException('MySQL8 required.');
    }
    if (in_array('--rollback-test-only', $argv, true)) {
        if ($mode !== 'testing') { throw new RuntimeException('Rollback only on empty dedicated Testing phase tables.'); }
        $owned = [
            '02'=>['roles','permissions','role_permissions','user_roles','user_company_access','audit_events'],
            '03'=>['sap_data_sources','sap_sync_runs','sap_snapshots','sap_snapshot_rows'],
            '04'=>['bank_accounts','mailbox_connections','oauth_challenges','mail_fetch_runs','statement_imports','statement_origins'],
            '05'=>['statement_parse_runs','bank_statements','statement_corrections','statement_approvals','approved_statement_snapshots','bank_transactions','statement_transaction_links'],
            '06'=>['reconciliation_cases','reconciliation_snapshots','bank_allocations','bank_transfer_legs'],
            '07'=>['ar_settlements'],
            '08'=>['ap_settlements','holding_payment_links'],
            '09'=>['cash_workflows','cash_snapshots','cash_plan_lines','cash_actual_classifications','cash_reports'],
            '10'=>['management_reports'],
        ];
        foreach($owned[$phase] as $table) {
            if(Illuminate\Support\Facades\Schema::hasTable($table) && Illuminate\Support\Facades\DB::table($table)->exists()) { throw new RuntimeException('Populated phase evidence must be retained.'); }
        }
        foreach(array_reverse($files[$phase]) as $file) {
            // Recover an empty partial MySQL DDL even when the migration repository was not yet recorded.
            $migration=require $root.'/database/migrations/'.$file.'.php'; $migration->down();
            Illuminate\Support\Facades\DB::table('migrations')->where('migration',$file)->delete();
        }
        foreach($owned[$phase] as $table)if(Illuminate\Support\Facades\Schema::hasTable($table))throw new RuntimeException('Rollback schema verification failed.');
        echo "Empty guarded testing phase migration rolled back; prior phase tables untouched.\n";
    } else {
        $code = Illuminate\Support\Facades\Artisan::call('migrate', ['--path' => array_map(fn($file)=>'database/migrations/'.$file.'.php',$files[$phase]), '--force' => true]);
        if ($code !== 0) {
            throw new RuntimeException('Migration did not complete.');
        }
        echo "Authorized Phase{$phase} migration applied to guarded {$mode} schema.\n";
    }
} catch (Throwable $error) {
    if ($error instanceof Illuminate\Database\QueryException) { fwrite(STDERR, 'MySQL migration error code: '.($error->errorInfo[1] ?? 'unknown')."\n"); }
    fwrite(STDERR, 'Migration failed: '.get_class($error).'. Details withheld to avoid credential/connection disclosure.' . "\n");
    exit(1);
}
