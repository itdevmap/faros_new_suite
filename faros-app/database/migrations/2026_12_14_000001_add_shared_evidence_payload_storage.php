<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\{DB,Schema};
return new class extends Migration {
    private array $guards=['sap_snapshot_rows'=>'sap_snapshot_rows_no_update','ar_document_results'=>'ar_document_results_u','ap_document_results'=>'ap_document_results_u'];
    public function up():void
    {
        Schema::create('evidence_payload_versions',function(Blueprint $t){
            $t->char('id',64)->primary();$t->char('scope_hash',64);$t->char('payload_hash',64);$t->unsignedInteger('plain_bytes');$t->longText('payload');$t->timestamp('created_at',6);
            $t->unique(['scope_hash','payload_hash'],'evidence_payload_identity');
        });
        Schema::create('evidence_payload_transitions',function(Blueprint $t){
            $t->string('table_name',40);$t->string('entity_id',64);$t->char('original_cipher_hash',64);$t->char('payload_version_id',64);$t->foreign('payload_version_id')->references('id')->on('evidence_payload_versions')->restrictOnDelete();$t->timestamp('created_at',6);
            $t->primary(['table_name','entity_id'],'evidence_transition_identity');
        });
        foreach(['evidence_payload_versions','evidence_payload_transitions'] as $table)foreach(['UPDATE'=>'u','DELETE'=>'d'] as $verb=>$suffix)
            DB::unprepared("CREATE TRIGGER {$table}_{$suffix} BEFORE {$verb} ON {$table} FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Immutable evidence payload storage'");
        foreach($this->guards as $table=>$guard){
            $same=implode(' AND ',array_map(fn($field)=>"(OLD.`$field` <=> NEW.`$field`)",array_diff(Schema::getColumnListing($table),['payload'])));
            DB::unprepared("DROP TRIGGER IF EXISTS `$guard`");
            // Only a previously registered, exact original-cipher representation
            // transition is allowed. Identity/index/evidence values never change.
            DB::unprepared("CREATE TRIGGER `$guard` BEFORE UPDATE ON `$table` FOR EACH ROW BEGIN IF NOT (($same) AND EXISTS (SELECT 1 FROM evidence_payload_transitions t JOIN evidence_payload_versions v ON v.id=t.payload_version_id WHERE t.table_name='$table' AND t.entity_id=CAST(OLD.id AS CHAR) AND t.original_cipher_hash=SHA2(OLD.payload,256) AND NEW.payload=CONCAT('FAROS:EPV1:',v.id))) THEN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Immutable evidence; only registered storage transition permitted'; END IF; END");
        }
    }
    public function down():void
    {
        if(DB::table('evidence_payload_versions')->exists())throw new RuntimeException('Populated evidence versions retained; forward repair only');
        foreach(array_keys($this->guards) as $table)if(DB::table($table)->where('payload','like','FAROS:EPV1:%')->exists())throw new RuntimeException('Referenced evidence storage retained; forward repair only');
        foreach($this->guards as $table=>$guard){DB::unprepared("DROP TRIGGER IF EXISTS `$guard`");DB::unprepared("CREATE TRIGGER `$guard` BEFORE UPDATE ON `$table` FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Immutable evidence'");}
        Schema::dropIfExists('evidence_payload_transitions');Schema::dropIfExists('evidence_payload_versions');
    }
};
