<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\{DB,Schema};
return new class extends Migration {
    public function up():void
    {
        Schema::create('evidence_read_generations',function(Blueprint $t){$t->bigIncrements('id');$t->unsignedBigInteger('sap_data_source_id');$t->string('module',8);$t->index(['sap_data_source_id','module','id'],'evidence_generation_scope');});
        foreach(['UPDATE'=>'u','DELETE'=>'d'] as $verb=>$suffix)DB::unprepared("CREATE TRIGGER evidence_read_generations_$suffix BEFORE $verb ON evidence_read_generations FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Evidence generations are append-only'");
        // Parent identity is deliberate: malformed child namespaces must still
        // invalidate the owning snapshot/run's prepared display.
        DB::unprepared("CREATE TRIGGER sap_rows_read_generation AFTER INSERT ON sap_snapshot_rows FOR EACH ROW INSERT INTO evidence_read_generations(sap_data_source_id,module) SELECT sap_data_source_id,'sap' FROM sap_snapshots WHERE id=NEW.sap_snapshot_id");
        foreach(['ar','ap'] as $m)DB::unprepared("CREATE TRIGGER {$m}_results_read_generation AFTER INSERT ON {$m}_document_results FOR EACH ROW INSERT INTO evidence_read_generations(sap_data_source_id,module) SELECT sap_data_source_id,'$m' FROM {$m}_analysis_runs WHERE id=NEW.{$m}_analysis_run_id");
    }
    public function down():void
    {
        if(Schema::hasTable('evidence_payload_versions')&&DB::table('evidence_payload_versions')->exists())throw new RuntimeException('Referenced read generations retained; forward repair only');
        DB::unprepared('DROP TRIGGER IF EXISTS sap_rows_read_generation');foreach(['ar','ap'] as $m)DB::unprepared("DROP TRIGGER IF EXISTS {$m}_results_read_generation");Schema::dropIfExists('evidence_read_generations');
    }
};
