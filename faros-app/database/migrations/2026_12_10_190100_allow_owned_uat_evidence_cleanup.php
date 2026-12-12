<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const SCHEMA = 'faros_stabilization_e2e_testing';

    private const EVIDENCE = [
        'sap_snapshots', 'sap_snapshot_rows', 'statement_imports', 'statement_origins', 'statement_parse_runs',
        'statement_corrections', 'statement_approvals', 'approved_statement_snapshots', 'bank_transactions',
        'statement_transaction_links', 'statement_import_rows', 'sap_metadata_contracts',
        'reconciliation_cases', 'reconciliation_snapshots', 'bank_allocations', 'bank_transfer_legs',
        'bank_match_results', 'bank_match_candidates', 'bank_matching_runs', 'bank_match_current',
        'bank_allocation_reservations', 'reconciliation_batches', 'reconciliation_batch_items',
        'reconciliation_tasks', 'statement_expectation_rules', 'ar_settlements', 'ap_settlements',
        'holding_payment_links', 'ar_analysis_runs', 'ap_analysis_runs', 'ar_document_results', 'ap_document_results',
        'ar_allocation_claims', 'ap_allocation_claims', 'ar_exception_tasks', 'ap_exception_tasks',
        'management_reports', 'cash_reports', 'cash_workflows', 'cash_workflow_snapshots',
        'approved_credit_card_snapshots', 'credit_card_transactions',
    ];

    public function up(): void
    {
        if (DB::connection()->getDatabaseName() !== self::SCHEMA) {
            return;
        }
        if (! Schema::hasTable('faros_uat_cleanup_rows')) {
            Schema::create('faros_uat_cleanup_rows', function (Blueprint $table) {
                $table->uuid('batch_id');
                $table->string('table_name', 64);
                $table->char('row_hash', 64);
                $table->primary(['batch_id', 'table_name', 'row_hash']);
            });
        }
        if (! Schema::hasTable('faros_uat_trigger_backups')) {
            Schema::create('faros_uat_trigger_backups', function (Blueprint $table) {
                $table->string('trigger_name', 64)->primary();
                $table->string('table_name', 64);
                $table->text('action_body');
            });
        }
        foreach (DB::table('information_schema.TRIGGERS')->where('TRIGGER_SCHEMA', self::SCHEMA)
            ->whereIn('EVENT_OBJECT_TABLE', self::EVIDENCE)->where('EVENT_MANIPULATION', 'DELETE')->where('ACTION_TIMING', 'BEFORE')
            ->get(['TRIGGER_NAME', 'EVENT_OBJECT_TABLE', 'ACTION_STATEMENT']) as $rule) {
            DB::table('faros_uat_trigger_backups')->insertOrIgnore([
                'trigger_name' => $rule->TRIGGER_NAME, 'table_name' => $rule->EVENT_OBJECT_TABLE, 'action_body' => $rule->ACTION_STATEMENT,
            ]);
        }
        foreach (DB::table('faros_uat_trigger_backups')->get() as $rule) {
            $table = $rule->table_name;
            $key = collect(Schema::getIndexes($table))->firstWhere('primary', true)['columns'] ?? [];
            if ($key === []) {
                throw new LogicException("Missing primary key for {$table} UAT evidence.");
            }
            $columns = implode(', ', array_map(fn ($col) => 'OLD.'.$this->identifier($col), $key));
            $allowed = "IS_USED_LOCK('faros_e2e_batch_lifecycle') <=> CONNECTION_ID()";
            $owned = "EXISTS (SELECT 1 FROM faros_uat_cleanup_rows r JOIN faros_uat_batches b ON b.id = r.batch_id
                WHERE b.state = 'cleaning' AND r.table_name = '{$table}' AND r.row_hash = SHA2(CONCAT_WS('|', {$columns}),256))";
            $body = rtrim(trim($rule->action_body), ';');
            $this->replace($rule, "BEGIN IF NOT (({$allowed}) AND {$owned}) THEN {$body}; END IF; END");
        }
    }

    public function down(): void
    {
        if (DB::connection()->getDatabaseName() !== self::SCHEMA) {
            return;
        }
        if (DB::table('faros_uat_batches')->where('state', '<>', 'cleaned')->exists()) {
            throw new LogicException('Clean up active UAT batches before restoring the evidence DELETE triggers.');
        }
        foreach (DB::table('faros_uat_trigger_backups')->get() as $rule) {
            $this->replace($rule, $rule->action_body);
        }
        Schema::dropIfExists('faros_uat_cleanup_rows');
        Schema::dropIfExists('faros_uat_trigger_backups');
    }

    private function replace(object $rule, string $body): void
    {
        if (! in_array($rule->table_name, self::EVIDENCE, true)) {
            throw new LogicException('Refusing to change a trigger outside the E2E cleanup allowlist.');
        }
        $name = $this->identifier($rule->trigger_name);
        $table = $this->identifier($rule->table_name);
        DB::unprepared("DROP TRIGGER IF EXISTS {$name}");
        DB::unprepared("CREATE TRIGGER {$name} BEFORE DELETE ON {$table} FOR EACH ROW {$body}");
    }

    private function identifier(string $name): string
    {
        if (! preg_match('/^[a-z0-9_]+$/D', $name)) {
            throw new LogicException('Unexpected SQL identifier.');
        }

        return chr(96).$name.chr(96);
    }
};
