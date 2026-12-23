<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sap_document_versions', function (Blueprint $t) {
            $t->char('id', 64)->primary();
            $t->char('document_id', 64)->index();
            $t->char('version_hash', 64);
            $t->unsignedBigInteger('source_row_id');
            $t->foreign('source_row_id')->references('id')->on('sap_snapshot_rows')->restrictOnDelete();
            $t->timestamp('created_at', 6);
            $t->unique(['document_id', 'version_hash'], 'sap_document_version_unique');
        });
        Schema::create('sap_current_documents', function (Blueprint $t) {
            $t->char('id', 64)->primary();
            $t->foreignId('company_id')->constrained()->restrictOnDelete();
            $t->foreignId('sap_data_source_id')->constrained()->restrictOnDelete();
            $t->string('environment', 16);
            $t->string('company_db', 128);
            $t->unsignedInteger('source_version');
            $t->string('object_type', 64);
            $t->string('source_key', 191);
            $t->date('posting_date')->nullable();
            $t->char('document_version_id', 64);
            $t->foreign('document_version_id')->references('id')->on('sap_document_versions')->restrictOnDelete();
            $t->uuid('last_snapshot_id');
            $t->foreign('last_snapshot_id')->references('id')->on('sap_snapshots')->restrictOnDelete();
            $t->unsignedInteger('revision');
            $t->string('state', 32);
            $t->timestamp('observed_at', 6);
            $t->index(['sap_data_source_id', 'environment', 'object_type', 'posting_date'], 'sap_current_document_scope');
        });
        Schema::create('sap_snapshot_row_sets', function (Blueprint $t) {
            $t->char('id', 64)->primary();
            $t->char('scope_hash', 64);
            $t->string('object_type', 64);
            $t->json('row_ids');
            $t->unsignedInteger('row_count');
            $t->timestamp('created_at', 6);
        });
        Schema::create('sap_snapshot_row_links', function (Blueprint $t) {
            $t->uuid('sap_snapshot_id');
            $t->foreign('sap_snapshot_id')->references('id')->on('sap_snapshots')->restrictOnDelete();
            $t->string('object_type', 64);
            $t->char('row_set_id', 64);
            $t->foreign('row_set_id')->references('id')->on('sap_snapshot_row_sets')->restrictOnDelete();
            $t->primary(['sap_snapshot_id', 'object_type']);
        });
        foreach (['sap_document_versions', 'sap_snapshot_row_sets', 'sap_snapshot_row_links'] as $table) {
            foreach (['UPDATE' => 'u', 'DELETE' => 'd'] as $verb => $suffix) {
                DB::unprepared("CREATE TRIGGER {$table}_{$suffix} BEFORE {$verb} ON {$table} FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Immutable shared SAP evidence'");
            }
        }
        $fields = 'r.id, r.sap_data_source_id, r.company_id, r.environment, r.company_db, r.object_type, r.source_key, r.posting_date, r.version_hash, r.payload';
        DB::unprepared("CREATE SQL SECURITY INVOKER VIEW sap_snapshot_logical_rows AS
            SELECT {$fields}, l.sap_snapshot_id, j.row_order
            FROM sap_snapshot_row_links l JOIN sap_snapshot_row_sets s ON s.id=l.row_set_id
            JOIN JSON_TABLE(s.row_ids, '$[*]' COLUMNS(row_order FOR ORDINALITY, source_row_id BIGINT PATH '$')) j ON TRUE
            JOIN sap_snapshot_rows r ON r.id=j.source_row_id
            UNION ALL
            SELECT {$fields}, r.sap_snapshot_id, r.id AS row_order FROM sap_snapshot_rows r
            WHERE NOT EXISTS (SELECT 1 FROM sap_snapshot_row_links l WHERE l.sap_snapshot_id=r.sap_snapshot_id)");
    }

    public function down(): void
    {
        if (DB::table('sap_snapshot_row_links')->exists() || DB::table('sap_document_versions')->exists()) {
            throw new RuntimeException('Shared publication references are populated; forward repair required.');
        }
        DB::unprepared('DROP VIEW sap_snapshot_logical_rows');
        foreach (['sap_snapshot_row_links', 'sap_snapshot_row_sets', 'sap_current_documents', 'sap_document_versions'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
