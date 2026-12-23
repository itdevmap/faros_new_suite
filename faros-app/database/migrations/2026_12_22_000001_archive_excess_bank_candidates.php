<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('bank_candidate_archives', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('bank_match_result_id');
            $table->foreign('bank_match_result_id')->references('id')->on('bank_match_results')->restrictOnDelete();
            $table->string('economic_key', 191);
            $table->unsignedInteger('rank');
            $table->unsignedInteger('score');
            $table->boolean('eligible');
            $table->string('document_type', 64);
            $table->char('content_hash', 64);
            $table->char('original_cipher_hash', 64);
            $table->char('payload_version_id', 64);
            $table->foreign('payload_version_id')->references('id')->on('evidence_payload_versions')->restrictOnDelete();
            $table->timestamp('archived_at', 6);
            $table->index(['bank_match_result_id', 'rank'], 'bank_candidate_archive_result_rank');
        });
        foreach (['UPDATE' => 'u', 'DELETE' => 'd'] as $operation => $suffix) {
            DB::unprepared("CREATE TRIGGER bank_candidate_archives_{$suffix} BEFORE {$operation} ON bank_candidate_archives FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Archived matching evidence is immutable'");
        }
        DB::unprepared('DROP TRIGGER v2_candidate_d');
        // Only a CLI maintenance connection holding this schema's named lock
        // may remove an exact, previously archived tail candidate. The original
        // signed result and all top-five candidates remain immutable.
        DB::unprepared("CREATE TRIGGER v2_candidate_d BEFORE DELETE ON bank_match_candidates FOR EACH ROW BEGIN
            IF NOT (OLD.`rank` > 5
                AND (IS_USED_LOCK(CONCAT('faros-cand-', LEFT(SHA2(DATABASE(),256),40))) <=> CONNECTION_ID())
                AND EXISTS (SELECT 1 FROM bank_candidate_archives a
                    WHERE a.id=OLD.id AND a.bank_match_result_id=OLD.bank_match_result_id
                    AND a.economic_key=OLD.economic_key AND a.`rank`=OLD.`rank`
                    AND a.score=OLD.score AND a.eligible=OLD.eligible
                    AND a.document_type=OLD.document_type AND a.content_hash=OLD.content_hash
                    AND a.original_cipher_hash=SHA2(OLD.payload,256)))
            THEN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Matching evidence is immutable; exact archived tail and maintenance lock required'; END IF;
        END");
    }

    public function down(): void
    {
        if (DB::table('bank_candidate_archives')->exists()) {
            throw new RuntimeException('Archived matching evidence must be retained; use a forward repair.');
        }
        DB::unprepared('DROP TRIGGER v2_candidate_d');
        DB::unprepared("CREATE TRIGGER v2_candidate_d BEFORE DELETE ON bank_match_candidates FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Matching evidence is immutable'");
        Schema::dropIfExists('bank_candidate_archives');
    }
};
