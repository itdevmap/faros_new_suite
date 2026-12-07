<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('ar_document_results', function (Blueprint $table) {
            $table->index(['ar_analysis_run_id', 'id'], 'ar_doc_run_scan');
        });
    }

    public function down(): void
    {
        Schema::table('ar_document_results', function (Blueprint $table) {
            $table->dropIndex('ar_doc_run_scan');
        });
    }
};
