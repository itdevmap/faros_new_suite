<?php

namespace App\Services\Parsing;

use App\Models\AuditEvent;
use App\Models\BankStatement;
use App\Models\StatementCorrection;
use App\Models\StatementImport;
use App\Models\StatementParseRun;
use App\Models\User;
use App\Services\AccessControl;
use App\Services\AuditTrailService;
use DomainException;
use Illuminate\Support\Facades\DB;

class StatementAutoSubmit
{
    public function attempt(string $runId): void
    {
        if (! config('parsing.auto_submit_on_valid', true)) {
            return;
        }
        $run = StatementParseRun::findOrFail($runId);
        if ($run->status !== 'completed') {
            return;
        }
        $initial = BankStatement::where('statement_parse_run_id', $runId)->first();
        if (! $initial) {
            return;
        }
        try {
            DB::transaction(function () use ($run, $initial) {
                $actor = User::findOrFail($run->actor_id);
                app(AccessControl::class)->lockForMutation($actor, 'bank.statement.upload', $initial->company_id);
                StatementImport::whereKey($initial->statement_import_id)->lockForUpdate()->firstOrFail();
                $s = BankStatement::whereKey($initial->id)->lockForUpdate()->firstOrFail();
                if ($s->status !== 'draft') {
                    return;
                }
                if ($s->maker_id !== $actor->id || StatementCorrection::where('bank_statement_id', $s->id)->exists()) {
                    throw new DomainException('STATEMENT_AUTO_SUBMIT_MANUAL_REVIEW');
                }
                $proof = app(ParsingProgress::class)->evidence($run, $s);
                $score = app(ParsingProgress::class)->score($proof['validation']['checks']);
                if ($score['validation_percent'] !== 100 || ! $proof['validation']['validated']) {
                    return;
                }
                // Existing submit rechecks pending jobs, policy, version, evidence and current scope.
                app(StatementWorkflow::class)->submit($actor, $s->id, $s->version);
                app(AuditTrailService::class)->append('statements', 'statement.auto_submitted', 'bank_statement', $s->id, $actor->id, $s->company_id, after: ['status' => 'submitted', 'checksum' => $s->source_checksum, 'counts' => ['parsing_percent' => 100, 'validation_percent' => 100, 'checks' => $score['checks_total']]]);
            }, 3);
        } catch (\Throwable) {
            // Completed parsing remains completed; a denied submission never grants approval.
            if (! AuditEvent::where('action', 'statement.auto_submit_blocked')->where('entity_id', $initial->id)->exists()) {
                app(AuditTrailService::class)->append('statements', 'statement.auto_submit_blocked', 'bank_statement', $initial->id, $run->actor_id, $initial->company_id, after: ['reason_code' => 'STATEMENT_AUTO_SUBMIT_GUARD_REJECTED']);
            }
        }
    }
}
