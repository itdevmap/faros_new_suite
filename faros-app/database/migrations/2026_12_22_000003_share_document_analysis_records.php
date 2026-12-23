<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        foreach (['ar', 'ap'] as $module) {
            Schema::create($module.'_document_versions', function (Blueprint $t) use ($module) {
                $t->char('id', 64)->primary();
                $t->char('scope_hash', 64);
                $t->uuid('result_id');
                $t->foreign('result_id')->references('id')->on($module.'_document_results')->restrictOnDelete();
                $t->timestamp('created_at', 6);
            });
            Schema::create($module.'_analysis_row_sets', function (Blueprint $t) {
                $t->char('id', 64)->primary();
                $t->char('scope_hash', 64);
                $t->json('record_ids');
                $t->unsignedInteger('record_count');
                $t->timestamp('created_at', 6);
            });
            Schema::create($module.'_analysis_row_links', function (Blueprint $t) use ($module) {
                $t->uuid('analysis_run_id')->primary();
                $t->foreign('analysis_run_id')->references('id')->on($module.'_analysis_runs')->restrictOnDelete();
                $t->char('row_set_id', 64);
                $t->foreign('row_set_id')->references('id')->on($module.'_analysis_row_sets')->restrictOnDelete();
            });
            Schema::create($module.'_current_documents', function (Blueprint $t) use ($module) {
                $t->char('id', 64)->primary();
                $t->foreignId('company_id')->constrained()->restrictOnDelete();
                $t->foreignId('sap_data_source_id')->constrained()->restrictOnDelete();
                $t->string('environment', 16);
                $t->string('company_db', 128);
                $t->string('family', 64);
                $t->string('source_key', 128);
                $t->char('currency_code', 3);
                $t->char('document_version_id', 64);
                $t->foreign('document_version_id')->references('id')->on($module.'_document_versions')->restrictOnDelete();
                $t->uuid('observed_run_id');
                $t->foreign('observed_run_id')->references('id')->on($module.'_analysis_runs')->restrictOnDelete();
                $t->date('cutoff');
                $t->unsignedInteger('revision');
                $t->index(['sap_data_source_id', 'environment', 'family', 'currency_code'], $module.'_current_scope');
            });
            foreach ([$module.'_document_versions', $module.'_analysis_row_sets', $module.'_analysis_row_links'] as $table) {
                foreach (['UPDATE' => 'u', 'DELETE' => 'd'] as $verb => $suffix) {
                    DB::unprepared("CREATE TRIGGER {$table}_{$suffix} BEFORE {$verb} ON {$table} FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Immutable analysis references'");
                }
            }
            $table = $module.'_document_results';
            $fields = implode(', ', array_map(fn ($field) => $field === $module.'_analysis_run_id'
                ? 'l.analysis_run_id AS '.$field : 'r.'.$field, Schema::getColumnListing($table)));
            $same = implode(' AND ', array_map(fn ($field) => 'origin.'.$field.'=context.'.$field,
                ['company_id', 'sap_data_source_id', 'environment', 'company_db', 'source_version', 'currency_code']));
            DB::unprepared("CREATE SQL SECURITY INVOKER VIEW {$module}_logical_document_results AS
                SELECT {$fields}, r.{$module}_analysis_run_id AS origin_run_id
                FROM {$module}_analysis_row_links l JOIN {$module}_analysis_row_sets s ON s.id=l.row_set_id
                JOIN JSON_TABLE(s.record_ids, '\$[*]' COLUMNS(result_id CHAR(36) PATH '\$')) j ON TRUE
                JOIN {$table} r ON r.id=j.result_id
                JOIN {$module}_analysis_runs origin ON origin.id=r.{$module}_analysis_run_id
                JOIN {$module}_analysis_runs context ON context.id=l.analysis_run_id AND {$same}
                UNION ALL SELECT r.*, r.{$module}_analysis_run_id AS origin_run_id FROM {$table} r
                WHERE NOT EXISTS (SELECT 1 FROM {$module}_analysis_row_links l WHERE l.analysis_run_id=r.{$module}_analysis_run_id)");
        }
    }

    public function down(): void
    {
        foreach (['ar', 'ap'] as $module) {
            if (DB::table($module.'_analysis_row_links')->exists() || DB::table($module.'_document_versions')->exists()) {
                throw new RuntimeException('Analysis references must be retained; forward repair required.');
            }
        }
        foreach (['ar', 'ap'] as $module) {
            DB::unprepared('DROP VIEW '.$module.'_logical_document_results');
            foreach (['_current_documents', '_analysis_row_links', '_analysis_row_sets', '_document_versions'] as $suffix) {
                Schema::dropIfExists($module.$suffix);
            }
        }
    }
};
