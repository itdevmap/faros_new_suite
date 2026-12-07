<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('reconciliation_tasks', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->foreignId('company_id')->constrained()->restrictOnDelete();
            $t->foreignId('sap_data_source_id')->constrained()->restrictOnDelete();
            $t->foreignId('bank_account_id')->constrained()->restrictOnDelete();
            $t->string('environment', 16);
            $t->uuid('bank_match_result_id')->unique();
            $t->foreign('bank_match_result_id', 'v2_task_result_fk')->references('id')->on('bank_match_results')->restrictOnDelete();
            $t->uuid('bank_transaction_id');
            $t->foreign('bank_transaction_id', 'v2_task_tx_fk')->references('id')->on('bank_transactions')->restrictOnDelete();
            $t->foreignId('assignee_id')->nullable()->constrained('users')->restrictOnDelete();
            $t->string('reason_code', 64);
            $t->string('priority', 16);
            $t->string('state', 24);
            $t->unsignedInteger('version');
            $t->dateTime('opened_at', 6);
            $t->dateTime('due_at', 6)->nullable();
            $t->dateTime('closed_at', 6)->nullable();
            $t->char('content_hash', 64);
            $t->timestamps(6);
            $t->index(['company_id', 'environment', 'state', 'priority', 'opened_at'], 'v2_task_queue');
            $t->index(['assignee_id', 'state'], 'v2_task_assignee');
        });
        Schema::create('statement_expectation_rules', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->foreignId('company_id')->constrained()->restrictOnDelete();
            $t->foreignId('bank_account_id')->constrained()->restrictOnDelete();
            $t->foreignId('sap_data_source_id')->nullable()->constrained()->restrictOnDelete();
            $t->string('environment', 16);
            $t->foreignId('actor_id')->constrained('users')->restrictOnDelete();
            $t->unsignedInteger('version');
            $t->date('effective_from');
            $t->json('definition');
            $t->char('content_hash', 64);
            $t->dateTime('created_at', 6);
            $t->unique(['bank_account_id', 'version'], 'v2_expectation_version');
        });
        DB::unprepared("CREATE TRIGGER v2_task_d BEFORE DELETE ON reconciliation_tasks FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Exception history retained'");
        foreach (['UPDATE' => 'u', 'DELETE' => 'd'] as $operation => $suffix) {
            DB::unprepared("CREATE TRIGGER v2_expectation_{$suffix} BEFORE {$operation} ON statement_expectation_rules FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Statement expectation versions are immutable'");
        }
    }

    public function down(): void
    {
        foreach (['reconciliation_tasks', 'statement_expectation_rules'] as $table) {
            if (Schema::hasTable($table) && DB::table($table)->exists()) { throw new RuntimeException('Monitoring history retained.'); }
        }
        Schema::dropIfExists('statement_expectation_rules');
        Schema::dropIfExists('reconciliation_tasks');
    }
};
