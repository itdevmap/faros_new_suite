<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('z_payment_proposals', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignId('company_id')->constrained()->restrictOnDelete();
            $table->foreignId('sap_data_source_id')->constrained()->restrictOnDelete();
            $table->foreignId('bank_account_id')->constrained()->restrictOnDelete();
            $table->foreignUuid('sap_snapshot_id')->constrained()->restrictOnDelete();
            $table->string('company_db', 128);
            $table->string('environment', 16);
            $table->string('module', 2);
            $table->string('invoice_key', 24);
            $table->date('period_start');
            $table->date('cutoff');
            $table->string('status', 16);
            $table->unsignedInteger('version');
            $table->foreignId('maker_id')->constrained('users')->restrictOnDelete();
            $table->foreignId('reviewer_id')->nullable()->constrained('users')->restrictOnDelete();
            $table->foreignId('approver_id')->nullable()->constrained('users')->restrictOnDelete();
            $table->longText('payload');
            $table->char('content_hash', 64);
            $table->timestamps();
            $table->index(['bank_account_id', 'created_at'], 'z_payment_account_history');
        });
        Schema::create('z_payment_claims', function (Blueprint $table) {
            $table->foreignId('sap_data_source_id')->constrained()->restrictOnDelete();
            $table->string('claim_key', 100);
            $table->foreignUuid('proposal_id')->constrained('z_payment_proposals')->restrictOnDelete();
            $table->primary(['sap_data_source_id', 'claim_key']);
        });
    }

    public function down(): void
    {
        if (DB::table('z_payment_proposals')->exists()) {
            throw new RuntimeException('Riwayat usulan pembayaran harus dipertahankan.');
        }
        Schema::dropIfExists('z_payment_claims');
        Schema::dropIfExists('z_payment_proposals');
    }
};
