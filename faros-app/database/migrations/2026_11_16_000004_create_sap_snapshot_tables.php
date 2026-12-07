<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sap_data_sources', function (Blueprint $t) {
            $t->id();
            $t->foreignId('company_id')->constrained()->restrictOnDelete();
            $t->enum('environment', ['Testing', 'Production']);
            $t->string('company_db', 128);
            $t->string('base_url', 255);
            $t->string('credential_reference', 96)->unique();
            $t->text('credentials')->nullable();
            $t->unsignedInteger('version')->default(1);
            $t->boolean('is_active')->default(true);
            $t->dateTime('last_test_at')->nullable();
            $t->timestamps();
            $t->unique(['environment', 'company_db']);
            $t->index(['company_id', 'environment', 'is_active']);
        });
        Schema::create('sap_sync_runs', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->foreignId('sap_data_source_id')->constrained()->restrictOnDelete();
            $t->foreignId('company_id')->constrained()->restrictOnDelete();
            $t->string('environment', 16);
            $t->string('company_db', 128);
            $t->foreignId('actor_id')->constrained('users')->restrictOnDelete();
            $t->unsignedInteger('source_version');
            $t->date('period_start');
            $t->date('period_end');
            $t->json('object_types');
            $t->json('reconciliation_ids')->nullable();
            $t->char('idempotency_key', 64);
            $t->string('status', 24)->default('queued');
            $t->unsignedInteger('fetched_count')->default(0);
            $t->unsignedInteger('completed_objects')->default(0);
            $t->string('error_code', 64)->nullable();
            $t->dateTime('started_at')->nullable();
            $t->dateTime('completed_at')->nullable();
            $t->timestamps();
            $t->unique(['sap_data_source_id', 'idempotency_key']);
            $t->index(['company_id', 'environment', 'created_at']);
        });
        Schema::create('sap_snapshots', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->uuid('sap_sync_run_id')->unique();
            $t->foreign('sap_sync_run_id')->references('id')->on('sap_sync_runs')->restrictOnDelete();
            $t->foreignId('sap_data_source_id')->constrained()->restrictOnDelete();
            $t->foreignId('company_id')->constrained()->restrictOnDelete();
            $t->string('environment', 16);
            $t->string('company_db', 128);
            $t->date('period_start');
            $t->date('period_end');
            $t->dateTime('captured_at', 6);
            $t->char('content_hash', 64);
            $t->index(['company_id', 'sap_data_source_id', 'period_end']);
        });
        Schema::create('sap_snapshot_rows', function (Blueprint $t) {
            $t->id();
            $t->uuid('sap_snapshot_id');
            $t->foreign('sap_snapshot_id')->references('id')->on('sap_snapshots')->restrictOnDelete();
            $t->foreignId('sap_data_source_id')->constrained()->restrictOnDelete();
            $t->foreignId('company_id')->constrained()->restrictOnDelete();
            $t->string('environment', 16);
            $t->string('company_db', 128);
            $t->string('object_type', 64);
            $t->string('source_key', 128);
            $t->date('posting_date')->nullable();
            $t->char('version_hash', 64);
            $t->longText('payload'); // Laravel-encrypted array, never returned wholesale to browser.
            $t->unique(['sap_snapshot_id', 'object_type', 'source_key'], 'sap_rows_snapshot_object_key');
            $t->index(['company_id', 'sap_data_source_id', 'object_type', 'posting_date'], 'sap_rows_scope_date');
        });
        foreach (['sap_snapshots', 'sap_snapshot_rows'] as $table) {
            foreach (['UPDATE', 'DELETE'] as $verb) {
                DB::unprepared("CREATE TRIGGER {$table}_no_".strtolower($verb)." BEFORE {$verb} ON {$table} FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Completed SAP evidence is immutable'");
            }
        }
    }

    public function down(): void
    {
        foreach (['sap_snapshot_rows', 'sap_snapshots', 'sap_sync_runs', 'sap_data_sources'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
