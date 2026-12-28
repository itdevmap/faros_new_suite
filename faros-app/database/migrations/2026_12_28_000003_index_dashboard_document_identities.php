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
            $table = $module.'_document_results';
            $index = $module.'_display_identity_lookup';
            if (Schema::hasIndex($table, $index)) {
                continue;
            }
            if (DB::getDriverName() === 'mysql') {
                // Secondary covering index only. Fail promptly on a metadata
                // lock rather than blocking a running application deployment.
                $previous = DB::selectOne('SELECT @@SESSION.lock_wait_timeout AS seconds')->seconds;
                DB::statement('SET SESSION lock_wait_timeout = 5');
                try {
                    DB::statement("ALTER TABLE {$table} ADD INDEX {$index} (id, {$module}_analysis_run_id, family, source_key), ALGORITHM=INPLACE, LOCK=NONE");
                } finally {
                    DB::statement('SET SESSION lock_wait_timeout = '.(int) $previous);
                }
            } else {
                Schema::table($table, fn (Blueprint $blueprint) => $blueprint->index(['id', $module.'_analysis_run_id', 'family', 'source_key'], $index));
            }
        }
    }

    public function down(): void
    {
        foreach (['ar', 'ap'] as $module) {
            $index = $module.'_display_identity_lookup';
            if (Schema::hasIndex($module.'_document_results', $index)) {
                Schema::table($module.'_document_results', fn (Blueprint $table) => $table->dropIndex($index));
            }
        }
    }
};
