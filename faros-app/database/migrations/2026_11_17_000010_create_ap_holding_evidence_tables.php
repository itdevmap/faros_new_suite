<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ap_settlements', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->uuid('reconciliation_snapshot_id');
            $t->foreign('reconciliation_snapshot_id', 'ap_result_snap_fk')->references('id')->on('reconciliation_snapshots')->restrictOnDelete();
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
            $t->unique(['reconciliation_snapshot_id', 'invoice_key'], 'ap_result_invoice_unique');
            $t->index(['company_id', 'sap_data_source_id', 'cutoff']);
            $t->index(['card_hash', 'currency_code']);
        });
        Schema::create('holding_payment_links', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->uuid('reconciliation_snapshot_id');
            $t->foreign('reconciliation_snapshot_id', 'holding_link_snapshot_fk')->references('id')->on('reconciliation_snapshots')->restrictOnDelete();
            $t->uuid('ap_reconciliation_snapshot_id');
            $t->foreign('ap_reconciliation_snapshot_id', 'holding_link_ap_fk')->references('id')->on('reconciliation_snapshots')->restrictOnDelete();
            $t->uuid('bank_transaction_id');
            $t->foreign('bank_transaction_id', 'holding_link_bank_fk')->references('id')->on('bank_transactions')->restrictOnDelete();
            $t->foreignId('company_id')->constrained()->restrictOnDelete();
            $t->foreignId('holding_company_id')->constrained('companies')->restrictOnDelete();
            $t->foreignId('sap_data_source_id')->constrained()->restrictOnDelete();
            $t->foreignId('holding_sap_data_source_id')->constrained('sap_data_sources')->restrictOnDelete();
            $t->string('environment', 16);
            $t->string('company_db', 128);
            $t->string('invoice_key', 128);
            $t->string('application_key', 191);
            $t->decimal('amount', 20, 4);
            $t->string('currency_code', 3);
            $t->unique(['reconciliation_snapshot_id', 'bank_transaction_id', 'invoice_key', 'application_key'], 'holding_link_pair_unique');
            $t->index('bank_transaction_id');
            $t->index(['sap_data_source_id', 'invoice_key', 'application_key'], 'holding_link_economic_idx');
        });
        foreach (['UPDATE' => 'u', 'DELETE' => 'd'] as $operation => $suffix) {
            DB::unprepared("CREATE TRIGGER holding_link_{$suffix} BEFORE {$operation} ON holding_payment_links FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Immutable Holding evidence'");
        }
        foreach (['UPDATE' => 'u', 'DELETE' => 'd'] as $operation => $suffix) {
            DB::unprepared("CREATE TRIGGER ap_result_{$suffix} BEFORE {$operation} ON ap_settlements FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Immutable AP result'");
        }
    }

    public function down(): void
    {
        foreach (['holding_link_u', 'holding_link_d', 'ap_result_u', 'ap_result_d'] as $name) {
            DB::unprepared('DROP TRIGGER IF EXISTS '.$name);
        }
        Schema::dropIfExists('holding_payment_links');
        Schema::dropIfExists('ap_settlements');
    }
};
