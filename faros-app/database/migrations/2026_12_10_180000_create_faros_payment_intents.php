<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('faros_payment_intents', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('bank_transaction_id')->unique()->constrained('bank_transactions')->restrictOnDelete();
            $table->foreignUuid('reconciliation_case_id')->unique()->constrained('reconciliation_cases')->restrictOnDelete();
            $table->foreignUuid('handoff_event_id')->constrained('audit_events')->restrictOnDelete();
            $table->foreignId('company_id')->constrained()->restrictOnDelete();
            $table->foreignId('sap_data_source_id')->constrained()->restrictOnDelete();
            $table->string('environment', 16);
            $table->string('company_db', 128);
            $table->unsignedInteger('source_version');
            $table->string('payment_type', 16);
            $table->string('integration_mode', 8);
            $table->string('status', 32);
            $table->longText('payload');
            $table->char('payload_hash', 64);
            $table->foreignId('requested_by')->constrained('users')->restrictOnDelete();
            $table->foreignId('approved_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->unsignedInteger('attempt_count')->default(0);
            $table->string('provider_doc_entry', 32)->nullable();
            $table->string('provider_doc_num', 32)->nullable();
            $table->dateTime('confirmed_at', 6)->nullable();
            $table->timestamps(6);
            $table->index(['sap_data_source_id', 'environment', 'status'], 'payment_intent_source_status');
        });
        Schema::create('faros_payment_attempts', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('payment_intent_id')->constrained('faros_payment_intents')->restrictOnDelete();
            $table->unsignedInteger('sequence');
            $table->string('status', 32);
            $table->string('reason_code', 64)->nullable();
            $table->char('response_hash', 64)->nullable();
            $table->timestamps(6);
            $table->unique(['payment_intent_id', 'sequence'], 'payment_attempt_identity');
        });
    }

    public function down(): void
    {
        if (DB::table('faros_payment_intents')->exists()) {
            throw new RuntimeException('Payment history must be retained. Disable the feature instead.');
        }
        Schema::dropIfExists('faros_payment_attempts');
        Schema::dropIfExists('faros_payment_intents');
    }
};
