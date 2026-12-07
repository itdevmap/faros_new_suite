<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('bank_match_current', fn (Blueprint $t) => $t->string('match_origin', 16)->default('UNKNOWN'));
    }
    public function down(): void
    {
        throw new RuntimeException('Match provenance must be retained; disable the feature instead.');
    }
};
