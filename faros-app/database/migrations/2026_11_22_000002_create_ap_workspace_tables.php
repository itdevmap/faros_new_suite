<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('ap_analysis_runs', function(Blueprint $t) {
            $t->uuid('id')->primary(); $t->foreignId('company_id')->constrained()->restrictOnDelete(); $t->foreignId('sap_data_source_id')->constrained()->restrictOnDelete();
            $t->uuid('sap_snapshot_id');$t->foreign('sap_snapshot_id')->references('id')->on('sap_snapshots')->restrictOnDelete();
            $t->string('environment',16);$t->string('company_db',128);$t->unsignedInteger('source_version');$t->foreignId('actor_id')->constrained('users')->restrictOnDelete();
            $t->date('cutoff');$t->string('currency_code',3);$t->string('status',16);$t->char('request_key',64);$t->char('input_hash',64);$t->char('content_hash',64)->nullable();$t->longText('payload')->nullable();$t->string('reason_code',96)->nullable();$t->timestamps(6);
            $t->unique(['actor_id','request_key'],'ap_run_request');$t->index(['sap_data_source_id','cutoff','currency_code','status','created_at'],'ap_run_scope');
        });
        Schema::create('ap_document_results', function(Blueprint $t) {
            $t->uuid('id')->primary();$t->uuid('ap_analysis_run_id');$t->foreign('ap_analysis_run_id')->references('id')->on('ap_analysis_runs')->restrictOnDelete();
            $t->string('family',24);$t->string('source_key',128);$t->char('card_hash',64);$t->json('search_tokens');$t->unsignedBigInteger('document_order')->nullable();$t->date('posting_date');$t->date('due_date')->nullable();$t->string('currency_code',3);
            $t->string('matching_status',24);$t->string('sap_status',24);$t->string('evidence_status',32);$t->string('aging_bucket',16);$t->decimal('document_total',20,4)->nullable();$t->decimal('open_amount',20,4)->nullable();$t->decimal('applied_amount',20,4);$t->decimal('unapplied_amount',20,4)->nullable();$t->unsignedSmallInteger('score')->nullable();$t->char('payload_hash',64);$t->char('index_hash',64);$t->longText('payload');
            $t->unique(['ap_analysis_run_id','family','source_key'],'ap_doc_identity');$t->index(['ap_analysis_run_id','family','matching_status'],'ap_doc_status');$t->index(['ap_analysis_run_id','card_hash','currency_code'],'ap_doc_supplier');$t->index(['ap_analysis_run_id','due_date'],'ap_doc_due');$t->index(['ap_analysis_run_id','posting_date'],'ap_doc_date');$t->index(['ap_analysis_run_id','id'],'ap_doc_run_scan');
        });
        Schema::create('ap_allocation_claims', function(Blueprint $t) {
            $t->uuid('id')->primary();$t->foreignId('company_id')->constrained()->restrictOnDelete();$t->foreignId('sap_data_source_id')->constrained()->restrictOnDelete();$t->string('environment',16);$t->string('company_db',128);$t->string('currency_code',3);
            $t->uuid('reconciliation_case_id');$t->foreign('reconciliation_case_id')->references('id')->on('reconciliation_cases')->restrictOnDelete();$t->uuid('ap_analysis_run_id');$t->foreign('ap_analysis_run_id')->references('id')->on('ap_analysis_runs')->restrictOnDelete();
            $t->string('payment_key',128);$t->string('invoice_key',128);$t->string('mode',24);$t->char('card_hash',64);$t->decimal('amount',20,4);$t->string('state',24);$t->unsignedInteger('version');$t->char('content_hash',64);$t->timestamps(6);
            $t->unique(['reconciliation_case_id','payment_key','invoice_key'],'ap_claim_edge');$t->index(['sap_data_source_id','currency_code','payment_key','state'],'ap_claim_supply');$t->index(['sap_data_source_id','currency_code','invoice_key','state'],'ap_claim_demand');
        });
        Schema::create('ap_exception_tasks', function(Blueprint $t) {
            $t->uuid('id')->primary();$t->foreignId('company_id')->constrained()->restrictOnDelete();$t->foreignId('sap_data_source_id')->constrained()->restrictOnDelete();$t->string('environment',16);$t->string('company_db',128);
            $t->uuid('ap_document_result_id');$t->foreign('ap_document_result_id')->references('id')->on('ap_document_results')->restrictOnDelete();$t->string('family',24);$t->string('source_key',128);$t->string('category',48);$t->string('priority',16);$t->string('state',24);$t->foreignId('assignee_id')->nullable()->constrained('users')->restrictOnDelete();$t->unsignedInteger('version');$t->longText('payload');$t->char('content_hash',64);$t->timestamps(6);
            $t->unique(['sap_data_source_id','family','source_key','category'],'ap_task_identity');$t->index(['company_id','environment','state','priority'],'ap_task_queue');$t->index(['assignee_id','state'],'ap_task_assignee');
        });
        foreach(['ap_document_results'] as $table){foreach(['UPDATE'=>'u','DELETE'=>'d'] as $operation=>$suffix){DB::unprepared("CREATE TRIGGER {$table}_{$suffix} BEFORE {$operation} ON {$table} FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Immutable AP analysis result'");}}
        DB::unprepared("CREATE TRIGGER ap_analysis_runs_u BEFORE UPDATE ON ap_analysis_runs FOR EACH ROW BEGIN IF OLD.status='completed' THEN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Completed AP analysis immutable'; END IF; END");
        foreach(['ap_analysis_runs','ap_allocation_claims','ap_exception_tasks'] as $table){DB::unprepared("CREATE TRIGGER {$table}_d BEFORE DELETE ON {$table} FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='AP history retained'");}
    }
    public function down(): void
    {
        if(DB::table('sap_sync_runs')->where('coverage_mode','ap_open_items')->exists()){throw new RuntimeException('AP source history retained; forward repair only.');}
        foreach(['ap_allocation_claims','ap_exception_tasks','ap_document_results','ap_analysis_runs'] as $table){if(Schema::hasTable($table)&&DB::table($table)->exists()){throw new RuntimeException('AP history retained; forward repair only.');}}
        foreach(['ap_allocation_claims','ap_exception_tasks','ap_document_results','ap_analysis_runs'] as $table){Schema::dropIfExists($table);}
    }
};
