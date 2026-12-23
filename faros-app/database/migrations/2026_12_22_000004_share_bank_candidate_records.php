<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('bank_match_candidate_links', function (Blueprint $t) {
            $t->uuid('bank_match_result_id');
            $t->foreign('bank_match_result_id')->references('id')->on('bank_match_results')->restrictOnDelete();
            $t->uuid('candidate_id');
            $t->foreign('candidate_id')->references('id')->on('bank_match_candidates')->restrictOnDelete();
            $t->unsignedInteger('rank');
            $t->primary(['bank_match_result_id', 'candidate_id']);
            $t->unique(['bank_match_result_id', 'rank'], 'bank_candidate_link_rank');
        });
        foreach (['bank_match_candidate_links'] as $table) {
            foreach (['UPDATE' => 'u', 'DELETE' => 'd'] as $verb => $suffix) {
                DB::unprepared("CREATE TRIGGER {$table}_{$suffix} BEFORE {$verb} ON {$table} FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Immutable bank reuse evidence'");
            }
        }
        DB::unprepared('CREATE SQL SECURITY INVOKER VIEW bank_logical_match_candidates AS
            SELECT c.id, l.bank_match_result_id, c.economic_key, l.`rank`, c.score, c.eligible, c.document_type, c.payload, c.content_hash,
                c.bank_match_result_id AS origin_result_id
            FROM bank_match_candidate_links l JOIN bank_match_candidates c ON c.id=l.candidate_id
            JOIN bank_match_results origin ON origin.id=c.bank_match_result_id
            JOIN bank_match_results context ON context.id=l.bank_match_result_id
                AND origin.bank_transaction_id=context.bank_transaction_id AND origin.company_id=context.company_id
                AND origin.sap_data_source_id=context.sap_data_source_id AND origin.environment=context.environment
            JOIN bank_matching_runs origin_run ON origin_run.id=origin.bank_matching_run_id
            JOIN bank_matching_runs context_run ON context_run.id=context.bank_matching_run_id
                AND origin_run.company_db=context_run.company_db AND origin_run.source_version=context_run.source_version
                AND origin_run.bank_account_id=context_run.bank_account_id
            UNION ALL SELECT c.*, c.bank_match_result_id AS origin_result_id FROM bank_match_candidates c
                WHERE NOT EXISTS (SELECT 1 FROM bank_match_candidate_links l WHERE l.bank_match_result_id=c.bank_match_result_id)');
    }

    public function down(): void
    {
        if (DB::table('bank_match_candidate_links')->exists()) {
            throw new RuntimeException('Bank reuse evidence must be retained; forward repair required.');
        }
        DB::unprepared('DROP VIEW bank_logical_match_candidates');
        Schema::dropIfExists('bank_match_candidate_links');
    }
};
