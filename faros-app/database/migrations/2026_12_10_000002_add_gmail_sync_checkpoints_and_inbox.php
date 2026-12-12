<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('mailbox_connections', function (Blueprint $table) {
            $table->index('bank_account_id', 'gmail_mailbox_bank_account_index');
            $table->string('history_id', 32)->nullable();
            $table->date('history_floor')->nullable();
            $table->timestamp('last_attempt_at')->nullable();
            $table->string('last_error', 64)->nullable();
            $table->string('label_id', 128)->nullable();
            $table->text('subject_filter')->nullable();
            $table->foreignId('consented_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->index(['is_active', 'schedule_enabled', 'last_attempt_at'], 'gmail_mailbox_due_index');
        });
        Schema::table('mailbox_connections', function (Blueprint $table) {
            $table->dropUnique('mailbox_connections_bank_account_id_unique');
        });
        Schema::table('mail_fetch_runs', function (Blueprint $table) {
            $table->boolean('checkpoint_sync')->default(false);
            $table->unsignedInteger('anchor_version')->nullable();
        });
        Schema::create('gmail_inbox_messages', function (Blueprint $table) {
            $table->id();
            $table->foreignUuid('mailbox_connection_id')->constrained()->restrictOnDelete();
            $table->string('message_id', 256);
            $table->string('thread_id', 256)->nullable();
            $table->text('sender');
            $table->text('subject');
            $table->dateTime('received_at');
            $table->unsignedSmallInteger('attachment_count');
            $table->string('status', 24);
            $table->timestamps();
            $table->unique(['mailbox_connection_id', 'message_id'], 'gmail_inbox_origin_unique');
            $table->index(['mailbox_connection_id', 'received_at'], 'gmail_inbox_received_index');
        });
        Schema::create('gmail_inbox_attachments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('gmail_inbox_message_id')->constrained('gmail_inbox_messages')->restrictOnDelete();
            $table->string('attachment_id', 264);
            $table->string('extension', 12)->nullable();
            $table->string('classification', 24);
            $table->string('status', 24);
            $table->string('reason', 64)->nullable();
            $table->char('checksum', 64)->nullable();
            $table->foreignUuid('statement_import_id')->nullable()->constrained()->restrictOnDelete();
            $table->foreignUuid('credit_card_statement_id')->nullable()->constrained()->restrictOnDelete();
            $table->timestamps();
            $table->unique(['gmail_inbox_message_id', 'attachment_id'], 'gmail_inbox_attachment_unique');
        });
    }

    public function down(): void
    {
        throw new RuntimeException('Keep Gmail inbox provenance and use a forward migration.');
    }
};
