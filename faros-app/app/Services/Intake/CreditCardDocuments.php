<?php

namespace App\Services\Intake;

use App\Jobs\ParseCreditCardDocument;
use App\Models\AuditEvent;
use App\Models\CreditCardAccount;
use App\Models\CreditCardStatement;
use App\Models\MailboxConnection;
use App\Models\SapDataSource;
use App\Models\User;
use App\Services\AccessControl;
use App\Services\ApprovalPolicy;
use App\Services\AuditTrailService;
use App\Services\Parsing\CreditCardParser;
use App\Services\Reconciliation\SnapshotEvidence;
use DomainException;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class CreditCardDocuments
{
    public const VIEW = 'credit_card.statement.view';

    public const UPLOAD = 'credit_card.statement.upload';

    public const REVIEW = 'credit_card.statement.review';

    public const APPROVE = 'credit_card.statement.approve';

    private const HEADER_FIELDS = [
        'period_start', 'period_end', 'printed_at', 'due_at', 'previous_balance',
        'total_payment', 'total_purchase', 'total_fees', 'statement_balance', 'minimum_payment',
    ];

    public static function webUploadSeconds(bool $pdf = false): int
    {
        // Include the scanner health probe and extraction. PDF images can also invoke native OCR.
        return (int) config('intake.scan_timeout') + 45 + ($pdf ? 550 : 0);
    }

    public function receive(User $actor, CreditCardAccount $card, #[\SensitiveParameter] string $path,
        #[\SensitiveParameter] string $filename, ?MailboxConnection $mailbox = null, ?string $message = null,
        ?string $attachment = null, ?int $anchorVersion = null): CreditCardStatement
    {
        $access = app(AccessControl::class);
        $access->authorize($actor, self::UPLOAD, $card->company_id);
        $format = app(FileValidator::class)->inspect($path, $filename);
        $limit = (int) ini_get('max_execution_time');
        $budget = self::webUploadSeconds($format === 'pdf');
        if ($mailbox === null && PHP_SAPI !== 'cli' && $limit > 0 && $limit < $budget && function_exists('set_time_limit')) {
            set_time_limit($budget);
        }
        $checksum = hash_file('sha256', $path);
        $scanStatus = app(MalwareScanner::class)->scan($path);
        if (! is_string($checksum) || ! \App\Support\MalwareScanPolicy::accepts($scanStatus)) {
            throw new DomainException('CARD_SCAN_REJECTED');
        }
        $packet = app(CreditCardParser::class)->read($path, $format);
        if (! hash_equals($checksum, hash_file('sha256', $path) ?: '')) {
            throw new DomainException('CARD_SOURCE_CHANGED');
        }

        return DB::transaction(function () use ($actor, $card, $access, $checksum, $format, $packet, $mailbox, $message, $attachment, $anchorVersion, $scanStatus) {
            $access->lockForMutation($actor, self::UPLOAD, $card->company_id);
            $current = CreditCardAccount::where('is_active', true)->lockForUpdate()->findOrFail($card->id);
            if ($current->version !== $card->version) {
                throw new DomainException('CARD_MASTER_CHANGED');
            }
            $bank = $current->bank()->where('is_active', true)->first();
            if (! $bank || $packet['header']['issuer'] !== $bank->code || $packet['header']['card_last_four'] !== $current->last_four) {
                throw new DomainException('CARD_IDENTITY_MISMATCH');
            }
            $source = $current->sap_data_source_id ? SapDataSource::where('company_id', $current->company_id)
                ->where('environment', $current->environment)->where('is_active', true)->findOrFail($current->sap_data_source_id) : null;
            $origin = null;
            if ($mailbox) {
                $anchor = \App\Models\BankAccount::whereKey($mailbox->bank_account_id)->lockForUpdate()->firstOrFail();
                $channel = MailboxConnection::lockForUpdate()->findOrFail($mailbox->id);
                if (! $anchor->is_active || ($anchorVersion !== null && $anchor->version !== $anchorVersion)
                    || $anchor->company_id !== $current->company_id || $anchor->environment !== $current->environment
                    || $anchor->sap_data_source_id !== $current->sap_data_source_id
                    || ! $channel->is_active || $channel->version !== $mailbox->version ||
                    $channel->credit_card_account_id !== $current->id || $channel->company_id !== $current->company_id ||
                    $channel->environment !== $current->environment) {
                    throw new DomainException('CARD_MAILBOX_CHANGED');
                }
                $origin = hash('sha256', $channel->id.'|'.$message.'|'.$attachment);
            }
            $existing = CreditCardStatement::where('credit_card_account_id', $current->id)->where('source_checksum', $checksum)->first();
            if ($origin && ($sameOrigin = CreditCardStatement::where('origin_key', $origin)->first()) &&
                ($sameOrigin->credit_card_account_id !== $current->id || $sameOrigin->source_checksum !== $checksum)) {
                throw new DomainException('CARD_ORIGIN_CONFLICT');
            }
            if ($existing) {
                $this->event($existing, $actor, 'card.document_duplicate', $checksum);

                return $existing;
            }
            if (CreditCardStatement::where('company_id', $current->company_id)->where('environment', $current->environment)
                ->where('sap_data_source_id', $current->sap_data_source_id)->where('source_checksum', $checksum)->exists()) {
                throw new DomainException('CARD_SOURCE_CARD_CONFLICT');
            }
            $matches = CreditCardAccount::where('company_id', $current->company_id)->where('environment', $current->environment)
                ->where('sap_data_source_id', $current->sap_data_source_id)->where('bank_id', $current->bank_id)
                ->where('last_four', $current->last_four)->where('is_active', true);
            if ($mailbox && $matches->count() !== 1) {
                throw new DomainException('CARD_IDENTITY_AMBIGUOUS');
            }

            $id = (string) Str::uuid();
            $auditId = app(AuditTrailService::class)->append('credit_cards', $scanStatus === 'skipped' ? 'card.document_scan_skipped' : 'card.document_scanned', 'credit_card_statement', $id,
                $actor->id, $current->company_id, after: [
                    'checksum' => $this->hash([$checksum, $packet]),
                    'status' => $scanStatus, 'environment' => $current->environment,
                ] + ($scanStatus === 'skipped' ? ['reason_code' => 'MALWARE_SCAN_DISABLED'] : []));
            $statement = new CreditCardStatement([
                'credit_card_account_id' => $current->id, 'bank_id' => $bank->id, 'company_id' => $current->company_id,
                'sap_data_source_id' => $source?->id, 'source_version' => $source?->version, 'company_db' => $source?->company_db,
                'environment' => $current->environment, 'maker_id' => $actor->id, 'currency_code' => $current->currency_code,
                'issuer_code' => $bank->code, 'last_four' => $current->last_four, 'source_checksum' => $checksum,
                'origin' => $mailbox ? 'gmail' : 'manual', 'origin_key' => $origin, 'format' => $format,
                'source_evidence' => $packet, 'intake_audit_id' => $auditId, 'status' => 'ready', 'version' => 1,
            ]);
            $statement->id = $id;
            $statement->save();
            $this->queue($statement, $actor, $mailbox !== null);

            return $statement;
        });
    }

    private function queue(CreditCardStatement $statement, User $actor, bool $atomic = false): void
    {
        $id = (string) Str::uuid();
        DB::table('credit_card_parse_runs')->insert([
            'id' => $id, 'credit_card_statement_id' => $statement->id, 'actor_id' => $actor->id,
            'status' => 'queued', 'created_at' => now(), 'updated_at' => now(),
        ]);
        $statement->update(['parse_run_id' => $id, 'status' => 'queued', 'version' => $statement->version + 1]);
        $this->event($statement, $actor, 'card.parsing_queued', $statement->source_checksum);
        $job = ParseCreditCardDocument::dispatch($statement->id, $id)->onQueue('parsing');
        $atomic ? $job->onConnection('database')->beforeCommit() : $job->afterCommit();
        unset($job);
    }

    public function execute(string $id, string $run): void
    {
        $initial = CreditCardStatement::findOrFail($id);
        if ($initial->environment !== config('faros.data_partition')) {
            return;
        }
        $actor = User::findOrFail($initial->maker_id);
        DB::transaction(function () use ($id, $run, $initial, $actor) {
            app(AccessControl::class)->lockForMutation($actor, self::UPLOAD, $initial->company_id);
            $this->lockCard($initial);
            $statement = CreditCardStatement::lockForUpdate()->findOrFail($id);
            if ($statement->status !== 'queued' || $statement->parse_run_id !== $run) {
                return;
            }
            $packet = $this->trustedPacket($statement);
            $this->saveDraft($statement, $actor, $packet, 'card.parsed');
            DB::table('credit_card_parse_runs')->where('id', $run)->where('status', 'queued')->update([
                'status' => 'completed', 'updated_at' => now(),
            ]);
        }, 3);
    }

    public function failed(string $id, string $run): void
    {
        DB::transaction(function () use ($id, $run) {
            $statement = CreditCardStatement::lockForUpdate()->find($id);
            if (! $statement || $statement->environment !== config('faros.data_partition') || $statement->status !== 'queued' || $statement->parse_run_id !== $run) {
                return;
            }
            $statement->update(['status' => 'failed', 'version' => $statement->version + 1]);
            DB::table('credit_card_parse_runs')->where('id', $run)->update([
                'status' => 'failed', 'error_code' => 'CARD_PARSING_FAILED', 'updated_at' => now(),
            ]);
            $this->event($statement, User::findOrFail($statement->maker_id), 'card.parsing_failed', $statement->source_checksum);
        }, 3);
    }

    public static function transitionPermission(string $action): string
    {
        return match ($action) {
            'parse', 'correct', 'submit' => self::UPLOAD,
            'review', 'return' => self::REVIEW,
            'approve' => self::APPROVE,
        };
    }

    public function transition(User $actor, CreditCardStatement $initial, string $action, int $version, array $corrections = []): void
    {
        $permission = self::transitionPermission($action);
        $access = app(AccessControl::class);
        $access->authorize($actor, $permission, $initial->company_id);
        DB::transaction(function () use ($actor, $initial, $action, $version, $permission, $access, $corrections) {
            $access->lockForMutation($actor, $permission, $initial->company_id);
            $this->lockCard($initial);
            $s = CreditCardStatement::lockForUpdate()->findOrFail($initial->id);
            if ($s->version !== $version) {
                throw new DomainException('CARD_VERSION_CHANGED');
            }
            $preparer = $actor->id === $s->maker_id;
            $allowed = match ($action) {
                'parse' => $preparer && ($s->status === 'failed' || ($s->status === 'queued' && $s->updated_at->lte(now()->subMinutes(15)))),
                'correct', 'submit' => $preparer && in_array($s->status, ['draft', 'changes_requested'], true),
                'review' => ! $preparer && $s->status === 'submitted',
                'return' => ! $preparer && in_array($s->status, ['submitted', 'reviewed'], true),
                'approve' => ! $preparer && $actor->id !== $s->reviewer_id && $s->status === 'reviewed',
            };
            if (! $allowed) {
                throw new DomainException('CARD_STAGE_DENIED');
            }
            $packet = $this->trustedPacket($s);
            if ($action === 'parse') {
                DB::table('credit_card_parse_runs')->where('id', $s->parse_run_id)->where('status', 'queued')
                    ->update(['status' => 'failed', 'error_code' => 'CARD_PARSING_STALE', 'updated_at' => now()]);
                $this->queue($s, $actor);

                return;
            }
            $stored = $this->verifiedRows($s);
            if ($action === 'correct') {
                if (! $corrections || array_diff(array_keys($corrections), array_column($stored, 'source_row'))) {
                    throw new DomainException('CARD_CORRECTION_INVALID');
                }
                $types = array_column($stored, 'type', 'source_row');
                foreach ($packet['rows'] as &$row) {
                    $row['type'] = $corrections[$row['source_row']] ?? $types[$row['source_row']];
                }
                unset($row);
                $this->saveDraft($s, $actor, $packet, 'card.corrected');

                return;
            }
            if ($s->issues) {
                throw new DomainException('CARD_VALIDATION_INCOMPLETE');
            }
            if (in_array($s->status, ['submitted', 'reviewed'], true)) {
                $this->verifyStage($s);
            }
            $policy = app(ApprovalPolicy::class);
            if ($action !== 'submit') {
                $policy->enforce($s, $actor, $action === 'approve' ? 'approver' : 'reviewer');
            }
            if ($action === 'approve' && CreditCardStatement::where('credit_card_account_id', $s->credit_card_account_id)
                ->where('status', 'approved')->where('period_start', '<=', $s->period_end)->where('period_end', '>=', $s->period_start)->exists()) {
                throw new DomainException('CARD_PERIOD_CONFLICT');
            }
            $s->update([
                'status' => ['submit' => 'submitted', 'review' => 'reviewed', 'return' => 'changes_requested', 'approve' => 'approved'][$action],
                'reviewer_id' => $action === 'review' ? $actor->id : ($action === 'approve' ? $s->reviewer_id : null),
                'version' => $s->version + 1,
            ]);
            $event = $this->event($s, $actor, 'card.'.$s->status, $s->content_hash);
            if ($action === 'submit') {
                $policy->bind($s, $actor);
            }
            if ($action === 'approve') {
                DB::table('approved_credit_card_snapshots')->insert([
                    'credit_card_statement_id' => $s->id, 'approver_id' => $actor->id, 'checksum' => $s->content_hash,
                    'audit_event_id' => $event, 'approved_at' => now('UTC'),
                ]);
            }
        }, 3);
    }

    private function lockCard(CreditCardStatement $s): void
    {
        $card = CreditCardAccount::where('company_id', $s->company_id)->where('environment', $s->environment)
            ->where('bank_id', $s->bank_id)->where('sap_data_source_id', $s->sap_data_source_id)
            ->where('last_four', $s->last_four)->where('currency_code', $s->currency_code)
            ->lockForUpdate()->findOrFail($s->credit_card_account_id);
        if ($card->sap_data_source_id && ! SapDataSource::whereKey($card->sap_data_source_id)->where('company_id', $s->company_id)
            ->where('environment', $s->environment)->where('company_db', $s->company_db)->where('version', $s->source_version)
            ->where('is_active', true)->exists()) {
            throw new DomainException('CARD_SOURCE_CHANGED');
        }
    }

    private function saveDraft(CreditCardStatement $s, User $actor, array $packet, string $action): void
    {
        $issues = app(CreditCardParser::class)->validate($packet['header'], $packet['rows'], [
            'issuer' => $s->issuer_code, 'last_four' => $s->last_four, 'currency' => $s->currency_code,
        ]);
        $header = Arr::only($packet['header'], self::HEADER_FIELDS);
        $rows = array_map(function ($row) {
            $row['amount'] = CreditCardParser::signedAmount($row);

            return Arr::except($row, ['posting_invalid']);
        }, $packet['rows']);
        DB::table('credit_card_transactions')->where('credit_card_statement_id', $s->id)->delete();
        foreach (array_chunk($rows, 250) as $chunk) {
            DB::table('credit_card_transactions')->insert(array_map(fn ($row) => $row + ['credit_card_statement_id' => $s->id], $chunk));
        }
        $s->fill($header + ['issues' => $issues, 'status' => 'draft', 'version' => $s->version + 1, 'reviewer_id' => null]);
        $s->content_hash = $this->contentHash($s, $rows);
        $s->content_audit_id = $this->event($s, $actor, $action, $s->content_hash);
        $s->save();
    }

    private function trustedPacket(CreditCardStatement $s): array
    {
        $packet = $s->source_evidence;
        $actions = ['card.document_scanned'];
        if (! \App\Support\MalwareScanPolicy::enabled()) {
            $actions[] = 'card.document_scan_skipped';
        }
        $this->verifyEvent($s, $s->intake_audit_id, $this->hash([$s->source_checksum, $packet]), $actions);

        return $packet;
    }

    public function verifiedRows(CreditCardStatement $s): array
    {
        $rows = DB::table('credit_card_transactions')->where('credit_card_statement_id', $s->id)->orderBy('source_row')
            ->get(['source_row', 'source_page', 'transaction_date', 'posting_date', 'description', 'reference', 'type', 'amount', 'currency'])
            ->map(fn ($row) => (array) $row)->all();
        if (! $s->content_hash || ! hash_equals($s->content_hash, $this->contentHash($s, $rows))) {
            throw new DomainException('CARD_EVIDENCE_INVALID');
        }
        $this->verifyEvent($s, $s->content_audit_id, $s->content_hash, ['card.parsed', 'card.corrected']);
        if ($s->status === 'approved') {
            $snapshot = DB::table('approved_credit_card_snapshots')->where('credit_card_statement_id', $s->id)->first();
            if (! $snapshot || ! hash_equals($snapshot->checksum, $s->content_hash)) {
                throw new DomainException('CARD_EVIDENCE_INVALID');
            }
            $this->verifyEvent($s, $snapshot->audit_event_id, $s->content_hash, ['card.approved']);
            $approved = AuditEvent::find($snapshot->audit_event_id);
            if ($approved->actor_id !== $snapshot->approver_id || in_array($snapshot->approver_id, [$s->maker_id, $s->reviewer_id], true)
                || ($approved->after_data['version'] ?? null) !== $s->version) {
                throw new DomainException('CARD_EVIDENCE_INVALID');
            }
        }

        return $rows;
    }

    private function contentHash(CreditCardStatement $s, array $rows): string
    {
        return $this->hash([$s->id, $s->source_checksum, $s->parse_run_id, $s->getAttributes()['credit_card_account_id'],
            array_map(fn ($field) => $s->getAttribute($field), self::HEADER_FIELDS), $s->issues, $rows]);
    }

    private function hash(array $data): string
    {
        return app(SnapshotEvidence::class)->hash($data);
    }

    private function verifyEvent(CreditCardStatement $s, ?string $id, string $checksum, array $actions): void
    {
        $event = AuditEvent::find($id);
        if (! $event || ! in_array($event->action, $actions, true) || $event->entity_id !== $s->id ||
            $event->company_id !== $s->company_id || ($event->after_data['checksum'] ?? null) !== $checksum ||
            ! app(AuditTrailService::class)->authenticate($event->id)) {
            throw new DomainException('CARD_EVIDENCE_INVALID');
        }
    }

    private function verifyStage(CreditCardStatement $s): void
    {
        $action = 'card.'.$s->status;
        $event = AuditEvent::where('entity_id', $s->id)->where('action', $action)->orderByDesc('sequence')->first();
        $this->verifyEvent($s, $event?->id, $s->content_hash, [$action]);
        $actor = $s->status === 'reviewed' ? $s->reviewer_id : $s->maker_id;
        if ($event->actor_id !== $actor || ($event->after_data['version'] ?? null) !== $s->version) {
            throw new DomainException('CARD_EVIDENCE_INVALID');
        }
    }

    private function event(CreditCardStatement $s, User $actor, string $action, string $checksum): string
    {
        return app(AuditTrailService::class)->append('credit_cards', $action, 'credit_card_statement', $s->id,
            $actor->id, $s->company_id, after: ['status' => $s->status, 'checksum' => $checksum, 'version' => $s->version]);
    }
}
