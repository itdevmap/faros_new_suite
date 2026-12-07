<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sap_metadata_contracts', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->foreignId('sap_data_source_id')->constrained()->restrictOnDelete();
            $t->foreignId('company_id')->constrained()->restrictOnDelete();
            $t->string('environment', 16);
            $t->string('company_db', 128);
            $t->unsignedInteger('source_version');
            $t->foreignId('actor_id')->constrained('users')->restrictOnDelete();
            $t->char('metadata_hash', 64);
            $t->char('content_hash', 64);
            $t->longText('definitions');
            $t->dateTime('verified_at', 6);
            $t->unique(['sap_data_source_id', 'source_version', 'metadata_hash'], 'v2_metadata_identity');
        });
        foreach (['UPDATE' => 'u', 'DELETE' => 'd'] as $operation => $suffix) {
            DB::unprepared("CREATE TRIGGER v2_metadata_{$suffix} BEFORE {$operation} ON sap_metadata_contracts FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='SAP metadata evidence is immutable'");
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('sap_metadata_contracts') && DB::table('sap_metadata_contracts')->exists()) {
            throw new RuntimeException('Populated metadata evidence must be retained.');
        }
        Schema::dropIfExists('sap_metadata_contracts');
    }
};
