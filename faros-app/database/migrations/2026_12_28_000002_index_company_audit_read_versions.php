<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasIndex('audit_events', 'audit_company_action_sequence')) {
            return;
        }
        if (DB::getDriverName() !== 'mysql') {
            Schema::table('audit_events', fn (Blueprint $table) => $table->index(['company_id', 'action', 'sequence'], 'audit_company_action_sequence'));

            return;
        }
        $previous = (int) DB::selectOne('SELECT @@SESSION.lock_wait_timeout AS seconds')->seconds;
        DB::statement('SET SESSION lock_wait_timeout=5');
        try {
            DB::statement('ALTER TABLE audit_events ADD INDEX audit_company_action_sequence (company_id, action, sequence), ALGORITHM=INPLACE, LOCK=NONE');
        } finally {
            DB::statement('SET SESSION lock_wait_timeout='.max(1, $previous));
        }
    }

    public function down(): void
    {
        Schema::table('audit_events', fn (Blueprint $table) => $table->dropIndex('audit_company_action_sequence'));
    }
};
