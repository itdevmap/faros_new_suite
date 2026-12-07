<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ar_settlements', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->uuid('reconciliation_snapshot_id');
            $t->foreign('reconciliation_snapshot_id', 'ar_result_snap_fk')->references('id')->on('reconciliation_snapshots')->restrictOnDelete();
            $t->foreignId('company_id')->constrained()->restrictOnDelete();
            $t->foreignId('sap_data_source_id')->constrained()->restrictOnDelete();
            $t->string('environment', 16);
            $t->string('company_db', 128);
            $t->string('invoice_key', 128);
            $t->text('card_code');
            $t->char('card_hash', 64);
            $t->string('currency_code', 3);
            $t->date('cutoff');
            $t->date('due_date')->nullable();
            $t->decimal('document_total', 20, 4)->nullable();
            $t->decimal('known_applied', 20, 4);
            $t->decimal('residual_upper_bound', 20, 4)->nullable();
            $t->decimal('open_amount', 20, 4)->nullable();
            $t->string('status', 32);
            $t->string('aging_bucket', 16);
            $t->json('reason_codes');
            $t->char('result_hash', 64);
            $t->unique(['reconciliation_snapshot_id', 'invoice_key'], 'ar_result_invoice_unique');
            $t->index(['company_id', 'sap_data_source_id', 'cutoff']);
            $t->index(['card_hash', 'currency_code']);
        });
        foreach (['UPDATE' => 'u', 'DELETE' => 'd'] as $operation => $suffix) {
            DB::unprepared("CREATE TRIGGER ar_result_{$suffix} BEFORE {$operation} ON ar_settlements FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Immutable AR result'");
        }
    }

    public function down(): void
    {
        foreach (['ar_result_u', 'ar_result_d'] as $name) {
            DB::unprepared('DROP TRIGGER IF EXISTS '.$name);
        }Schema::dropIfExists('ar_settlements');
    }
};
