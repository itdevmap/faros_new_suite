<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('approval_workflows', function (Blueprint $t) {
            $t->id();
            $t->foreignId('company_id')->constrained()->restrictOnDelete();
            $t->string('code', 64);
            $t->string('transaction_type', 32);
            $t->string('environment', 16);
            $t->string('currency_code', 3);
            $t->boolean('is_active')->default(false);
            $t->foreignId('creator_id')->constrained('users')->restrictOnDelete();
            $t->unsignedBigInteger('current_version_id')->nullable();
            $t->timestamps();
            $t->unique(['company_id', 'environment', 'code'], 'approval_workflow_code');
            $t->index(['company_id', 'environment', 'transaction_type', 'currency_code', 'is_active'], 'approval_workflow_scope');
        });
        Schema::create('approval_workflow_versions', function (Blueprint $t) {
            $t->id();
            $t->foreignId('workflow_id')->constrained('approval_workflows')->restrictOnDelete();
            $t->foreignId('creator_id')->constrained('users')->restrictOnDelete();
            $t->unsignedInteger('version');
            $t->decimal('min_amount', 24, 6);
            $t->decimal('max_amount', 24, 6)->nullable();
            $t->string('status', 16)->default('draft');
            $t->longText('definition');
            $t->char('content_hash', 64);
            $t->foreignId('publisher_id')->nullable()->constrained('users')->restrictOnDelete();
            $t->dateTime('published_at', 6)->nullable();
            $t->uuid('audit_event_id')->nullable();
            $t->foreign('audit_event_id')->references('id')->on('audit_events')->restrictOnDelete();
            $t->unique(['workflow_id', 'version'], 'approval_version_number');
            $t->index(['workflow_id', 'status']);
        });
        Schema::table('approval_workflows', function (Blueprint $t) {
            $t->foreign('current_version_id')->references('id')->on('approval_workflow_versions')->restrictOnDelete();
        });
        Schema::create('approval_steps', function (Blueprint $t) {
            $t->id();
            $t->foreignId('version_id')->constrained('approval_workflow_versions')->restrictOnDelete();
            $t->unsignedTinyInteger('sequence');
            $t->string('stage', 16);
            $t->foreignId('required_role_id')->constrained('roles')->restrictOnDelete();
            $t->foreignId('permission_id')->constrained('permissions')->restrictOnDelete();
            $t->unique(['version_id', 'sequence'], 'approval_step_sequence');
        });
        Schema::create('approval_policy_bindings', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->foreignId('version_id')->constrained('approval_workflow_versions')->restrictOnDelete();
            $t->foreignId('company_id')->constrained()->restrictOnDelete();
            $t->uuid('reconciliation_case_id')->nullable();
            $t->foreign('reconciliation_case_id', 'approval_binding_recon')->references('id')->on('reconciliation_cases')->restrictOnDelete();
            $t->uuid('cash_workflow_id')->nullable();
            $t->foreign('cash_workflow_id', 'approval_binding_cash')->references('id')->on('cash_workflows')->restrictOnDelete();
            $t->uuid('bank_statement_id')->nullable();
            $t->foreign('bank_statement_id', 'approval_binding_statement')->references('id')->on('bank_statements')->restrictOnDelete();
            $t->longText('definition');
            $t->char('content_hash', 64);
            $t->dateTime('bound_at', 6);
            $t->uuid('audit_event_id');
            $t->foreign('audit_event_id')->references('id')->on('audit_events')->restrictOnDelete();
            foreach (['reconciliation_case_id', 'cash_workflow_id', 'bank_statement_id'] as $i => $key) {
                $t->unique([$key, 'company_id'], 'approval_bound_'.$i);
            }
        });
        DB::statement('ALTER TABLE approval_policy_bindings ADD CONSTRAINT approval_binding_one_subject CHECK ((reconciliation_case_id IS NOT NULL) + (cash_workflow_id IS NOT NULL) + (bank_statement_id IS NOT NULL) = 1)');
        DB::statement('ALTER TABLE approval_workflow_versions ADD CONSTRAINT approval_version_bounds CHECK(min_amount>=0 AND (max_amount IS NULL OR max_amount>min_amount))');
        DB::unprepared("CREATE TRIGGER approval_version_u BEFORE UPDATE ON approval_workflow_versions FOR EACH ROW BEGIN IF OLD.status='published' THEN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Published approval version is immutable'; END IF; END");
        foreach (['approval_workflow_versions' => 'approval_version', 'approval_steps' => 'approval_step', 'approval_policy_bindings' => 'approval_binding'] as $table => $prefix) {
            DB::unprepared("CREATE TRIGGER {$prefix}_d BEFORE DELETE ON {$table} FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Approval history must be retained'");
        }
        DB::unprepared("CREATE TRIGGER approval_step_u BEFORE UPDATE ON approval_steps FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Approval steps are immutable; draft a new version'");
        DB::unprepared("CREATE TRIGGER approval_step_i BEFORE INSERT ON approval_steps FOR EACH ROW BEGIN IF (SELECT status FROM approval_workflow_versions WHERE id=NEW.version_id)='published' THEN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Cannot append published approval steps'; END IF; END");
        DB::unprepared("CREATE TRIGGER approval_binding_u BEFORE UPDATE ON approval_policy_bindings FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Approval binding is immutable'");
    }

    public function down(): void
    {
        throw new RuntimeException('Approval policy history retained; use forward repair.');
    }
};
