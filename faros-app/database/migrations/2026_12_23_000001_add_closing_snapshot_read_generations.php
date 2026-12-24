<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\{DB, Schema};

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('closing_snapshot_read_generations', function (Blueprint $t) {
            $t->bigIncrements('id');
            $t->uuid('sap_snapshot_id');
            $t->unsignedBigInteger('sap_data_source_id');
            $t->boolean('storage_mutation');
            $t->index(['sap_snapshot_id', 'id'], 'closing_generation_snapshot');
            $t->index(['sap_data_source_id', 'storage_mutation', 'id'], 'closing_generation_mutation');
        });
        foreach (['UPDATE' => 'u', 'DELETE' => 'd'] as $verb => $suffix) {
            DB::unprepared("CREATE TRIGGER closing_generation_$suffix BEFORE $verb ON closing_snapshot_read_generations FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Closing generations are append-only'");
        }
        // Parent namespace, including deliberately malformed children. Installation
        // needs no historical backfill: new code invalidates old displays, fully
        // authenticates originals, then these triggers fence every later change.
        foreach (['INSERT' => ['i', 'NEW', 0], 'UPDATE' => ['u', 'NEW', 1], 'DELETE' => ['d', 'OLD', 1]] as $verb => [$suffix, $row, $mutation]) {
            DB::unprepared("CREATE TRIGGER closing_rows_generation_$suffix AFTER $verb ON sap_snapshot_rows FOR EACH ROW INSERT INTO closing_snapshot_read_generations(sap_snapshot_id,sap_data_source_id,storage_mutation) SELECT id,sap_data_source_id,$mutation FROM sap_snapshots WHERE id=$row.sap_snapshot_id");
        }
    }

    public function down(): void
    {
        if (DB::table('closing_snapshot_read_generations')->exists()) {
            throw new RuntimeException('Populated Closing generation guards retained; forward repair only');
        }
        foreach (['i', 'u', 'd'] as $suffix) { DB::unprepared("DROP TRIGGER IF EXISTS closing_rows_generation_$suffix"); }
        Schema::dropIfExists('closing_snapshot_read_generations');
    }
};
