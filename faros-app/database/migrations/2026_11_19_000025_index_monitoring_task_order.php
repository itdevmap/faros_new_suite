<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
    public function up(): void { Schema::table('reconciliation_tasks', fn(Blueprint $t) => $t->index(['environment','priority','opened_at','id'], 'v2_task_monitor_order')); }
    public function down(): void { Schema::table('reconciliation_tasks', fn(Blueprint $t) => $t->dropIndex('v2_task_monitor_order')); }
};
