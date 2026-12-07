<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        $fields = ['id', 'company_id', 'bank_account_id', 'actor_id', 'mailbox_connection_id', 'environment', 'source', 'source_message_hash', 'source_attachment_hash', 'original_filename', 'format', 'size_bytes', 'checksum', 'private_path'];
        $condition = implode(' OR ', array_map(fn ($f) => 'NOT (OLD.'.$f.' <=> NEW.'.$f.')', $fields));
        DB::unprepared("CREATE TRIGGER statement_imports_provenance BEFORE UPDATE ON statement_imports FOR EACH ROW BEGIN IF {$condition} THEN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Original document provenance is immutable'; END IF; END");
        DB::unprepared("CREATE TRIGGER statement_imports_no_delete BEFORE DELETE ON statement_imports FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Original document provenance is retained'");
        foreach (['UPDATE', 'DELETE'] as $verb) {
            DB::unprepared('CREATE TRIGGER statement_origins_no_'.strtolower($verb).' BEFORE '.$verb." ON statement_origins FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Document origins are append-only'");
        }
    }

    public function down(): void
    {
        foreach (['statement_imports_provenance', 'statement_imports_no_delete', 'statement_origins_no_update', 'statement_origins_no_delete'] as $trigger) {
            DB::unprepared('DROP TRIGGER IF EXISTS '.$trigger);
        }
    }
};
