<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('bank_accounts', function (Blueprint $table) {
            $table->string('liquidity_type', 20)->default('operating');
            $table->unsignedInteger('liquidity_version')->default(1);
            $table->string('liquidity_reference', 500)->nullable();
        });
    }

    public function down(): void
    {
        // Preserve Finance classification and its audit on application rollback.
        throw new LogicException('Retain liquidity designations; reverse through the audited setting.');
    }
};
