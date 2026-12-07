<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('bank_accounts', function (Blueprint $t) {
            $t->id();
            $t->foreignId('company_id')->constrained()->restrictOnDelete();
            $t->foreignId('sap_data_source_id')->nullable()->constrained()->restrictOnDelete();
            $t->enum('environment', ['Testing', 'Production']);
            $t->string('bank_code', 32);
            $t->text('account_number');
            $t->char('account_hash', 64);
            $t->string('last_four', 4);
            $t->char('currency_code', 3);
            $t->string('gl_account', 64)->nullable();
            $t->boolean('is_active')->default(true);
            $t->unsignedInteger('version')->default(1);
            $t->timestamps();
            $t->unique(['company_id', 'environment', 'account_hash']);
        });
        Schema::create('mailbox_connections', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->foreignId('company_id')->constrained()->restrictOnDelete();
            $t->foreignId('bank_account_id')->constrained()->restrictOnDelete();
            $t->foreignId('actor_id')->constrained('users')->restrictOnDelete();
            $t->string('environment', 16);
            $t->string('provider', 16)->default('gmail');
            $t->text('mailbox_address');
            $t->text('allowed_senders');
            $t->longText('tokens')->nullable();
            $t->boolean('is_active')->default(false);
            $t->boolean('schedule_enabled')->default(false);
            $t->unsignedInteger('version')->default(1);
            $t->dateTime('last_fetch_at')->nullable();
            $t->timestamps();
            $t->unique('bank_account_id');
        });
        Schema::create('oauth_challenges', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->uuid('mailbox_connection_id');
            $t->foreign('mailbox_connection_id')->references('id')->on('mailbox_connections')->restrictOnDelete();
            $t->foreignId('user_id')->constrained()->restrictOnDelete();
            $t->unsignedInteger('connection_version');
            $t->char('state_hash', 64)->unique();
            $t->char('session_hash', 64);
            $t->text('verifier');
            $t->dateTime('expires_at');
            $t->dateTime('used_at')->nullable();
            $t->timestamps();
        });
        Schema::create('mail_fetch_runs', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->uuid('mailbox_connection_id');
            $t->foreign('mailbox_connection_id')->references('id')->on('mailbox_connections')->restrictOnDelete();
            $t->foreignId('company_id')->constrained()->restrictOnDelete();
            $t->foreignId('actor_id')->constrained('users')->restrictOnDelete();
            $t->string('environment', 16);
            $t->unsignedInteger('connection_version');
            $t->date('period_start');
            $t->date('period_end');
            $t->char('idempotency_key', 64);
            $t->string('status', 24)->default('queued');
            $t->unsignedInteger('processed_count')->default(0);
            $t->unsignedInteger('imported_count')->default(0);
            $t->unsignedInteger('skipped_count')->default(0);
            $t->string('error_code', 64)->nullable();
            $t->dateTime('started_at')->nullable();
            $t->dateTime('completed_at')->nullable();
            $t->timestamps();
            $t->unique(['mailbox_connection_id', 'idempotency_key'], 'mail_run_request_unique');
            $t->index(['company_id', 'environment', 'created_at']);
        });
        Schema::create('statement_imports', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->foreignId('company_id')->constrained()->restrictOnDelete();
            $t->foreignId('bank_account_id')->constrained()->restrictOnDelete();
            $t->foreignId('actor_id')->constrained('users')->restrictOnDelete();
            $t->uuid('mailbox_connection_id')->nullable();
            $t->foreign('mailbox_connection_id')->references('id')->on('mailbox_connections')->restrictOnDelete();
            $t->string('environment', 16);
            $t->string('source', 16);
            $t->char('source_message_hash', 64)->nullable();
            $t->char('source_attachment_hash', 64)->nullable();
            $t->text('original_filename');
            $t->string('format', 8);
            $t->unsignedBigInteger('size_bytes');
            $t->char('checksum', 64);
            $t->string('private_path', 255);
            $t->string('status', 24)->default('quarantined');
            $t->string('scan_status', 24)->default('pending');
            $t->char('scan_checksum', 64)->nullable();
            $t->string('error_code', 64)->nullable();
            $t->dateTime('scanned_at')->nullable();
            $t->unsignedInteger('version')->default(1);
            $t->timestamps();
            $t->unique(['bank_account_id', 'checksum'], 'import_account_checksum_unique');
            $t->index(['company_id', 'environment', 'status', 'created_at'], 'import_scope_status');
        });
        Schema::create('statement_origins', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->uuid('statement_import_id');
            $t->foreign('statement_import_id')->references('id')->on('statement_imports')->restrictOnDelete();
            $t->uuid('mailbox_connection_id')->nullable();
            $t->foreign('mailbox_connection_id')->references('id')->on('mailbox_connections')->restrictOnDelete();
            $t->foreignId('actor_id')->constrained('users')->restrictOnDelete();
            $t->string('source', 16);
            $t->char('message_hash', 64)->nullable();
            $t->char('attachment_hash', 64)->nullable();
            $t->char('provenance_key', 64)->unique();
            $t->dateTime('received_at', 6);
        });
    }

    public function down(): void
    {
        foreach (['statement_origins', 'statement_imports', 'mail_fetch_runs', 'oauth_challenges', 'mailbox_connections', 'bank_accounts'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
