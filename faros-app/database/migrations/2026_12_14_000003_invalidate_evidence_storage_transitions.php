<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
return new class extends Migration {
    public function up():void
    {
        DB::unprepared("CREATE TRIGGER sap_rows_storage_generation AFTER UPDATE ON sap_snapshot_rows FOR EACH ROW INSERT INTO evidence_read_generations(sap_data_source_id,module) SELECT sap_data_source_id,'sap' FROM sap_snapshots WHERE id=NEW.sap_snapshot_id");
        foreach(['ar','ap'] as $m)DB::unprepared("CREATE TRIGGER {$m}_storage_read_generation AFTER UPDATE ON {$m}_document_results FOR EACH ROW INSERT INTO evidence_read_generations(sap_data_source_id,module) SELECT sap_data_source_id,'$m' FROM {$m}_analysis_runs WHERE id=NEW.{$m}_analysis_run_id");
    }
    public function down():void
    {
        if(\Illuminate\Support\Facades\Schema::hasTable('evidence_payload_versions')&&DB::table('evidence_payload_versions')->exists())throw new RuntimeException('Storage invalidation guards retained; forward repair only');
        DB::unprepared('DROP TRIGGER IF EXISTS sap_rows_storage_generation');foreach(['ar','ap'] as $m)DB::unprepared("DROP TRIGGER IF EXISTS {$m}_storage_read_generation");
    }
};
