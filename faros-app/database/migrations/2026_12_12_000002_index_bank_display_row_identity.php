<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('sap_snapshot_rows', function (Blueprint $table) {
            $table->index(['sap_snapshot_id', 'id', 'object_type', 'company_id', 'sap_data_source_id', 'environment', 'company_db', 'version_hash'], 'sap_rows_display_identity');
        });
    }

    public function down(): void
    {
        Schema::table('sap_snapshot_rows', fn (Blueprint $table) => $table->dropIndex('sap_rows_display_identity'));
    }
};
