<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('auth_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->uuid('request_id')->index();
            $table->string('action', 48)->index();
            $table->char('identity_hash', 64)->nullable();
            $table->dateTime('occurred_at', 6)->index();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('auth_events');
    }
};
