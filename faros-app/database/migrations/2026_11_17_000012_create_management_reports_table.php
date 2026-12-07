<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('management_reports', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->foreignId('creator_id')->constrained('users')->restrictOnDelete();
            $t->string('environment', 16);
            $t->string('currency_code', 3);
            $t->date('period_start');
            $t->date('cutoff');
            $t->json('member_company_ids');
            $t->longText('payload');
            $t->char('content_hash', 64);
            $t->char('request_key', 64);
            $t->dateTime('captured_at', 6);
            $t->unique(['creator_id', 'request_key'], 'management_report_request');
            $t->index(['environment', 'currency_code', 'cutoff'], 'management_report_scope');
        });
        foreach (['UPDATE' => 'u', 'DELETE' => 'd'] as $op => $suffix) {
            DB::unprepared("CREATE TRIGGER management_report_{$suffix} BEFORE {$op} ON management_reports FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Immutable management report'");
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('management_reports') && DB::table('management_reports')->exists()) {
            throw new RuntimeException('Populated management reports must be retained.');
        }
        foreach (['u', 'd'] as $s) {
            DB::unprepared('DROP TRIGGER IF EXISTS management_report_'.$s);
        }
        Schema::dropIfExists('management_reports');
    }
};
