<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        foreach (Schema::getIndexes('audit_events') as $index) {
            if ($index['name'] === 'audit_entity_action_sequence') {
                if ($index['columns'] !== ['entity_id', 'action', 'sequence']) {
                    throw new RuntimeException('Existing audit entity index has a different definition.');
                }

                return;
            }
        }
        if (DB::getDriverName() === 'mysql') {
            $previous = (int) DB::selectOne('SELECT @@SESSION.lock_wait_timeout AS seconds')->seconds;
            DB::statement('SET SESSION lock_wait_timeout=5');
            try {
                DB::statement('ALTER TABLE audit_events ADD INDEX audit_entity_action_sequence (entity_id, action, sequence), ALGORITHM=INPLACE, LOCK=NONE');
            } finally {
                DB::statement('SET SESSION lock_wait_timeout='.max(1, $previous));
            }
        } else {
            Schema::table('audit_events', fn (Blueprint $table) => $table->index(['entity_id', 'action', 'sequence'], 'audit_entity_action_sequence'));
        }
    }

    public function down(): void
    {
        Schema::table('audit_events', fn (Blueprint $table) => $table->dropIndex('audit_entity_action_sequence'));
    }
};
