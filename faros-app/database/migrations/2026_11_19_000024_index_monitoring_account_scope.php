<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('bank_transactions', fn (Blueprint $t) => $t->index(['bank_account_id', 'environment', 'transaction_date', 'company_id'], 'v2_bank_tx_account_window'));
        Schema::table('reconciliation_tasks', fn (Blueprint $t) => $t->index(['bank_account_id', 'environment', 'priority', 'state', 'bank_transaction_id'], 'v2_task_account_priority'));
    }

    public function down(): void
    {
        Schema::table('reconciliation_tasks', fn (Blueprint $t) => $t->dropIndex('v2_task_account_priority'));
        Schema::table('bank_transactions', fn (Blueprint $t) => $t->dropIndex('v2_bank_tx_account_window'));
    }
};
