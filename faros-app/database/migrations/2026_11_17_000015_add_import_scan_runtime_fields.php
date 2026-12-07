<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('statement_imports', function (Blueprint $t) {
            $t->dateTime('scan_started_at', 6)->nullable();
            $t->dateTime('scan_finished_at', 6)->nullable();
            $t->uuid('scan_attempt_id')->nullable();
        });
    }

    public function down(): void
    {
        if (DB::table('statement_imports')->whereNotNull('scan_attempt_id')->exists()) {
            throw new RuntimeException('Retain scan evidence; forward repair required.');
        }
        Schema::table('statement_imports', fn (Blueprint $t) => $t->dropColumn(['scan_started_at', 'scan_finished_at', 'scan_attempt_id']));
    }
};
