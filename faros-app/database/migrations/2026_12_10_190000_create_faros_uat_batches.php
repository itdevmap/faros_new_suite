<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::getConnection()->getDatabaseName() !== 'faros_stabilization_e2e_testing') {
            return;
        }

        Schema::create('faros_uat_batches', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('code', 24)->unique();
            $table->string('state', 24);
            $table->unsignedBigInteger('company_id')->nullable();
            $table->unsignedBigInteger('bank_id')->nullable();
            $table->unsignedBigInteger('source_id')->nullable();
            $table->json('actors')->nullable();
            $table->date('period_start');
            $table->date('cutoff');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        if (Schema::getConnection()->getDatabaseName() === 'faros_stabilization_e2e_testing') {
            if (DB::table('faros_uat_batches')->where('state', '<>', 'cleaned')->exists()) {
                throw new LogicException('Clean up the owned UAT batches before rolling back their registry.');
            }
            Schema::dropIfExists('faros_uat_batches');
        }
    }
};
