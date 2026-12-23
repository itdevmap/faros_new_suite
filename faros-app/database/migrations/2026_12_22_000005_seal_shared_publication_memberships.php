<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::unprepared("CREATE TRIGGER sap_shared_membership_sealed BEFORE INSERT ON sap_snapshot_rows FOR EACH ROW
            BEGIN IF EXISTS (SELECT 1 FROM sap_snapshot_row_links WHERE sap_snapshot_id=NEW.sap_snapshot_id)
            THEN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='SAP_PUBLICATION_MEMBERSHIP_SEALED'; END IF; END");
        foreach (['ar', 'ap'] as $module) {
            DB::unprepared("CREATE TRIGGER {$module}_shared_membership_sealed BEFORE INSERT ON {$module}_document_results FOR EACH ROW
                BEGIN IF EXISTS (SELECT 1 FROM {$module}_analysis_row_links WHERE analysis_run_id=NEW.{$module}_analysis_run_id)
                THEN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='DOCUMENT_ANALYSIS_MEMBERSHIP_SEALED'; END IF; END");
        }
    }

    public function down(): void
    {
        foreach (['sap_snapshot_row_links', 'ar_analysis_row_links', 'ap_analysis_row_links'] as $table) {
            if (DB::table($table)->exists()) {
                throw new RuntimeException('Populated membership seals require forward repair.');
            }
        }
        foreach (['sap', 'ar', 'ap'] as $module) {
            DB::unprepared('DROP TRIGGER IF EXISTS '.$module.'_shared_membership_sealed');
        }
    }
};
