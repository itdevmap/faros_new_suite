<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('payment_api_receipts', function (Blueprint $table) {
            $table->foreignUuid('proposal_id')->primary()->constrained('z_payment_proposals')->restrictOnDelete();
            $table->foreignId('sap_data_source_id')->constrained()->restrictOnDelete();
            $table->string('module', 2);
            $table->string('request_id', 128);
            $table->string('sap_doc_entry', 20);
            $table->string('sap_doc_number', 20)->nullable();
            $table->string('sap_journal', 20)->nullable();
            $table->dateTime('confirmed_at');
            $table->char('content_hash', 64);
            $table->unique(['sap_data_source_id', 'request_id'], 'payment_receipt_request');
            $table->unique(['sap_data_source_id', 'module', 'sap_doc_entry'], 'payment_receipt_document');
            $table->index(['sap_data_source_id', 'confirmed_at'], 'payment_receipt_source_date');
        });
    }

    public function down(): void
    {
        if (DB::table('payment_api_receipts')->exists()) {
            throw new RuntimeException('Riwayat konfirmasi pembayaran wajib dipertahankan.');
        }
        Schema::dropIfExists('payment_api_receipts');
    }
};
