<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    // Frozen installation contract; future dependency changes require a new migration.
    private const TABLES = ['sap_data_sources', 'sap_sync_runs', 'sap_snapshots', 'bank_accounts',
        'bank_transactions', 'bank_match_current', 'bank_match_results', 'bank_matching_runs',
        'bank_allocation_reservations', 'bank_allocations', 'reconciliation_cases', 'reconciliation_snapshots',
        'bank_statements', 'approved_statement_snapshots', 'statement_imports', 'statement_parse_runs',
        'statement_corrections', 'audit_events', 'evidence_read_generations'];

    public function up(): void
    {
        if (DB::getDriverName() !== 'mysql') {
            throw new RuntimeException('Invoice-bank read guards require MySQL/MariaDB.');
        }
        foreach (self::TABLES as $table) {
            if (! Schema::hasTable($table)) {
                throw new RuntimeException('Missing invoice-bank dependency: '.$table);
            }
        }
        if (! Schema::hasTable('invoice_bank_read_versions')) {
            Schema::create('invoice_bank_read_versions', function (Blueprint $table) {
                $table->string('scope_key', 80)->primary();
                $table->unsignedBigInteger('revision');
            });
        }
        // Repeatable after interrupted MySQL DDL; the migration is marked installed only at the end.
        foreach (['i', 'u', 'd'] as $event) {
            DB::unprepared('DROP TRIGGER IF EXISTS faros_ib_version_'.$event);
        }
        DB::unprepared("CREATE TRIGGER faros_ib_version_i BEFORE INSERT ON invoice_bank_read_versions FOR EACH ROW BEGIN IF NEW.revision <> 1 THEN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Invoice-bank versions start at one'; END IF; END");
        DB::unprepared("CREATE TRIGGER faros_ib_version_u BEFORE UPDATE ON invoice_bank_read_versions FOR EACH ROW BEGIN IF NEW.scope_key <> OLD.scope_key OR NEW.revision <> OLD.revision + 1 THEN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Invoice-bank versions advance by one'; END IF; END");
        DB::unprepared("CREATE TRIGGER faros_ib_version_d BEFORE DELETE ON invoice_bank_read_versions FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Invoice-bank versions cannot be deleted'");
        foreach (self::TABLES as $table) {
            $columns = Schema::getColumnListing($table);
            foreach (['INSERT' => ['NEW'], 'UPDATE' => ['OLD', 'NEW'], 'DELETE' => ['OLD']] as $verb => $images) {
                $name = 'faros_ib_'.substr(strtolower($verb), 0, 1).'_'.$table;
                DB::unprepared('DROP TRIGGER IF EXISTS `'.$name.'`');
                $statements = [];
                foreach ($images as $image) {
                    $scope = $table === 'sap_data_sources' ? "CONCAT('source:', $image.id)"
                        : (in_array('sap_data_source_id', $columns, true)
                            ? "COALESCE(CONCAT('source:', $image.sap_data_source_id), 'global')"
                            : (in_array('company_id', $columns, true)
                                ? "COALESCE(CONCAT('company:', $image.company_id), 'global')" : "'global'"));
                    $write = "INSERT INTO invoice_bank_read_versions(scope_key,revision) VALUES ($scope,1) ON DUPLICATE KEY UPDATE revision=revision+1;";
                    if ($table === 'audit_events') {
                        $relevant = implode(' OR ', array_map(fn ($prefix) => "$image.action LIKE '$prefix%'", ['matching.', 'recon.', 'statement.', 'sync.', 'bank.', 'evidence.']));
                        $write = "IF ($relevant) AND $image.action NOT IN ('matching.workspace_viewed','statement.viewed','statement.page_viewed') THEN $write END IF;";
                    }
                    $statements[] = $write;
                }
                DB::unprepared("CREATE TRIGGER `$name` AFTER $verb ON `$table` FOR EACH ROW BEGIN ".implode(' ', $statements).' END');
            }
        }
        $contract = 'contract:'.hash('sha256', json_encode(self::TABLES, JSON_THROW_ON_ERROR));
        DB::table('invoice_bank_read_versions')->insertOrIgnore([
            ['scope_key' => 'global', 'revision' => 1], ['scope_key' => $contract, 'revision' => 1],
        ]);
    }

    public function down(): void
    {
        foreach (self::TABLES as $table) {
            foreach (['i', 'u', 'd'] as $event) {
                DB::unprepared('DROP TRIGGER IF EXISTS `faros_ib_'.$event.'_'.$table.'`');
            }
        }
        foreach (['i', 'u', 'd'] as $event) {
            DB::unprepared('DROP TRIGGER IF EXISTS faros_ib_version_'.$event);
        }
        Schema::dropIfExists('invoice_bank_read_versions');
    }
};
