<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('credit_card_statements', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignId('credit_card_account_id')->constrained()->restrictOnDelete();
            $table->foreignId('bank_id')->constrained()->restrictOnDelete();
            $table->foreignId('company_id')->constrained()->restrictOnDelete();
            $table->foreignId('sap_data_source_id')->nullable()->constrained()->restrictOnDelete();
            $table->unsignedInteger('source_version')->nullable();
            $table->string('company_db', 128)->nullable();
            $table->foreignId('maker_id')->constrained('users')->restrictOnDelete();
            $table->foreignId('reviewer_id')->nullable()->constrained('users')->restrictOnDelete();
            $table->enum('environment', ['Testing', 'Production']);
            $table->char('currency_code', 3);
            $table->string('issuer_code', 32);
            $table->char('last_four', 4);
            $table->char('source_checksum', 64);
            $table->char('origin_key', 64)->nullable()->unique();
            $table->string('origin', 12);
            $table->string('format', 4);
            $table->longText('source_evidence');
            $table->uuid('intake_audit_id');
            $table->foreign('intake_audit_id')->references('id')->on('audit_events')->restrictOnDelete();
            $table->uuid('parse_run_id')->nullable();
            foreach (['period_start', 'period_end', 'printed_at', 'due_at'] as $date) {
                $table->date($date)->nullable();
            }
            foreach (['previous_balance', 'total_payment', 'total_purchase', 'total_fees', 'statement_balance', 'minimum_payment'] as $amount) {
                $table->decimal($amount, 20, 4)->nullable();
            }
            $table->json('issues')->nullable();
            $table->char('content_hash', 64)->nullable();
            $table->uuid('content_audit_id')->nullable();
            $table->string('status', 24)->default('ready');
            $table->unsignedInteger('version')->default(1);
            $table->timestamps();
            $table->unique(['credit_card_account_id', 'source_checksum'], 'card_statement_checksum');
            $table->index(['company_id', 'environment', 'sap_data_source_id', 'status'], 'card_statement_scope');
            $table->index(['credit_card_account_id', 'period_start', 'period_end'], 'card_statement_period');
        });

        Schema::create('credit_card_parse_runs', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('credit_card_statement_id')->constrained()->restrictOnDelete();
            $table->foreignId('actor_id')->constrained('users')->restrictOnDelete();
            $table->string('status', 16);
            $table->string('error_code', 64)->nullable();
            $table->timestamps();
        });

        Schema::create('credit_card_transactions', function (Blueprint $table) {
            $table->id();
            $table->foreignUuid('credit_card_statement_id')->constrained()->restrictOnDelete();
            $table->unsignedInteger('source_row');
            $table->unsignedSmallInteger('source_page');
            $table->date('transaction_date')->nullable();
            $table->date('posting_date')->nullable();
            $table->string('description', 200)->nullable();
            $table->string('reference', 80)->nullable();
            $table->string('type', 20);
            $table->decimal('amount', 20, 4)->nullable();
            $table->char('currency', 3)->nullable();
            $table->unique(['credit_card_statement_id', 'source_row'], 'credit_card_source_row');
        });

        Schema::create('approved_credit_card_snapshots', function (Blueprint $table) {
            $table->foreignUuid('credit_card_statement_id')->primary()->constrained()->restrictOnDelete();
            $table->foreignId('approver_id')->constrained('users')->restrictOnDelete();
            $table->char('checksum', 64);
            $table->uuid('audit_event_id');
            $table->foreign('audit_event_id')->references('id')->on('audit_events')->restrictOnDelete();
            $table->timestamp('approved_at');
        });

        Schema::table('mailbox_connections', function (Blueprint $table) {
            $table->foreignId('credit_card_account_id')->nullable()->constrained()->restrictOnDelete();
        });

        Schema::table('mail_fetch_runs', function (Blueprint $table) {
            $table->string('document_type', 24)->default('bank_statement');
        });

        Schema::table('approval_policy_bindings', function (Blueprint $table) {
            $table->foreignUuid('credit_card_statement_id')->nullable()
                ->constrained()->restrictOnDelete();
            $table->unique(['credit_card_statement_id', 'company_id'], 'approval_bound_credit_card');
        });
        DB::statement('ALTER TABLE approval_policy_bindings DROP CHECK approval_binding_one_subject, ADD CONSTRAINT approval_binding_one_subject CHECK ((reconciliation_case_id IS NOT NULL) + (cash_workflow_id IS NOT NULL) + (bank_statement_id IS NOT NULL) + (credit_card_statement_id IS NOT NULL) = 1)');

        foreach (['UPDATE' => 'u', 'DELETE' => 'd'] as $verb => $suffix) {
            DB::unprepared("CREATE TRIGGER approved_card_{$suffix} BEFORE {$verb} ON approved_credit_card_snapshots FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Approved card snapshot is immutable'");
        }
        DB::unprepared("CREATE TRIGGER card_statement_u BEFORE UPDATE ON credit_card_statements FOR EACH ROW BEGIN IF OLD.status = 'approved' OR NOT (OLD.source_evidence <=> NEW.source_evidence) OR NOT (OLD.source_checksum <=> NEW.source_checksum) OR NOT (OLD.intake_audit_id <=> NEW.intake_audit_id) OR NOT (OLD.credit_card_account_id <=> NEW.credit_card_account_id) OR NOT (OLD.bank_id <=> NEW.bank_id) OR NOT (OLD.company_id <=> NEW.company_id) OR NOT (OLD.sap_data_source_id <=> NEW.sap_data_source_id) OR NOT (OLD.source_version <=> NEW.source_version) OR NOT (OLD.company_db <=> NEW.company_db) OR NOT (OLD.environment <=> NEW.environment) OR NOT (OLD.issuer_code <=> NEW.issuer_code) OR NOT (OLD.currency_code <=> NEW.currency_code) OR NOT (OLD.last_four <=> NEW.last_four) OR NOT (OLD.maker_id <=> NEW.maker_id) OR NOT (OLD.origin_key <=> NEW.origin_key) OR NOT (OLD.origin <=> NEW.origin) OR NOT (OLD.format <=> NEW.format) THEN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Card evidence is immutable'; END IF; END");
        foreach (['INSERT' => 'NEW', 'UPDATE' => 'OLD', 'DELETE' => 'OLD'] as $verb => $row) {
            DB::unprepared('CREATE TRIGGER card_transaction_'.strtolower($verb)." BEFORE {$verb} ON credit_card_transactions FOR EACH ROW BEGIN IF (SELECT status FROM credit_card_statements WHERE id = {$row}.credit_card_statement_id) = 'approved'".($verb === 'UPDATE' ? ' OR NOT (OLD.credit_card_statement_id <=> NEW.credit_card_statement_id)' : '')." THEN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Approved card transactions are immutable'; END IF; END");
        }
    }

    public function down(): void
    {
        throw new RuntimeException('Retain credit card evidence and use a forward migration.');
    }
};
