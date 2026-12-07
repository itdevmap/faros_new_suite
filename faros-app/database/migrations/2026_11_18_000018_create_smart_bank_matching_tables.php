<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('bank_matching_runs', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->foreignId('company_id')->constrained()->restrictOnDelete();
            $t->foreignId('sap_data_source_id')->constrained()->restrictOnDelete();
            $t->foreignId('bank_account_id')->constrained()->restrictOnDelete();
            $t->string('environment', 16);
            $t->string('company_db', 128);
            $t->unsignedInteger('source_version');
            $t->unsignedInteger('generation');
            $t->foreignId('actor_id')->constrained('users')->restrictOnDelete();
            $t->uuid('sap_snapshot_id');
            $t->foreign('sap_snapshot_id', 'v2_match_run_sap_fk')->references('id')->on('sap_snapshots')->restrictOnDelete();
            $t->date('cutoff');
            $t->string('policy_version', 32);
            $t->json('policy');
            $t->char('content_hash', 64);
            $t->char('request_key', 64);
            $t->string('status', 24);
            $t->unsignedInteger('processed')->default(0);
            $t->unsignedInteger('total')->nullable();
            $t->string('error_code', 64)->nullable();
            $t->dateTime('started_at', 6)->nullable();
            $t->dateTime('completed_at', 6)->nullable();
            $t->timestamps(6);
            $t->unique(['actor_id', 'bank_account_id', 'request_key'], 'v2_matching_request_unique');
            $t->unique(['bank_account_id', 'generation'], 'v2_matching_generation');
            $t->index(['company_id', 'environment', 'status'], 'v2_matching_scope');
        });
        Schema::create('bank_match_results', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->uuid('bank_matching_run_id');
            $t->foreign('bank_matching_run_id', 'v2_result_run_fk')->references('id')->on('bank_matching_runs')->restrictOnDelete();
            $t->uuid('bank_transaction_id');
            $t->foreign('bank_transaction_id', 'v2_result_tx_fk')->references('id')->on('bank_transactions')->restrictOnDelete();
            $t->foreignId('company_id')->constrained()->restrictOnDelete();
            $t->foreignId('sap_data_source_id')->constrained()->restrictOnDelete();
            $t->string('environment', 16);
            $t->string('matching_status', 24);
            $t->string('reason_code', 64);
            $t->unsignedInteger('candidate_count');
            $t->longText('payload');
            $t->char('content_hash', 64);
            $t->dateTime('created_at', 6);
            $t->unique(['bank_matching_run_id', 'bank_transaction_id'], 'v2_result_identity');
            $t->index(['company_id', 'environment', 'matching_status'], 'v2_result_scope');
        });
        Schema::create('bank_match_candidates', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->uuid('bank_match_result_id');
            $t->foreign('bank_match_result_id', 'v2_candidate_result_fk')->references('id')->on('bank_match_results')->restrictOnDelete();
            $t->string('economic_key', 191);
            $t->unsignedInteger('rank');
            $t->unsignedInteger('score');
            $t->boolean('eligible');
            $t->string('document_type', 64);
            $t->longText('payload');
            $t->char('content_hash', 64);
            $t->unique(['bank_match_result_id', 'economic_key'], 'v2_candidate_economic_unique');
            $t->index(['bank_match_result_id', 'rank'], 'v2_candidate_paging');
        });
        Schema::create('bank_match_current', function (Blueprint $t) {
            $t->uuid('bank_transaction_id')->primary();
            $t->foreign('bank_transaction_id', 'v2_current_tx_fk')->references('id')->on('bank_transactions')->restrictOnDelete();
            $t->uuid('bank_match_result_id')->nullable();
            $t->foreign('bank_match_result_id', 'v2_current_result_fk')->references('id')->on('bank_match_results')->restrictOnDelete();
            $t->foreignId('company_id')->constrained()->restrictOnDelete();
            $t->foreignId('sap_data_source_id')->nullable()->constrained()->restrictOnDelete();
            $t->foreignId('bank_account_id')->constrained()->restrictOnDelete();
            $t->string('environment', 16);
            $t->string('matching_status', 24);
            $t->string('workflow_status', 24);
            $t->unsignedInteger('version');
            $t->uuid('reconciliation_case_id')->nullable();
            $t->foreign('reconciliation_case_id', 'v2_current_case_fk')->references('id')->on('reconciliation_cases')->restrictOnDelete();
            $t->uuid('reconciliation_snapshot_id')->nullable();
            $t->foreign('reconciliation_snapshot_id', 'v2_current_snapshot_fk')->references('id')->on('reconciliation_snapshots')->restrictOnDelete();
            $t->char('content_hash', 64);
            $t->timestamps(6);
            $t->index(['company_id', 'environment', 'bank_account_id', 'matching_status'], 'v2_current_scope');
        });
        Schema::create('bank_allocation_reservations', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->foreignId('company_id')->constrained()->restrictOnDelete();
            $t->foreignId('sap_data_source_id')->constrained()->restrictOnDelete();
            $t->foreignId('bank_account_id')->constrained()->restrictOnDelete();
            $t->string('environment', 16);
            $t->uuid('bank_transaction_id');
            $t->foreign('bank_transaction_id', 'v2_reservation_tx_fk')->references('id')->on('bank_transactions')->restrictOnDelete();
            $t->uuid('reconciliation_case_id')->nullable();
            $t->foreign('reconciliation_case_id', 'v2_reservation_case_fk')->references('id')->on('reconciliation_cases')->restrictOnDelete();
            $t->uuid('bank_match_result_id')->nullable();
            $t->foreign('bank_match_result_id', 'v2_reservation_result_fk')->references('id')->on('bank_match_results')->restrictOnDelete();
            $t->string('gl_key', 191);
            $t->decimal('amount', 20, 4);
            $t->char('currency_code', 3);
            $t->string('state', 24);
            $t->unsignedInteger('version');
            $t->char('content_hash', 64);
            $t->timestamps(6);
            $t->index(['sap_data_source_id', 'gl_key', 'state'], 'v2_reservation_capacity');
            $t->index(['bank_transaction_id', 'state'], 'v2_reservation_bank');
        });
        Schema::create('bank_matching_rule_versions', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->foreignId('sap_data_source_id')->constrained()->restrictOnDelete();
            $t->foreignId('creator_id')->constrained('users')->restrictOnDelete();
            $t->foreignId('publisher_id')->nullable()->constrained('users')->restrictOnDelete();
            $t->unsignedInteger('version');
            $t->json('definition');
            $t->char('content_hash', 64);
            $t->string('status', 24);
            $t->dateTime('created_at', 6);
            $t->dateTime('published_at', 6)->nullable();
            $t->unique(['sap_data_source_id', 'version'], 'v2_rule_version');
        });
        foreach (['bank_match_results' => 'v2_result', 'bank_match_candidates' => 'v2_candidate'] as $table => $prefix) {
            foreach (['UPDATE' => 'u', 'DELETE' => 'd'] as $operation => $suffix) {
                DB::unprepared("CREATE TRIGGER {$prefix}_{$suffix} BEFORE {$operation} ON {$table} FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Matching evidence is immutable'");
            }
        }
        DB::unprepared("CREATE TRIGGER v2_rules_published_u BEFORE UPDATE ON bank_matching_rule_versions FOR EACH ROW BEGIN IF OLD.status='published' THEN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Published rules are immutable'; END IF; END");
        DB::unprepared("CREATE TRIGGER v2_rules_d BEFORE DELETE ON bank_matching_rule_versions FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Matching rule history retained'");
    }

    public function down(): void
    {
        $tables = ['bank_matching_rule_versions', 'bank_allocation_reservations', 'bank_match_current', 'bank_match_candidates', 'bank_match_results', 'bank_matching_runs'];
        foreach ($tables as $table) {
            if (Schema::hasTable($table) && DB::table($table)->exists()) {
                throw new RuntimeException('Populated matching history must be retained.');
            }
        }
        foreach ($tables as $table) { Schema::dropIfExists($table); }
    }
};
