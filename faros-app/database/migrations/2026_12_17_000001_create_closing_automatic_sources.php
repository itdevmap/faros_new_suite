<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('closing_automatic_facts', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->foreignId('sap_data_source_id')->constrained()->restrictOnDelete();
            $t->foreignId('company_id')->constrained()->restrictOnDelete();
            $t->foreignId('actor_id')->constrained('users')->restrictOnDelete();
            $t->unsignedInteger('source_version');
            $t->string('environment', 20);
            $t->string('company_db', 128);
            $t->longText('facts');
            $t->char('content_hash', 64);
            $t->timestamp('collected_at', 6);
            $t->index(['sap_data_source_id', 'source_version', 'collected_at'], 'closing_facts_source_version');
        });
        Schema::create('closing_automatic_sources', function (Blueprint $t) {
            $t->foreignId('sap_data_source_id')->primary()->constrained()->restrictOnDelete();
            $t->foreignId('company_id')->constrained()->restrictOnDelete();
            $t->foreignId('actor_id')->constrained('users')->restrictOnDelete();
            $t->unsignedInteger('source_version');
            $t->string('environment', 20);
            $t->string('company_db', 128);
            $t->boolean('enabled')->default(false);
            $t->uuid('facts_id')->nullable();
            $t->foreign('facts_id')->references('id')->on('closing_automatic_facts')->restrictOnDelete();
            $t->uuid('pending_run_id')->nullable();
            $t->foreign('pending_run_id')->references('id')->on('sap_sync_runs')->restrictOnDelete();
            $t->longText('state');
            $t->string('status', 40)->default('DATA INCOMPLETE');
            $t->string('reason_code', 96)->nullable();
            $t->timestamp('next_attempt_at')->nullable()->index();
            $t->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('closing_automatic_sources');
        Schema::dropIfExists('closing_automatic_facts');
    }
};
