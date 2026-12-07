<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('roles', function (Blueprint $t) {
            $t->string('description', 1000)->nullable();
            $t->unsignedInteger('revision')->default(0);
        });
        // Defaults classify existing rows without changing their immutable payload/audit hashes.
        Schema::table('management_reports', function (Blueprint $t) {
            $t->string('report_kind', 24)->default('legacy_management');
            $t->string('schema_version', 16)->default('MGMT10.1');
            $t->index(['report_kind', 'environment', 'currency_code', 'cutoff', 'captured_at', 'id'], 'report_center_history');
        });
    }

    public function down(): void
    {
        throw new RuntimeException('Report and role metadata must be retained; use forward repair.');
    }
};
