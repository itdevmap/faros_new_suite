<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('sap_sync_runs', function (Blueprint $table) {
            $table->string('coverage_mode', 24)->default('period');
            $table->date('requested_start')->nullable();
        });
    }
    public function down(): void
    {
        if (\Illuminate\Support\Facades\DB::table('sap_sync_runs')->where('coverage_mode', '<>', 'period')->exists()) {
            throw new \DomainException('AR_COVERAGE_HISTORY_MUST_BE_RETAINED');
        }
        Schema::table('sap_sync_runs', fn (Blueprint $table) => $table->dropColumn(['coverage_mode', 'requested_start']));
    }
};
