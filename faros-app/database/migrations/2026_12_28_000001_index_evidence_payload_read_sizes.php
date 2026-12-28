<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (DB::getDriverName() !== 'mysql') {
            return;
        }
        $previous = (int) DB::selectOne('SELECT @@SESSION.lock_wait_timeout AS seconds')->seconds;
        DB::statement('SET SESSION lock_wait_timeout=5');
        try {
            // Derived storage metadata only; original immutable bytes stay intact.
            if (! Schema::hasColumn('evidence_payload_versions', 'read_stored_bytes')) {
                DB::statement('ALTER TABLE evidence_payload_versions ADD COLUMN read_stored_bytes BIGINT UNSIGNED GENERATED ALWAYS AS (OCTET_LENGTH(payload)) VIRTUAL, ALGORITHM=INPLACE, LOCK=NONE');
            }
            if (! Schema::hasIndex('evidence_payload_versions', 'evidence_payload_read_sizes')) {
                DB::statement('ALTER TABLE evidence_payload_versions ADD INDEX evidence_payload_read_sizes (id, plain_bytes, read_stored_bytes), ALGORITHM=INPLACE, LOCK=NONE');
            }
        } finally {
            DB::statement('SET SESSION lock_wait_timeout='.max(1, $previous));
        }
    }

    public function down(): void
    {
        if (DB::getDriverName() !== 'mysql') {
            return;
        }
        if (Schema::hasIndex('evidence_payload_versions', 'evidence_payload_read_sizes')) {
            DB::statement('ALTER TABLE evidence_payload_versions DROP INDEX evidence_payload_read_sizes, ALGORITHM=INPLACE, LOCK=NONE');
        }
        if (Schema::hasColumn('evidence_payload_versions', 'read_stored_bytes')) {
            DB::statement('ALTER TABLE evidence_payload_versions DROP COLUMN read_stored_bytes, ALGORITHM=INPLACE, LOCK=NONE');
        }
    }
};
