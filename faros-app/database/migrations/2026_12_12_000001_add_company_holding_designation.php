<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\{DB, Schema};

return new class extends Migration {
    public function up(): void
    {
        Schema::table('companies', function (Blueprint $table) {
            $table->boolean('is_holding')->nullable();
            $table->unsignedInteger('holding_version')->default(1);
        });
    }

    public function down(): void
    {
        if (DB::table('companies')->whereNotNull('is_holding')->orWhere('holding_version', '>', 1)->exists()) {
            throw new DomainException('HOLDING_DESIGNATIONS_MUST_BE_RETAINED');
        }
        Schema::table('companies', fn (Blueprint $table) => $table->dropColumn(['is_holding', 'holding_version']));
    }
};
