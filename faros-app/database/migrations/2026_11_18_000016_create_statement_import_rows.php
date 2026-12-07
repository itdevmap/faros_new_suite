<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('statement_import_rows', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->uuid('statement_parse_run_id');
            $t->foreign('statement_parse_run_id', 'v2_inventory_run_fk')->references('id')->on('statement_parse_runs')->restrictOnDelete();
            $t->uuid('statement_import_id');
            $t->foreign('statement_import_id', 'v2_inventory_import_fk')->references('id')->on('statement_imports')->restrictOnDelete();
            $t->foreignId('company_id')->constrained()->restrictOnDelete();
            $t->foreignId('bank_account_id')->constrained()->restrictOnDelete();
            $t->foreignId('sap_data_source_id')->nullable()->constrained()->restrictOnDelete();
            $t->string('environment', 16);
            $t->string('company_db', 128)->nullable();
            $t->unsignedInteger('source_row');
            $t->unsignedInteger('line_start')->nullable();
            $t->unsignedInteger('line_end')->nullable();
            $t->string('record_kind', 24);
            $t->string('disposition', 24);
            $t->string('reason_code', 64)->nullable();
            $t->char('source_checksum', 64);
            $t->char('content_hash', 64);
            $t->longText('payload');
            $t->dateTime('created_at', 6);
            $t->unique(['statement_parse_run_id', 'source_row'], 'v2_inventory_record_unique');
            $t->index(['company_id', 'environment', 'bank_account_id', 'statement_parse_run_id'], 'v2_inventory_scope');
            $t->index(['statement_parse_run_id', 'record_kind', 'disposition'], 'v2_inventory_counts');
        });
        foreach (['UPDATE' => 'u', 'DELETE' => 'd'] as $operation => $suffix) {
            DB::unprepared("CREATE TRIGGER v2_import_row_{$suffix} BEFORE {$operation} ON statement_import_rows FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Import row evidence is immutable'");
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('statement_import_rows') && DB::table('statement_import_rows')->exists()) {
            throw new RuntimeException('Populated import evidence must be retained.');
        }
        Schema::dropIfExists('statement_import_rows');
    }
};
