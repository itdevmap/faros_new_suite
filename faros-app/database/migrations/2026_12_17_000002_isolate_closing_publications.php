<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        foreach (['2026_12_14_000002_add_document_read_generations', '2026_12_14_000003_invalidate_evidence_storage_transitions'] as $required) {
            if (! DB::table('migrations')->where('migration', $required)->exists()) {
                throw new RuntimeException('Native evidence guards required');
            }
        }
        Schema::create('closing_operational_generations', function (Blueprint $t) {
            $t->bigIncrements('id');
            $t->foreignId('sap_data_source_id')->constrained()->restrictOnDelete();
            $t->uuid('sap_snapshot_id');
            $t->foreign('sap_snapshot_id')->references('id')->on('sap_snapshots')->restrictOnDelete();
            $t->index(['sap_data_source_id', 'id'], 'closing_native_generation_source');
        });
        foreach (['INSERT' => 'i', 'UPDATE' => 'u', 'DELETE' => 'd'] as $verb => $suffix) {
            $row = $verb === 'DELETE' ? 'OLD' : 'NEW';
            DB::unprepared("CREATE TRIGGER closing_native_rows_$suffix AFTER $verb ON sap_snapshot_rows FOR EACH ROW INSERT INTO closing_operational_generations(sap_data_source_id,sap_snapshot_id) SELECT p.sap_data_source_id,p.id FROM sap_snapshots p JOIN sap_sync_runs r ON r.id=p.sap_sync_run_id WHERE p.id=$row.sap_snapshot_id AND COALESCE(r.coverage_mode,'period')<>'closing_period' AND NOT EXISTS(SELECT 1 FROM audit_events a WHERE a.action='closing.automatic_window_queued' AND a.entity_id=r.id)");
        }
        foreach (['UPDATE' => 'u', 'DELETE' => 'd'] as $verb => $suffix) {
            DB::unprepared("CREATE TRIGGER closing_native_gen_$suffix BEFORE $verb ON closing_operational_generations FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Closing native generations are append-only'");
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('closing_operational_generations') && DB::table('closing_operational_generations')->exists()) {
            throw new RuntimeException('Retain populated Closing generation evidence');
        }
        foreach (['closing_native_rows_i', 'closing_native_rows_u', 'closing_native_rows_d', 'closing_native_gen_u', 'closing_native_gen_d'] as $trigger) {
            DB::unprepared('DROP TRIGGER IF EXISTS '.$trigger);
        }
        Schema::dropIfExists('closing_operational_generations');
    }
};
