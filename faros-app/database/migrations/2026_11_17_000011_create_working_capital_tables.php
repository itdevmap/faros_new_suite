<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('cash_workflows', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->string('kind', 16);
            $t->foreignId('company_id')->constrained()->restrictOnDelete();
            $t->foreignId('counterparty_company_id')->nullable()->constrained('companies')->restrictOnDelete();
            $t->foreignId('bank_account_id')->constrained()->restrictOnDelete();
            $t->foreignId('sap_data_source_id')->constrained()->restrictOnDelete();
            $t->string('environment', 16);
            $t->string('company_db', 128);
            $t->char('currency_code', 3);
            $t->date('week_start');
            $t->date('cutoff');
            $t->unsignedInteger('revision');
            $t->uuid('revision_of_id')->nullable();
            $t->foreign('revision_of_id')->references('id')->on('cash_workflows')->restrictOnDelete();
            $t->foreignId('maker_id')->constrained('users')->restrictOnDelete();
            $t->foreignId('reviewer_id')->nullable()->constrained('users')->restrictOnDelete();
            $t->foreignId('approver_id')->nullable()->constrained('users')->restrictOnDelete();
            $t->string('status', 24)->default('draft');
            $t->unsignedInteger('version')->default(1);
            $t->longText('payload');
            $t->char('content_hash', 64);
            $t->char('request_key', 64);
            $t->timestamps(6);
            $t->unique(['maker_id', 'request_key'], 'cash_workflow_request_unique');
            $t->unique(['bank_account_id', 'kind', 'week_start', 'revision'], 'cash_workflow_revision_unique');
            $t->index(['company_id', 'environment', 'kind', 'week_start'], 'cash_workflow_scope');
        });
        Schema::create('cash_snapshots', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->foreignUuid('cash_workflow_id')->unique()->constrained()->restrictOnDelete();
            $t->string('kind', 16);
            $t->foreignId('company_id')->constrained()->restrictOnDelete();
            $t->foreignId('counterparty_company_id')->nullable()->constrained('companies')->restrictOnDelete();
            $t->foreignId('bank_account_id')->constrained()->restrictOnDelete();
            $t->foreignId('sap_data_source_id')->constrained()->restrictOnDelete();
            $t->string('environment', 16);
            $t->string('company_db', 128);
            $t->char('currency_code', 3);
            $t->date('week_start');
            $t->date('cutoff');
            $t->unsignedInteger('revision');
            $t->foreignId('approver_id')->constrained('users')->restrictOnDelete();
            $t->longText('payload');
            $t->char('content_hash', 64);
            $t->dateTime('approved_at', 6);
            $t->index(['company_id', 'environment', 'kind', 'week_start'], 'cash_snapshot_scope');
        });
        Schema::create('cash_plan_lines', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->foreignUuid('cash_workflow_id')->constrained()->restrictOnDelete();
            $t->foreignUuid('reconciliation_snapshot_id')->constrained()->restrictOnDelete();
            $t->foreignId('sap_data_source_id')->constrained()->restrictOnDelete();
            $t->string('module', 2);
            $t->string('invoice_key', 128);
            $t->decimal('amount', 20, 4);
            $t->date('expected_date');
            $t->unsignedTinyInteger('probability');
            $t->string('priority', 16);
            $t->unique(['cash_workflow_id', 'module', 'invoice_key'], 'cash_plan_document_unique');
            $t->index(['sap_data_source_id', 'module', 'invoice_key'], 'cash_plan_capacity');
        });
        Schema::create('cash_actual_classifications', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->foreignUuid('cash_snapshot_id')->constrained()->restrictOnDelete();
            $t->foreignUuid('bank_transaction_id')->constrained()->restrictOnDelete();
            $t->unique(['bank_transaction_id', 'cash_snapshot_id'], 'cash_actual_version_unique');
            $t->foreignId('company_id')->constrained()->restrictOnDelete();
            $t->foreignId('sap_data_source_id')->constrained()->restrictOnDelete();
            $t->string('environment', 16);
            $t->string('company_db', 128);
            $t->char('currency_code', 3);
            $t->string('category', 24);
            $t->decimal('amount', 20, 4);
        });
        Schema::create('cash_reports', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->foreignId('creator_id')->constrained('users')->restrictOnDelete();
            $t->string('environment', 16);
            $t->char('currency_code', 3);
            $t->date('cutoff');
            $t->date('as_of');
            $t->unsignedTinyInteger('weeks');
            $t->json('company_ids');
            $t->longText('payload');
            $t->char('content_hash', 64);
            $t->char('request_key', 64);
            $t->dateTime('captured_at', 6);
            $t->unique(['creator_id', 'request_key'], 'cash_report_request_unique');
            $t->index(['environment', 'currency_code', 'cutoff']);
        });
        foreach (['cash_snapshots', 'cash_plan_lines', 'cash_actual_classifications', 'cash_reports'] as $table) {
            foreach (['UPDATE', 'DELETE'] as $verb) {
                DB::unprepared('CREATE TRIGGER '.$table.'_no_'.strtolower($verb).' BEFORE '.$verb.' ON '.$table." FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Cash evidence is immutable'");
            }
        }
        DB::unprepared("CREATE TRIGGER cash_workflows_guard_update BEFORE UPDATE ON cash_workflows FOR EACH ROW BEGIN IF OLD.status = 'approved' OR NOT (OLD.payload <=> NEW.payload) OR OLD.content_hash <> NEW.content_hash OR OLD.company_id <> NEW.company_id OR NOT (OLD.counterparty_company_id <=> NEW.counterparty_company_id) OR OLD.bank_account_id <> NEW.bank_account_id OR OLD.sap_data_source_id <> NEW.sap_data_source_id OR OLD.environment <> NEW.environment OR OLD.company_db <> NEW.company_db OR OLD.currency_code <> NEW.currency_code OR OLD.kind <> NEW.kind OR OLD.week_start <> NEW.week_start OR OLD.cutoff <> NEW.cutoff OR OLD.revision <> NEW.revision OR NOT (OLD.revision_of_id <=> NEW.revision_of_id) OR OLD.maker_id <> NEW.maker_id OR OLD.request_key <> NEW.request_key THEN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Cash input and approved workflow are immutable'; END IF; END");
        DB::unprepared("CREATE TRIGGER cash_workflows_no_delete BEFORE DELETE ON cash_workflows FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Cash workflow history is retained'");
    }

    public function down(): void
    {
        foreach (['cash_reports', 'cash_actual_classifications', 'cash_plan_lines', 'cash_snapshots', 'cash_workflows'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
