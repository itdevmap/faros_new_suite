<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('ar_analysis_runs', function(Blueprint $t) {
            $t->uuid('id')->primary(); $t->foreignId('company_id')->constrained()->restrictOnDelete(); $t->foreignId('sap_data_source_id')->constrained()->restrictOnDelete();
            $t->uuid('sap_snapshot_id');$t->foreign('sap_snapshot_id')->references('id')->on('sap_snapshots')->restrictOnDelete();
            $t->string('environment',16);$t->string('company_db',128);$t->unsignedInteger('source_version');$t->foreignId('actor_id')->constrained('users')->restrictOnDelete();
            $t->date('cutoff');$t->string('currency_code',3);$t->string('status',16);$t->char('request_key',64);$t->char('input_hash',64);$t->char('content_hash',64)->nullable();$t->longText('payload')->nullable();$t->string('reason_code',96)->nullable();$t->timestamps(6);
            $t->unique(['actor_id','request_key'],'ar_run_request');$t->index(['sap_data_source_id','cutoff','currency_code','status','created_at'],'ar_run_scope');
        });
        Schema::create('ar_document_results', function(Blueprint $t) {
            $t->uuid('id')->primary();$t->uuid('ar_analysis_run_id');$t->foreign('ar_analysis_run_id')->references('id')->on('ar_analysis_runs')->restrictOnDelete();
            $t->string('family',24);$t->string('source_key',128);$t->char('card_hash',64);$t->json('search_tokens');$t->unsignedBigInteger('document_order')->nullable();$t->date('posting_date');$t->date('due_date')->nullable();$t->string('currency_code',3);
            $t->string('matching_status',24);$t->string('sap_status',24);$t->string('evidence_status',32);$t->string('aging_bucket',16);$t->decimal('document_total',20,4)->nullable();$t->decimal('open_amount',20,4)->nullable();$t->decimal('applied_amount',20,4);$t->decimal('unapplied_amount',20,4)->nullable();$t->unsignedSmallInteger('score')->nullable();$t->char('payload_hash',64);$t->char('index_hash',64);$t->longText('payload');
            $t->unique(['ar_analysis_run_id','family','source_key'],'ar_doc_identity');$t->index(['ar_analysis_run_id','family','matching_status'],'ar_doc_status');$t->index(['ar_analysis_run_id','card_hash','currency_code'],'ar_doc_customer');$t->index(['ar_analysis_run_id','due_date'],'ar_doc_due');$t->index(['ar_analysis_run_id','posting_date'],'ar_doc_date');
        });
        Schema::create('ar_allocation_claims', function(Blueprint $t) {
            $t->uuid('id')->primary();$t->foreignId('company_id')->constrained()->restrictOnDelete();$t->foreignId('sap_data_source_id')->constrained()->restrictOnDelete();$t->string('environment',16);$t->string('company_db',128);$t->string('currency_code',3);
            $t->uuid('reconciliation_case_id');$t->foreign('reconciliation_case_id')->references('id')->on('reconciliation_cases')->restrictOnDelete();$t->uuid('ar_analysis_run_id');$t->foreign('ar_analysis_run_id')->references('id')->on('ar_analysis_runs')->restrictOnDelete();
            $t->string('payment_key',128);$t->string('invoice_key',128);$t->string('mode',24);$t->char('card_hash',64);$t->decimal('amount',20,4);$t->string('state',24);$t->unsignedInteger('version');$t->char('content_hash',64);$t->timestamps(6);
            $t->unique(['reconciliation_case_id','payment_key','invoice_key'],'ar_claim_edge');$t->index(['sap_data_source_id','currency_code','payment_key','state'],'ar_claim_supply');$t->index(['sap_data_source_id','currency_code','invoice_key','state'],'ar_claim_demand');
        });
        Schema::create('ar_exception_tasks', function(Blueprint $t) {
            $t->uuid('id')->primary();$t->foreignId('company_id')->constrained()->restrictOnDelete();$t->foreignId('sap_data_source_id')->constrained()->restrictOnDelete();$t->string('environment',16);$t->string('company_db',128);
            $t->uuid('ar_document_result_id');$t->foreign('ar_document_result_id')->references('id')->on('ar_document_results')->restrictOnDelete();$t->string('family',24);$t->string('source_key',128);$t->string('category',48);$t->string('priority',16);$t->string('state',24);$t->foreignId('assignee_id')->nullable()->constrained('users')->restrictOnDelete();$t->unsignedInteger('version');$t->longText('payload');$t->char('content_hash',64);$t->timestamps(6);
            $t->unique(['sap_data_source_id','family','source_key','category'],'ar_task_identity');$t->index(['company_id','environment','state','priority'],'ar_task_queue');$t->index(['assignee_id','state'],'ar_task_assignee');
        });
        foreach(['ar_document_results'] as $table){foreach(['UPDATE'=>'u','DELETE'=>'d'] as $operation=>$suffix){DB::unprepared("CREATE TRIGGER {$table}_{$suffix} BEFORE {$operation} ON {$table} FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Immutable AR analysis result'");}}
        DB::unprepared("CREATE TRIGGER ar_analysis_runs_u BEFORE UPDATE ON ar_analysis_runs FOR EACH ROW BEGIN IF OLD.status='completed' THEN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Completed AR analysis immutable'; END IF; END");
        foreach(['ar_analysis_runs','ar_allocation_claims','ar_exception_tasks'] as $table){DB::unprepared("CREATE TRIGGER {$table}_d BEFORE DELETE ON {$table} FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='AR history retained'");}
    }
    public function down(): void
    {
        foreach(['ar_allocation_claims','ar_exception_tasks','ar_document_results','ar_analysis_runs'] as $table){if(Schema::hasTable($table)&&DB::table($table)->exists()){throw new RuntimeException('AR history retained; forward repair only.');}}
        foreach(['ar_allocation_claims','ar_exception_tasks','ar_document_results','ar_analysis_runs'] as $table){Schema::dropIfExists($table);}
    }
};
