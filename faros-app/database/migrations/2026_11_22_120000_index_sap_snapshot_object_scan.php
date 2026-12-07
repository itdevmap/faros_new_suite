<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('sap_snapshot_rows', fn (Blueprint $table) => $table->index(['sap_snapshot_id', 'object_type', 'id'], 'sap_rows_snapshot_object_id'));
    }

    public function down(): void
    {
        Schema::table('sap_snapshot_rows', fn (Blueprint $table) => $table->dropIndex('sap_rows_snapshot_object_id'));
    }
};
