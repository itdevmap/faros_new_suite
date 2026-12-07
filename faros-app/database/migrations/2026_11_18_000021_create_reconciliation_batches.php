<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('reconciliation_batches', function (Blueprint $t) {
            $t->uuid('id')->primary(); $t->foreignId('company_id')->constrained()->restrictOnDelete();
            $t->foreignId('sap_data_source_id')->constrained()->restrictOnDelete(); $t->string('environment', 16); $t->string('company_db', 128);
            $t->foreignId('actor_id')->constrained('users')->restrictOnDelete(); $t->string('module',16); $t->string('action',16);
            $t->char('request_key',64); $t->char('content_hash',64); $t->longText('payload'); $t->string('status',24);
            $t->unsignedInteger('total'); $t->unsignedInteger('processed')->default(0); $t->timestamps(6);
            $t->unique(['actor_id','request_key'],'v2_batch_request'); $t->index(['company_id','sap_data_source_id','environment','created_at'],'v2_batch_scope');
        });
        Schema::create('reconciliation_batch_items', function (Blueprint $t) {
            $t->uuid('id')->primary(); $t->uuid('reconciliation_batch_id'); $t->foreign('reconciliation_batch_id','v2_batch_item_batch')->references('id')->on('reconciliation_batches')->restrictOnDelete();
            $t->uuid('reconciliation_case_id'); $t->foreign('reconciliation_case_id','v2_batch_item_case')->references('id')->on('reconciliation_cases')->restrictOnDelete();
            $t->unsignedInteger('expected_version'); $t->string('status',24); $t->string('reason_code',96)->nullable(); $t->uuid('snapshot_id')->nullable();
            $t->char('result_hash',64)->nullable(); $t->timestamps(6); $t->unique(['reconciliation_batch_id','reconciliation_case_id'],'v2_batch_case');
        });
        foreach (['bank_matching_runs','bank_match_current','bank_allocation_reservations','reconciliation_batches','reconciliation_batch_items'] as $n=>$table) {
            DB::unprepared("CREATE TRIGGER v2_retained_{$n} BEFORE DELETE ON {$table} FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='V2 history must be retained'");
        }
        DB::unprepared("CREATE TRIGGER v2_batch_item_final BEFORE UPDATE ON reconciliation_batch_items FOR EACH ROW BEGIN IF OLD.status IN ('succeeded','failed','skipped') THEN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Batch item result is immutable'; END IF; END");
    }
    public function down(): void
    {
        foreach (['reconciliation_batches','reconciliation_batch_items'] as $table) { if (DB::table($table)->exists()) { throw new RuntimeException('Retain populated batch history.'); } }
        foreach (range(0,4) as $n) { DB::unprepared("DROP TRIGGER IF EXISTS v2_retained_{$n}"); }
        Schema::dropIfExists('reconciliation_batch_items'); Schema::dropIfExists('reconciliation_batches');
    }
};
