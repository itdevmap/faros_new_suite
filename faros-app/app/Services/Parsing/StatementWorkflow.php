<?php

namespace App\Services\Parsing;

use App\Models\ApprovedStatementSnapshot;
use App\Models\AuditEvent;
use App\Models\BankAccount;
use App\Models\BankStatement;
use App\Models\BankTransaction;
use App\Models\StatementApproval;
use App\Models\StatementCorrection;
use App\Models\StatementImport;
use App\Models\StatementParseRun;
use App\Models\User;
use App\Services\AccessControl;
use App\Services\ApprovalGuard;
use App\Services\ApprovalPolicy;
use App\Services\AuditTrailService;
use App\Services\TestingWorkflowAccess;
use App\Support\Decimal;
use Carbon\CarbonImmutable;
use DomainException;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class StatementWorkflow
{
    public function correct(User $actor, string $id, int $version, array $input): void
    {
        $d = Validator::make($input, ['reason_code' => ['required', Rule::in(['ocr_correction', 'mapping_correction', 'source_transcription'])], 'changes' => ['required', 'array', 'min:1', 'max:100'], 'changes.*' => ['array:position,date,reference,description,native_id,debit,credit,balance'], 'changes.*.position' => ['required', 'integer', 'min:0'], 'changes.*.date' => ['sometimes', 'date_format:Y-m-d'], 'changes.*.reference' => ['sometimes', 'nullable', 'string', 'max:255'], 'changes.*.description' => ['sometimes', 'nullable', 'string', 'max:1000'], 'changes.*.native_id' => ['sometimes', 'nullable', 'string', 'max:128'], 'changes.*.debit' => ['sometimes', 'string', 'max:30'], 'changes.*.credit' => ['sometimes', 'string', 'max:30'], 'changes.*.balance' => ['sometimes', 'string', 'max:30']])->validate();
        $this->mutation($actor, $id, 'bank.statement.upload', 'correct', function ($s) use ($actor, $version, $d) {
            $this->version($s, $version);
            if (StatementParseRun::where('statement_import_id', $s->statement_import_id)->whereIn('status', ['queued', 'running'])->exists()) {
                throw new DomainException('PARSER_ALREADY_PENDING');
            }if ($s->maker_id !== $actor->id || ! in_array($s->status, ['draft', 'changes_requested'], true)) {
                throw new DomainException('STATEMENT_MAKER_DRAFT_REQUIRED');
            }
            $e = app(StatementEvidence::class)->check($s);
            if (! in_array($e['result']['engine'], ['pdf_text', 'windows_ocr'], true)) {
                throw new DomainException('STATEMENT_STRUCTURED_SOURCE_LOCKED');
            }$rows = $e['rows'];
            $before = $after = [];
            $positions = [];
            foreach ($d['changes'] as $change) {
                $pos = $change['position'];
                if (! isset($rows[$pos]) || isset($positions[$pos])) {
                    throw new DomainException('STATEMENT_ROW_INVALID');
                }$positions[$pos] = true;
                $old = $rows[$pos];
                $new = $old;
                if (empty($old['native_id']) && ! empty($change['native_id'])) {
                    throw new DomainException('STATEMENT_NATIVE_ID_SOURCE_REQUIRED');
                }
                foreach (['date', 'reference', 'description', 'native_id', 'debit', 'credit', 'balance'] as $field) {
                    if (array_key_exists($field, $change)) {
                        $new[$field] = in_array($field, ['debit', 'credit', 'balance'], true) ? Decimal::of($change[$field], 'plain', $field === 'balance') : trim((string) $change[$field]);
                    }
                }
                $errors = [];
                try {
                    app(StatementParser::class)->date($new['date'] ?? '', 'Y-m-d');
                } catch (DomainException) {
                    $errors[] = 'invalid_date';
                }
                foreach (['debit', 'credit', 'balance'] as $f) {
                    if ($new[$f] === null) {
                        $errors[] = 'invalid_'.$f;
                    }
                }$new['errors'] = $errors;
                if ($new !== $old) {
                    $before[$pos] = $old;
                    $after[$pos] = $new;
                    $rows[$pos] = $new;
                }
            }
            if (! $after) {
                return;
            }$next = $s->version + 1;
            $hash = hash('sha256', json_encode(['before' => $before, 'after' => $after, 'reason' => $d['reason_code'], 'version' => $next], JSON_THROW_ON_ERROR));
            $c = StatementCorrection::create(['id' => (string) Str::uuid(), 'bank_statement_id' => $s->id, 'actor_id' => $actor->id, 'version' => $next, 'reason_code' => $d['reason_code'], 'before_data' => $before, 'after_data' => $after, 'change_hash' => $hash, 'occurred_at' => now('UTC')]);
            $quality = app(StatementValidation::class)->check($e['account'], $e['result'], $rows, $s->source_checksum);
            $s->update(['normalized_rows' => $rows, 'source_checks' => $quality['checks'], 'evidence_status' => $quality['validated'] ? 'validated_source' : 'incomplete', 'version' => $next, 'status' => 'draft', 'reviewer_id' => null, 'reviewed_at' => null]);
            app(AuditTrailService::class)->append('statements', 'statement.corrected', 'statement_correction', $c->id, $actor->id, $s->company_id, after: ['checksum' => $hash, 'version' => $next, 'entity_ids' => [$s->id], 'changed_fields' => array_keys($after)]);
        });
    }

    public function submit(User $actor, string $id, int $version): void
    {
        $this->mutation($actor, $id, 'bank.statement.upload', 'submit', function ($s) use ($actor, $version) {
            $this->version($s, $version);
            if ($s->maker_id !== $actor->id || ! in_array($s->status, ['draft', 'changes_requested'], true)) {
                throw new DomainException('STATEMENT_MAKER_DRAFT_REQUIRED');
            }$this->verified($s);
            $s->update(['status' => 'submitted', 'version' => $s->version + 1, 'submitted_at' => now('UTC'), 'reviewer_id' => null, 'reviewed_at' => null]);
            $this->event($s, $actor, 'submitted');
        });
    }

    public function review(User $actor, string $id, int $version): void
    {
        $this->mutation($actor, $id, 'bank.statement.review', 'review', function ($s) use ($actor, $version) {
            $this->version($s, $version);
            if ($s->status !== 'submitted' || app(TestingWorkflowAccess::class)->overlaps($actor, $s->environment, $s->company_id, [$s->maker_id])) {
                throw new DomainException('STATEMENT_INDEPENDENT_REVIEW_REQUIRED');
            }$this->verified($s);
            $s->update(['status' => 'reviewed', 'reviewer_id' => $actor->id, 'reviewed_at' => now('UTC'), 'version' => $s->version + 1]);
            $this->event($s, $actor, 'reviewed');
        });
    }

    public function returnToMaker(User $actor, string $id, int $version): void
    {
        $this->mutation($actor, $id, 'bank.statement.review', 'return', function ($s) use ($actor, $version) {
            $this->version($s, $version);
            if (! in_array($s->status, ['submitted', 'reviewed'], true) || app(TestingWorkflowAccess::class)->overlaps($actor, $s->environment, $s->company_id, [$s->maker_id])) {
                throw new DomainException('STATEMENT_INDEPENDENT_REVIEW_REQUIRED');
            }$s->update(['status' => 'changes_requested', 'version' => $s->version + 1, 'reviewer_id' => null, 'reviewed_at' => null]);
            $this->event($s, $actor, 'changes_requested');
        });
    }

    public function approve(User $actor, string $id, int $version): ApprovedStatementSnapshot
    {
        return $this->mutation($actor, $id, 'bank.statement.approve', 'approve', function ($s) use ($actor, $version) {
            if ($s->status === 'approved') {
                $snapshot = ApprovedStatementSnapshot::where('bank_statement_id', $s->id)->firstOrFail();
                if ($s->approver_id === $actor->id && $snapshot->request_version === $version) {
                    return $snapshot;
                }
                throw new DomainException('STATEMENT_ALREADY_APPROVED');
            }
            $this->version($s, $version);
            if ($s->status !== 'reviewed' || ! $s->reviewer_id || app(TestingWorkflowAccess::class)->overlaps($actor, $s->environment, $s->company_id, [$s->maker_id, $s->reviewer_id])) {
                throw new DomainException('STATEMENT_INDEPENDENT_APPROVAL_REQUIRED');
            }
            $review = StatementApproval::where('bank_statement_id', $s->id)->where('action', 'reviewed')->where('version', $s->version)->where('actor_id', $s->reviewer_id)->first();
            $reviewAudit = $review ? AuditEvent::where('action', 'statement.reviewed')->where('entity_id', $review->id)->first() : null;
            $reviewer = User::find($s->reviewer_id);
            if (! $review || ! $reviewAudit || ($reviewAudit->after_data['version'] ?? null) !== $s->version || ! $reviewer || ! app(AccessControl::class)->allows($reviewer, 'bank.statement.review', $s->company_id)) {
                throw new DomainException('STATEMENT_REVIEW_EVIDENCE_MISSING');
            }
            $e = $this->verified($s);
            app(ApprovalGuard::class)->assertReady($actor, 'bank.statement.approve', $s->company_id, $s->maker_id, $version, $s->version, $e['validation']['validated'], $s->environment);
            if (! app(AuditTrailService::class)->verify()) {
                throw new DomainException('STATEMENT_AUDIT_INVALID');
            }
            $account = BankAccount::whereKey($s->bank_account_id)->where('is_active', true)->lockForUpdate()->firstOrFail();
            $this->overlap($s, $e['rows'], $account);
            $next = $s->version + 1;
            $payload = ['statement_id' => $s->id, 'source_import_id' => $s->statement_import_id, 'source_checksum' => $s->source_checksum, 'parse_run_id' => $s->statement_parse_run_id, 'company_id' => $s->company_id, 'bank_account_id' => $s->bank_account_id, 'environment' => $s->environment, 'period_start' => $s->period_start, 'period_end' => $s->period_end, 'currency_code' => $s->currency_code, 'opening_balance' => $s->opening_balance, 'closing_balance' => $s->closing_balance, 'rows' => $e['rows'], 'checks' => $e['validation']['checks'], 'evidence_kind' => 'validated_bank_document', 'version' => $next, 'maker_id' => $s->maker_id, 'reviewer_id' => $s->reviewer_id, 'approver_id' => $actor->id];
            $hash = hash('sha256', json_encode($payload, JSON_THROW_ON_ERROR));
            $snapshot = ApprovedStatementSnapshot::create(['id' => (string) Str::uuid(), 'bank_statement_id' => $s->id, 'company_id' => $s->company_id, 'bank_account_id' => $s->bank_account_id, 'environment' => $s->environment, 'version' => $next, 'request_version' => $version, 'period_start' => $s->period_start, 'period_end' => $s->period_end, 'currency_code' => $s->currency_code, 'source_checksum' => $s->source_checksum, 'content_hash' => $hash, 'payload' => $payload, 'maker_id' => $s->maker_id, 'reviewer_id' => $s->reviewer_id, 'approver_id' => $actor->id, 'approved_at' => now('UTC')]);
            foreach ($e['rows'] as $row) {
                $fingerprint = app(StatementValidation::class)->fingerprint($account, $row);
                $tx = BankTransaction::where('bank_account_id', $account->id)->where('fingerprint', $fingerprint)->first();
                if ($tx) {
                    if ($tx->transaction_date !== $row['date'] || $tx->currency_code !== $account->currency_code || $tx->debit_amount !== $row['debit'] || $tx->credit_amount !== $row['credit'] || $tx->running_balance !== $row['balance']) {
                        throw new DomainException('STATEMENT_CANONICAL_CONFLICT');
                    }
                } else {
                    $tx = BankTransaction::create(['id' => (string) Str::uuid(), 'company_id' => $s->company_id, 'bank_account_id' => $account->id, 'environment' => $s->environment, 'approved_statement_snapshot_id' => $snapshot->id, 'transaction_date' => $row['date'], 'currency_code' => $s->currency_code, 'reference' => $row['reference'], 'description' => $row['description'], 'reference_hash' => hash_hmac('sha256', mb_strtoupper(trim($row['reference'])), config('intake.account_hash_key')), 'native_id_hash' => $row['native_id'] !== '' ? hash('sha256', $row['native_id']) : null, 'fingerprint' => $fingerprint, 'debit_amount' => $row['debit'], 'credit_amount' => $row['credit'], 'running_balance' => $row['balance']]);
                }
                DB::table('statement_transaction_links')->insert(['approved_statement_snapshot_id' => $snapshot->id, 'source_row' => $row['source_row'], 'bank_transaction_id' => $tx->id]);
                if (config('v2.matching') && ! \App\Models\BankMatchCurrent::whereKey($tx->id)->exists()) {
                    app(\App\Services\Reconciliation\BankMatchingState::class)->save($actor, $tx);
                }
            }
            $s->update(['approved_import_id' => $s->statement_import_id, 'status' => 'approved', 'approver_id' => $actor->id, 'approved_at' => now('UTC'), 'version' => $next]);
            $this->event($s, $actor, 'approved');
            app(AuditTrailService::class)->append('statements', 'statement.snapshot_completed', 'approved_statement_snapshot', $snapshot->id, $actor->id, $s->company_id, after: ['checksum' => $hash, 'version' => $next, 'status' => 'approved', 'counts' => ['rows' => count($e['rows'])]]);

            return $snapshot;
        });
    }

    private function overlap(BankStatement $s, array $rows, BankAccount $account): void
    {
        $neighbors = ApprovedStatementSnapshot::where('bank_account_id', $account->id)->where('period_start', '<=', CarbonImmutable::parse($s->period_end)->addDay()->toDateString())->where('period_end', '>=', CarbonImmutable::parse($s->period_start)->subDay()->toDateString())->limit(101)->get();
        if ($neighbors->count() > 100) {
            throw new DomainException('STATEMENT_OVERLAP_LIMIT');
        }
        foreach ($neighbors as $old) {
            $p = $old->payload;
            if (! hash_equals($old->content_hash, hash('sha256', json_encode($p, JSON_THROW_ON_ERROR)))) {
                throw new DomainException('STATEMENT_SNAPSHOT_TAMPERED');
            }
            if ($old->environment !== $s->environment || $old->company_id !== $s->company_id || $old->currency_code !== $s->currency_code) {
                throw new DomainException('STATEMENT_SOURCE_NAMESPACE');
            }
            if ($old->period_end === CarbonImmutable::parse($s->period_start)->subDay()->toDateString() && $p['closing_balance'] !== $s->opening_balance) {
                throw new DomainException('STATEMENT_BOUNDARY_BALANCE');
            }
            if ($old->period_start === CarbonImmutable::parse($s->period_end)->addDay()->toDateString() && $p['opening_balance'] !== $s->closing_balance) {
                throw new DomainException('STATEMENT_BOUNDARY_BALANCE');
            }
            if ($old->period_start <= $s->period_end && $old->period_end >= $s->period_start) {
                $start = max($old->period_start, $s->period_start);
                $end = min($old->period_end, $s->period_end);
                $a = $b = [];
                foreach ($p['rows'] as $r) {
                    if ($r['date'] >= $start && $r['date'] <= $end) {
                        $a[] = app(StatementValidation::class)->fingerprint($account, $r);
                    }
                }
                foreach ($rows as $r) {
                    if ($r['date'] >= $start && $r['date'] <= $end) {
                        $b[] = app(StatementValidation::class)->fingerprint($account, $r);
                    }
                }sort($a);
                sort($b);
                if ($a !== $b || $old->period_start === $s->period_start && $p['opening_balance'] !== $s->opening_balance || $old->period_end === $s->period_end && $p['closing_balance'] !== $s->closing_balance) {
                    throw new DomainException('STATEMENT_OVERLAP_CONFLICT');
                }
            }
        }
    }

    private function verified(BankStatement $s): array
    {
        if (StatementParseRun::where('statement_import_id', $s->statement_import_id)->whereIn('status', ['queued', 'running'])->exists()) {
            throw new DomainException('PARSER_ALREADY_PENDING');
        }
        $e = app(StatementEvidence::class)->check($s);
        if (! $e['validation']['validated']) {
            throw new DomainException('STATEMENT_SOURCE_INCOMPLETE');
        }

        return $e;
    }

    private function version(BankStatement $s, int $expected): void
    {
        if ($s->version !== $expected) {
            throw new DomainException('STATEMENT_STALE_VERSION');
        }
    }

    private function event(BankStatement $s, User $actor, string $action): void
    {
        app(TestingWorkflowAccess::class)->record($actor, $s->environment, $s->company_id, $s->id, $action, $action === 'approved' ? [$s->maker_id, $s->reviewer_id] : (in_array($action, ['reviewed', 'changes_requested', 'approved'], true) ? [$s->maker_id] : []), $s->version);
        $event = StatementApproval::create(['id' => (string) Str::uuid(), 'bank_statement_id' => $s->id, 'actor_id' => $actor->id, 'action' => $action, 'version' => $s->version, 'source_checksum' => $s->source_checksum, 'occurred_at' => now('UTC')]);
        app(AuditTrailService::class)->append('statements', 'statement.'.$action, 'statement_approval', $event->id, $actor->id, $s->company_id, after: ['version' => $s->version, 'status' => $s->status, 'checksum' => $s->source_checksum, 'entity_ids' => [$s->id]]);
    }

    private function mutation(User $actor, string $id, string $permission, string $action, callable $callback): mixed
    {
        $initial = BankStatement::findOrFail($id);
        app(AccessControl::class)->authorize($actor, $permission, $initial->company_id);
        try {
            return DB::transaction(function () use ($actor, $id, $permission, $initial, $callback, $action) {
                app(AccessControl::class)->lockForMutation($actor, $permission, $initial->company_id);
                StatementImport::whereKey($initial->statement_import_id)->lockForUpdate()->firstOrFail();
                $s = BankStatement::whereKey($id)->lockForUpdate()->firstOrFail();

                if (in_array($action, ['submit', 'review', 'return', 'approve'], true)) {
                    if ($action === 'submit') {
                        app(ApprovalPolicy::class)->bind($s, $actor);
                    } else {
                        app(ApprovalPolicy::class)->enforce($s, $actor, $action === 'approve' ? 'approver' : 'reviewer');
                    }
                }

                return $callback($s);
            }, 3);
        } catch (DomainException|AuthorizationException $e) {
            app(AuditTrailService::class)->append('statements', 'statement.action_denied', 'bank_statement', $id, $actor->id, $initial->company_id, after: ['reason_code' => $e instanceof DomainException && preg_match('/^(STATEMENT|PARSER|DECIMAL|INTAKE)_[A-Z0-9_]+$/D', $e->getMessage()) ? $e->getMessage() : 'STATEMENT_POLICY_REJECTED', 'status' => $action]);
            throw $e;
        }
    }
}
