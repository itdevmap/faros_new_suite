<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('gmail_inbox_messages', function (Blueprint $table) {
            $table->foreignId('company_id')->constrained()->restrictOnDelete();
            $table->string('environment', 16);
            $table->foreignId('sap_data_source_id')->nullable()->constrained()->restrictOnDelete();
            $table->string('document_type', 24);
            $table->index(['environment', 'company_id', 'document_type', 'received_at'], 'gmail_inbox_scope_index');
        });
    }

    public function down(): void
    {
        throw new RuntimeException('Keep the original Gmail source scope and use a forward migration.');
    }
};
