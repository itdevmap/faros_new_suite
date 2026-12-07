<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('statement_parse_runs', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->uuid('statement_import_id');
            $t->foreign('statement_import_id')->references('id')->on('statement_imports')->restrictOnDelete();
            $t->foreignId('actor_id')->constrained('users')->restrictOnDelete();
            $t->char('source_checksum', 64);
            $t->char('idempotency_key', 64);
            $t->json('mapping');
            $t->string('status', 24)->default('queued');
            $t->string('engine', 32)->nullable();
            $t->string('parser_version', 32)->default('faros-parser-v1');
            $t->longText('result')->nullable();
            $t->char('result_hash', 64)->nullable();
            $t->unsignedInteger('pages_done')->default(0);
            $t->unsignedInteger('pages_total')->nullable();
            $t->string('error_code', 64)->nullable();
            $t->dateTime('started_at')->nullable();
            $t->dateTime('completed_at')->nullable();
            $t->timestamps();
            $t->unique(['statement_import_id', 'idempotency_key'], 'parse_request_unique');
            $t->index(['status', 'updated_at']);
        });
        Schema::create('bank_statements', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->uuid('statement_parse_run_id')->unique();
            $t->foreign('statement_parse_run_id')->references('id')->on('statement_parse_runs')->restrictOnDelete();
            $t->uuid('statement_import_id');
            $t->foreign('statement_import_id')->references('id')->on('statement_imports')->restrictOnDelete();
            $t->uuid('approved_import_id')->nullable()->unique();
            $t->foreign('approved_import_id')->references('id')->on('statement_imports')->restrictOnDelete();
            $t->foreignId('company_id')->constrained()->restrictOnDelete();
            $t->foreignId('bank_account_id')->constrained()->restrictOnDelete();
            $t->string('environment', 16);
            $t->char('source_checksum', 64);
            $t->date('period_start')->nullable();
            $t->date('period_end')->nullable();
            $t->char('currency_code', 3)->nullable();
            $t->decimal('opening_balance', 20, 4)->nullable();
            $t->decimal('closing_balance', 20, 4)->nullable();
            $t->longText('normalized_rows');
            $t->json('source_checks');
            $t->string('evidence_status', 32)->default('incomplete');
            $t->foreignId('maker_id')->constrained('users')->restrictOnDelete();
            $t->foreignId('reviewer_id')->nullable()->constrained('users')->restrictOnDelete();
            $t->foreignId('approver_id')->nullable()->constrained('users')->restrictOnDelete();
            $t->string('status', 24)->default('draft');
            $t->unsignedInteger('version')->default(1);
            $t->dateTime('submitted_at')->nullable();
            $t->dateTime('reviewed_at')->nullable();
            $t->dateTime('approved_at')->nullable();
            $t->timestamps();
            $t->index(['company_id', 'environment', 'status', 'period_end'], 'statement_scope_status');
            $t->index(['bank_account_id', 'period_start', 'period_end'], 'statement_account_period');
        });
        Schema::create('statement_corrections', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->uuid('bank_statement_id');
            $t->foreign('bank_statement_id')->references('id')->on('bank_statements')->restrictOnDelete();
            $t->foreignId('actor_id')->constrained('users')->restrictOnDelete();
            $t->unsignedInteger('version');
            $t->string('reason_code', 40);
            $t->longText('before_data');
            $t->longText('after_data');
            $t->char('change_hash', 64);
            $t->dateTime('occurred_at', 6);
            $t->unique(['bank_statement_id', 'version']);
        });
        Schema::create('statement_approvals', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->uuid('bank_statement_id');
            $t->foreign('bank_statement_id')->references('id')->on('bank_statements')->restrictOnDelete();
            $t->foreignId('actor_id')->constrained('users')->restrictOnDelete();
            $t->string('action', 24);
            $t->unsignedInteger('version');
            $t->char('source_checksum', 64);
            $t->dateTime('occurred_at', 6);
            $t->unique(['bank_statement_id', 'version']);
        });
        Schema::create('approved_statement_snapshots', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->uuid('bank_statement_id')->unique();
            $t->foreign('bank_statement_id')->references('id')->on('bank_statements')->restrictOnDelete();
            $t->foreignId('company_id')->constrained()->restrictOnDelete();
            $t->foreignId('bank_account_id')->constrained()->restrictOnDelete();
            $t->string('environment', 16);
            $t->unsignedInteger('version');
            $t->unsignedInteger('request_version');
            $t->date('period_start');
            $t->date('period_end');
            $t->char('currency_code', 3);
            $t->char('source_checksum', 64);
            $t->char('content_hash', 64);
            $t->longText('payload');
            $t->foreignId('maker_id')->constrained('users')->restrictOnDelete();
            $t->foreignId('reviewer_id')->constrained('users')->restrictOnDelete();
            $t->foreignId('approver_id')->constrained('users')->restrictOnDelete();
            $t->dateTime('approved_at', 6);
            $t->index(['bank_account_id', 'period_start', 'period_end'], 'approved_statement_period');
        });
        Schema::create('bank_transactions', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->foreignId('company_id')->constrained()->restrictOnDelete();
            $t->foreignId('bank_account_id')->constrained()->restrictOnDelete();
            $t->string('environment', 16);
            $t->uuid('approved_statement_snapshot_id');
            $t->foreign('approved_statement_snapshot_id')->references('id')->on('approved_statement_snapshots')->restrictOnDelete();
            $t->date('transaction_date');
            $t->char('currency_code', 3);
            $t->text('reference');
            $t->text('description');
            $t->char('reference_hash', 64);
            $t->char('native_id_hash', 64)->nullable();
            $t->char('fingerprint', 64);
            $t->decimal('debit_amount', 20, 4);
            $t->decimal('credit_amount', 20, 4);
            $t->decimal('running_balance', 20, 4);
            $t->unique(['bank_account_id', 'fingerprint']);
            $t->index(['company_id', 'environment', 'bank_account_id', 'transaction_date'], 'bank_tx_scope_date');
        });
        Schema::create('statement_transaction_links', function (Blueprint $t) {
            $t->uuid('approved_statement_snapshot_id');
            $t->foreign('approved_statement_snapshot_id', 'statement_link_snapshot_fk')->references('id')->on('approved_statement_snapshots')->restrictOnDelete();
            $t->unsignedInteger('source_row');
            $t->uuid('bank_transaction_id');
            $t->foreign('bank_transaction_id')->references('id')->on('bank_transactions')->restrictOnDelete();
            $t->primary(['approved_statement_snapshot_id', 'source_row'], 'statement_row_link_pk');
            $t->unique(['approved_statement_snapshot_id', 'bank_transaction_id'], 'statement_canonical_link_unique');
        });
        foreach (['statement_corrections', 'statement_approvals', 'approved_statement_snapshots', 'bank_transactions', 'statement_transaction_links'] as $table) {
            foreach (['UPDATE', 'DELETE'] as $verb) {
                DB::unprepared('CREATE TRIGGER '.$table.'_no_'.strtolower($verb).' BEFORE '.$verb.' ON '.$table." FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Approved evidence and history are immutable'");
            }
        }
        DB::unprepared("CREATE TRIGGER statement_parse_runs_completed BEFORE UPDATE ON statement_parse_runs FOR EACH ROW BEGIN IF OLD.status = 'completed' THEN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Completed parsing evidence is immutable'; END IF; END");
        DB::unprepared("CREATE TRIGGER statement_parse_runs_no_delete BEFORE DELETE ON statement_parse_runs FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Parsing history is retained'");
        DB::unprepared("CREATE TRIGGER bank_statements_approved BEFORE UPDATE ON bank_statements FOR EACH ROW BEGIN IF OLD.status = 'approved' THEN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Approved statement is immutable'; END IF; END");
    }

    public function down(): void
    {
        foreach (['statement_transaction_links', 'bank_transactions', 'approved_statement_snapshots', 'statement_approvals', 'statement_corrections', 'bank_statements', 'statement_parse_runs'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
