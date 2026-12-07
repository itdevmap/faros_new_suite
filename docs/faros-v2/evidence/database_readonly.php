<?php
// PHASE A audit utility. SELECT only; only the audit authentication read service is used.
declare(strict_types=1);
$root = dirname(__DIR__, 3);
$env = $argv[1] ?? 'local';
if (!in_array($env, ['local', 'testing'], true)) { exit(2); }
require $root.'/faros-app/vendor/autoload.php';
$app = require $root.'/faros-app/bootstrap/app.php';
$app->loadEnvironmentFrom($env === 'testing' ? '.env.testing' : '.env');
try {
    $app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
    $db = Illuminate\Support\Facades\DB::connection();
    $pdo = $db->getPdo();
    $pdo->exec('SET TRANSACTION READ ONLY');
    $pdo->beginTransaction();
    $select = static function (string $sql) use ($pdo): array {
        if (!preg_match('/^SELECT\s/i', $sql)) { throw new RuntimeException('AUDIT_SELECT_ONLY'); }
        return $pdo->query($sql)->fetchAll(PDO::FETCH_ASSOC);
    };
    $out = ['captured_at_utc' => gmdate('c'), 'environment_file' => $env,
        'transaction' => 'READ ONLY; rolled back after SELECT',
        'server' => $select('SELECT VERSION() AS version'),
        'migrations' => $select('SELECT migration, batch FROM migrations ORDER BY id'),
        'columns' => $select('SELECT TABLE_NAME AS table_name, COLUMN_NAME AS column_name, COLUMN_TYPE AS column_type, IS_NULLABLE AS is_nullable, COLUMN_KEY AS column_key FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() ORDER BY TABLE_NAME,ORDINAL_POSITION'),
        'foreign_keys' => $select('SELECT TABLE_NAME AS table_name, COLUMN_NAME AS column_name, REFERENCED_TABLE_NAME AS referenced_table, REFERENCED_COLUMN_NAME AS referenced_column FROM information_schema.KEY_COLUMN_USAGE WHERE TABLE_SCHEMA=DATABASE() AND REFERENCED_TABLE_NAME IS NOT NULL ORDER BY TABLE_NAME,COLUMN_NAME'),
        'indexes' => $select('SELECT TABLE_NAME AS table_name, INDEX_NAME AS index_name, NON_UNIQUE AS non_unique, SEQ_IN_INDEX AS seq_in_index, COLUMN_NAME AS column_name FROM information_schema.STATISTICS WHERE TABLE_SCHEMA=DATABASE() ORDER BY TABLE_NAME,INDEX_NAME,SEQ_IN_INDEX'),
        'triggers' => $select('SELECT TRIGGER_NAME AS trigger_name, EVENT_MANIPULATION AS event, EVENT_OBJECT_TABLE AS table_name, ACTION_TIMING AS timing FROM information_schema.TRIGGERS WHERE TRIGGER_SCHEMA=DATABASE() ORDER BY TRIGGER_NAME')];
    $tables = array_unique(array_column($out['columns'], 'table_name'));
    $counts = [];
    foreach ($tables as $table) {
        if (!preg_match('/^[a-z_]+$/D', $table)) { throw new RuntimeException('AUDIT_TABLE_INVALID'); }
        $counts[$table] = (int)$select('SELECT COUNT(*) AS n FROM `'.$table.'`')[0]['n'];
    }
    $out['counts_include_retained_synthetic_history'] = $counts;
    $out['active_counts'] = [];
    foreach (['companies', 'sap_data_sources', 'bank_accounts', 'mailbox_connections'] as $table) {
        if (in_array($table, $tables, true)) {
            $out['active_counts'][$table] = (int)$select('SELECT COUNT(*) AS n FROM `'.$table.'` WHERE is_active=1')[0]['n'];
        }
    }
    $out['source_namespaces_no_companydb_or_credentials'] = $select('SELECT id, company_id, environment, version, is_active FROM sap_data_sources WHERE is_active=1 ORDER BY id');
    $out['active_account_namespaces_no_bank_identity'] = $select('SELECT company_id, sap_data_source_id, environment, currency_code, COUNT(*) AS accounts FROM bank_accounts WHERE is_active=1 GROUP BY company_id,sap_data_source_id,environment,currency_code');
    $out['bank_transaction_namespaces_no_business_rows'] = $select('SELECT company_id,environment,COUNT(*) AS transactions,MIN(transaction_date) AS first_date,MAX(transaction_date) AS last_date FROM bank_transactions GROUP BY company_id,environment');
    $out['snapshot_object_counts_no_payload'] = $select('SELECT object_type,COUNT(*) AS rows_count FROM sap_snapshot_rows GROUP BY object_type ORDER BY object_type');
    $out['status_counts'] = [];
    foreach (['statement_imports', 'statement_parse_runs', 'bank_statements', 'reconciliation_cases', 'sap_sync_runs'] as $table) {
        $out['status_counts'][$table] = $select('SELECT status,COUNT(*) AS n FROM `'.$table.'` GROUP BY status ORDER BY status');
    }
    $out['runtime_visible_schema_privileges'] = $select('SELECT DISTINCT PRIVILEGE_TYPE AS privilege_type FROM information_schema.SCHEMA_PRIVILEGES WHERE TABLE_SCHEMA=DATABASE() ORDER BY PRIVILEGE_TYPE');
    $out['trigger_visibility_note'] = 'Zero visible triggers is not evidence of absence: runtime may lack TRIGGER privilege. Migration definitions require immutable triggers. Privileged verification not performed.';
    // Consistent read-only transaction; authenticate hashes without using verify()'s FOR UPDATE locks.
    $head = $select('SELECT sequence,head_hash FROM audit_streams WHERE id=1')[0] ?? null;
    $audit = $select('SELECT id,sequence,prev_hash,event_hash FROM audit_events ORDER BY sequence');
    $previous = str_repeat('0', 64);
    $sequence = 0;
    $valid = $head !== null;
    foreach ($audit as $event) {
        if ((int)$event['sequence'] !== ++$sequence || $event['prev_hash'] !== $previous || ! $app->make(App\Services\AuditTrailService::class)->authenticate($event['id'])) {
            $valid = false;
            break;
        }
        $previous = $event['event_hash'];
    }
    $out['audit_readonly_verification'] = ['valid' => $valid && (int)($head['sequence'] ?? -1) === $sequence && hash_equals($head['head_hash'] ?? '', $previous), 'authenticated_events' => $sequence, 'method' => 'SELECT consistent snapshot + existing authenticate per event + sequence/head comparison; no FOR UPDATE or new audit event'];
    $pdo->rollBack();
    file_put_contents(__DIR__.'/database-'.$env.'.json', json_encode($out, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR)."\n");
    echo json_encode(['status' => 'SELECT_ONLY_COMPLETED', 'environment_file' => $env,
        'tables' => count($tables), 'migrations' => count($out['migrations']),
        'triggers' => count($out['triggers']), 'active_counts' => $out['active_counts'],
        'transactions' => $counts['bank_transactions'] ?? null, 'audit' => $out['audit_readonly_verification']], JSON_THROW_ON_ERROR)."\n";
} catch (Throwable $e) {
    if (isset($pdo) && $pdo->inTransaction()) { $pdo->rollBack(); }
    $safe = ['status' => 'BLOCKED', 'environment_file' => $env, 'error_class' => get_class($e), 'note' => 'No provider message, SQL bindings or credentials printed.'];
    file_put_contents(__DIR__.'/database-'.$env.'-failure.json', json_encode($safe, JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR)."\n");
    echo json_encode($safe, JSON_THROW_ON_ERROR)."\n";
    exit(1);
}
