<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('sap_snapshots', function (Blueprint $t) {
            $t->json('coverage')->nullable();
        });
        Schema::create('reconciliation_cases', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->string('module', 8);
            $t->foreignId('company_id')->constrained()->restrictOnDelete();
            $t->foreignId('sap_data_source_id')->constrained()->restrictOnDelete();
            $t->string('environment', 16);
            $t->string('company_db', 128);
            $t->uuid('sap_snapshot_id');
            $t->foreign('sap_snapshot_id', 'recon_case_sap_fk')->references('id')->on('sap_snapshots')->restrictOnDelete();
            $t->foreignId('bank_account_id')->nullable()->constrained()->restrictOnDelete();
            $t->date('cutoff');
            $t->string('currency_code', 3);
            $t->string('status', 24)->default('draft');
            $t->unsignedInteger('version')->default(1);
            $t->longText('payload');
            $t->char('content_hash', 64);
            $t->char('request_key', 64);
            $t->foreignId('maker_id')->constrained('users')->restrictOnDelete();
            $t->foreignId('reviewer_id')->nullable()->constrained('users')->restrictOnDelete();
            $t->foreignId('approver_id')->nullable()->constrained('users')->restrictOnDelete();
            $t->timestamps();
            $t->unique(['maker_id', 'module', 'request_key'], 'recon_case_request_unique');
            $t->index(['company_id', 'module', 'cutoff']);
        });
        Schema::create('reconciliation_snapshots', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->uuid('reconciliation_case_id')->unique();
            $t->foreign('reconciliation_case_id', 'recon_snap_case_fk')->references('id')->on('reconciliation_cases')->restrictOnDelete();
            $t->string('module', 8);
            $t->foreignId('company_id')->constrained()->restrictOnDelete();
            $t->foreignId('sap_data_source_id')->constrained()->restrictOnDelete();
            $t->string('environment', 16);
            $t->string('company_db', 128);
            $t->uuid('sap_snapshot_id');
            $t->foreign('sap_snapshot_id', 'recon_snap_sap_fk')->references('id')->on('sap_snapshots')->restrictOnDelete();
            $t->date('cutoff');
            $t->string('currency_code', 3);
            $t->unsignedInteger('request_version');
            $t->unsignedInteger('version');
            $t->longText('payload');
            $t->char('content_hash', 64);
            $t->foreignId('maker_id')->constrained('users')->restrictOnDelete();
            $t->foreignId('reviewer_id')->constrained('users')->restrictOnDelete();
            $t->foreignId('approver_id')->constrained('users')->restrictOnDelete();
            $t->dateTime('approved_at', 6);
            $t->index(['company_id', 'module', 'cutoff']);
        });
        Schema::create('bank_allocations', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->uuid('reconciliation_snapshot_id');
            $t->foreign('reconciliation_snapshot_id', 'bank_alloc_snap_fk')->references('id')->on('reconciliation_snapshots')->restrictOnDelete();
            $t->uuid('bank_transaction_id');
            $t->foreign('bank_transaction_id', 'bank_alloc_tx_fk')->references('id')->on('bank_transactions')->restrictOnDelete();
            $t->foreignId('sap_data_source_id')->constrained()->restrictOnDelete();
            $t->string('journal_key', 128);
            $t->unsignedInteger('line_id');
            $t->string('currency_code', 3);
            $t->decimal('amount', 20, 4);
            $t->unique(['reconciliation_snapshot_id', 'bank_transaction_id', 'journal_key', 'line_id'], 'bank_alloc_pair_unique');
            $t->index(['sap_data_source_id', 'journal_key', 'line_id'], 'bank_alloc_economic_idx');
            $t->index('bank_transaction_id');
        });
        Schema::create('bank_transfer_legs', function (Blueprint $t) {
            $t->uuid('bank_transaction_id')->primary();
            $t->foreign('bank_transaction_id', 'bank_transfer_tx_fk')->references('id')->on('bank_transactions')->restrictOnDelete();
            $t->uuid('reconciliation_snapshot_id');
            $t->foreign('reconciliation_snapshot_id', 'bank_transfer_snap_fk')->references('id')->on('reconciliation_snapshots')->restrictOnDelete();
            $t->decimal('amount', 20, 4);
            $t->string('currency_code', 3);
        });
        foreach (['reconciliation_snapshots' => 'recon_snap', 'bank_allocations' => 'bank_alloc', 'bank_transfer_legs' => 'bank_transfer'] as $table => $name) {
            foreach (['UPDATE' => 'u', 'DELETE' => 'd'] as $operation => $suffix) {
                DB::unprepared("CREATE TRIGGER {$name}_{$suffix} BEFORE {$operation} ON {$table} FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Immutable financial evidence'");
            }
        }
        DB::unprepared("CREATE TRIGGER recon_case_frozen_u BEFORE UPDATE ON reconciliation_cases FOR EACH ROW BEGIN IF OLD.status='approved' THEN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Approved case immutable'; END IF; END");
        DB::unprepared("CREATE TRIGGER recon_case_frozen_d BEFORE DELETE ON reconciliation_cases FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Financial case history retained'");
    }

    public function down(): void
    {
        foreach (['bank_transfer_d', 'bank_transfer_u', 'recon_case_frozen_d', 'recon_case_frozen_u', 'bank_alloc_d', 'bank_alloc_u', 'recon_snap_d', 'recon_snap_u'] as $name) {
            DB::unprepared('DROP TRIGGER IF EXISTS '.$name);
        }
        foreach (['bank_transfer_legs', 'bank_allocations', 'reconciliation_snapshots', 'reconciliation_cases'] as $name) {
            Schema::dropIfExists($name);
        }
        if (Schema::hasColumn('sap_snapshots', 'coverage')) {
            Schema::table('sap_snapshots', fn (Blueprint $t) => $t->dropColumn('coverage'));
        }
    }
};
