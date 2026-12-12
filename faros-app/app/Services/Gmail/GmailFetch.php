<?php

namespace App\Services\Gmail;

use App\Jobs\FetchGmail;
use App\Models\BankAccount;
use App\Models\MailboxConnection;
use App\Models\MailFetchRun;
use App\Models\User;
use App\Services\AccessControl;
use App\Services\AuditTrailService;
use App\Services\Intake\CreditCardDocuments;
use Carbon\CarbonImmutable;
use DomainException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Throwable;

class GmailFetch
{
    public static function uploadPermission(MailboxConnection $connection): string
    {
        return $connection->credit_card_account_id ? CreditCardDocuments::UPLOAD : 'bank.statement.upload';
    }

    private function documentType(MailboxConnection $connection): string
    {
        return $connection->credit_card_account_id ? 'credit_card_statement' : 'bank_statement';
    }

    public function requestSync(User $actor, string $id, array $input, bool $scheduled = false): MailFetchRun
    {
        $today = CarbonImmutable::today('Asia/Jakarta');

        return $this->request($actor, $id, [
            'period_start' => $today->subDays(config('gmail.initial_sync_days') - 1)->toDateString(),
            'period_end' => $today->toDateString(),
            'request_key' => $input['request_key'] ?? null,
        ], true, $scheduled);
    }

    public function request(User $actor, string $id, array $input, bool $checkpoint = false, bool $scheduled = false): MailFetchRun
    {
        $c = MailboxConnection::findOrFail($id);
        app(AccessControl::class)->authorize($actor, self::uploadPermission($c), $c->company_id);
        $today = CarbonImmutable::today($checkpoint ? 'Asia/Jakarta' : config('app.timezone'))->toDateString();
        $d = Validator::make($input, ['period_start' => ['required', 'date_format:Y-m-d'], 'period_end' => ['required', 'date_format:Y-m-d', 'after_or_equal:period_start', 'before_or_equal:'.$today], 'request_key' => ['required', 'uuid']])->validate();
        if (strtotime($d['period_end']) - strtotime($d['period_start']) > 31 * 86400) {
            throw new DomainException('GMAIL_WINDOW_TOO_LARGE');
        }

        return DB::transaction(function () use ($actor, $id, $d, $checkpoint, $scheduled) {
            $c = MailboxConnection::whereKey($id)->lockForUpdate()->firstOrFail();
            app(AccessControl::class)->lockForMutation($actor, self::uploadPermission($c), $c->company_id);
            if ($scheduled && (! config('gmail.sync_enabled') || ! $c->schedule_enabled || $c->actor_id !== $actor->id
                || $c->last_attempt_at?->greaterThan(now('UTC')->subMinutes(config('gmail.sync_interval_minutes'))))) {
                throw new DomainException('GMAIL_SCHEDULE_NOT_DUE');
            }
            $key = hash('sha256', $d['request_key']);
            if ($old = MailFetchRun::where('mailbox_connection_id', $id)->where('idempotency_key', $key)->first()) {
                if ($old->checkpoint_sync !== $checkpoint || (! $checkpoint && ($old->period_start !== $d['period_start'] || $old->period_end !== $d['period_end'])) || $old->document_type !== $this->documentType($c)) {
                    throw new DomainException('GMAIL_IDEMPOTENCY_CONFLICT');
                }

                return $old;
            }

            $anchor = BankAccount::whereKey($c->bank_account_id)->where('is_active', true)->where('company_id', $c->company_id)->where('environment', $c->environment)->first();
            if ($c->environment !== config('faros.data_partition') || ! $c->is_active || ! $c->tokens || ! $anchor) {
                throw new DomainException('GMAIL_CONNECTION_NOT_READY');
            }
            if (MailFetchRun::where('mailbox_connection_id', $id)->whereIn('status', ['queued', 'running'])->exists()) {
                throw new DomainException('GMAIL_FETCH_ALREADY_PENDING');
            }
            $queueDatabase = config('queue.connections.database.connection') ?: DB::getDefaultConnection();
            if ($queueDatabase !== DB::getDefaultConnection() || config('queue.connections.database.retry_after') <= config('gmail.job_timeout')) {
                throw new DomainException('GMAIL_QUEUE_NOT_READY');
            }
            $run = MailFetchRun::create([
                'document_type' => $this->documentType($c), 'id' => (string) Str::uuid(), 'mailbox_connection_id' => $id,
                'company_id' => $c->company_id, 'actor_id' => $actor->id, 'environment' => $c->environment,
                'connection_version' => $c->version, 'anchor_version' => $anchor->version,
                'period_start' => $d['period_start'], 'period_end' => $d['period_end'], 'checkpoint_sync' => $checkpoint,
                'idempotency_key' => $key, 'status' => 'queued',
            ]);
            if ($checkpoint) {
                $c->update(['last_attempt_at' => now('UTC')]);
            }
            app(AuditTrailService::class)->append('gmail', 'fetch.queued', 'mail_fetch_run', $run->id, $actor->id, $c->company_id, after: ['status' => 'queued']);
            FetchGmail::dispatch($run->id, $scheduled)->onConnection('database')->onQueue('email')->beforeCommit();

            return $run;
        }, 3);
    }

    public function schedule(User $actor, string $id, bool $enabled): void
    {
        $c = MailboxConnection::findOrFail($id);
        app(AccessControl::class)->authorize($actor, self::uploadPermission($c), $c->company_id);
        DB::transaction(function () use ($actor, $id, $enabled) {
            $row = MailboxConnection::whereKey($id)->lockForUpdate()->firstOrFail();
            app(AccessControl::class)->lockForMutation($actor, self::uploadPermission($row), $row->company_id);
            if ($enabled && (! $row->is_active || ! $row->tokens)) {
                throw new DomainException('GMAIL_CONNECTION_NOT_READY');
            }
            $row->update(['schedule_enabled' => $enabled, 'actor_id' => $actor->id, 'version' => $row->version + 1]);
            app(AuditTrailService::class)->append('gmail', 'mailbox.schedule_changed', 'mailbox_connection', $id, $actor->id, $row->company_id, after: ['is_active' => $enabled, 'version' => $row->version]);
        }, 3);
    }

    public function execute(string $id, bool $retry = false, bool $scheduled = false, bool $recover = false): void
    {
        $run = DB::transaction(function () use ($id, $recover) {
            $r = MailFetchRun::whereKey($id)->lockForUpdate()->firstOrFail();
            if ($r->environment !== config('faros.data_partition')) {
                return null;
            }
            $stale = $recover && $r->status === 'running'
                && $r->started_at?->lessThanOrEqualTo(now('UTC')->subSeconds(config('queue.connections.database.retry_after')))
                && $r->updated_at?->lessThanOrEqualTo(now('UTC')->subSeconds(config('gmail.job_timeout')));
            if ($r->status !== 'queued' && ! $stale) {
                return null;
            }
            $r->update(['status' => 'running', 'started_at' => now('UTC')]);
            app(AuditTrailService::class)->append('gmail', $stale ? 'fetch.resumed' : 'fetch.started', 'mail_fetch_run', $id, $r->actor_id, $r->company_id, after: ['status' => 'running']);

            return $r;
        }, 3);
        if (! $run) {
            return;
        }
        try {
            $actor = User::findOrFail($run->actor_id);
            $c = MailboxConnection::findOrFail($run->mailbox_connection_id);
            $deadline = hrtime(true) + (config('gmail.job_timeout') - 15) * 1_000_000_000;
            $authorize = function () use ($actor, $run, $c, $scheduled, $deadline) {
                if (hrtime(true) > $deadline) {
                    throw new DomainException('GMAIL_JOB_BUDGET_EXCEEDED');
                }
                if (($scheduled && ! config('gmail.sync_enabled')) || ! MailFetchRun::whereKey($run->id)->where('status', 'running')->where('started_at', $run->started_at)->exists()) {
                    throw new DomainException('GMAIL_RUN_CHANGED');
                }
                $this->sameConnection($run, $c->fresh());
                app(AccessControl::class)->authorize($actor, self::uploadPermission($c), $run->company_id);
            };
            $authorize();
            $this->pull($run, $c, $actor, $authorize);
        } catch (Throwable $error) {
            $code = $error instanceof DomainException && preg_match('/^(GMAIL|INTAKE)_[A-Z0-9_]+$/D', $error->getMessage())
                ? $error->getMessage() : 'GMAIL_FETCH_FAILED';
            $transient = in_array($code, [
                'GMAIL_TRANSPORT_FAILED', 'GMAIL_TOKEN_TRANSPORT_FAILED', 'GMAIL_RATE_LIMITED', 'GMAIL_STORAGE_UNAVAILABLE', 'GMAIL_JOB_BUDGET_EXCEEDED',
                'INTAKE_SCAN_TIMEOUT', 'INTAKE_SCAN_FAILED', 'INTAKE_SCAN_FILE_UNREADABLE', 'INTAKE_STORAGE_FAILED',
            ], true);
            if ($retry && $transient) {
                $this->recordFailure($id, $code, true, $run->getRawOriginal('started_at'));
                throw new DomainException($code);
            }
            $this->recordFailure($id, $code, false, $run->getRawOriginal('started_at'));
        }
    }

    private function pull(MailFetchRun $run, MailboxConnection $c, User $actor, callable $authorize): void
    {
        $history = app(GmailHistory::class);
        $intake = app(GmailMessageIntake::class);
        $visited = [];
        $skipped = 0;
        $process = function (string $id, string $start, string $end) use ($run, $c, $actor, $authorize, $intake, &$visited, &$skipped) {
            if (isset($visited[$id])) {
                return;
            }
            $visited[$id] = true;
            if (count($visited) > config('gmail.max_messages')) {
                throw new DomainException('GMAIL_MESSAGE_LIMIT');
            }
            $skipped += $intake->process($run, $c, $actor, $id, $start, $end, $authorize);
            MailFetchRun::whereKey($run->id)->where('status', 'running')->where('started_at', $run->started_at)->update([
                'processed_count' => count($visited), 'skipped_count' => $skipped,
            ]);
        };

        $checkpoint = [];
        if ($run->checkpoint_sync) {
            $checkpoint = $history->sync($c, $process);
        } else {
            $history->search($c, $run->period_start, $run->period_end, $process);
        }

        $authorize();
        DB::transaction(function () use ($run, $actor, $c, $checkpoint) {
            $current = MailboxConnection::whereKey($c->id)->lockForUpdate()->firstOrFail();
            app(AccessControl::class)->lockForMutation($actor, self::uploadPermission($current), $run->company_id);
            $this->sameConnection($run, $current);
            $r = MailFetchRun::whereKey($run->id)->lockForUpdate()->firstOrFail();
            if ($r->status !== 'running' || ! $r->started_at?->equalTo($run->started_at)) {
                throw new DomainException('GMAIL_RUN_CHANGED');
            }
            $r->update(['status' => 'completed', 'error_code' => null, 'completed_at' => now('UTC')]);
            $current->update($checkpoint + ['last_fetch_at' => now('UTC'), 'last_error' => null]);
            app(AuditTrailService::class)->append('gmail', 'fetch.completed', 'mail_fetch_run', $run->id, $actor->id, $run->company_id, after: [
                'status' => 'completed', 'counts' => ['messages' => $r->processed_count, 'imports' => $r->imported_count, 'skipped' => $r->skipped_count],
            ]);
        }, 3);
    }

    private function sameConnection(MailFetchRun $run, MailboxConnection $c): void
    {
        $anchor = BankAccount::find($c->bank_account_id);
        if ($run->environment !== config('faros.data_partition') || ! $c->is_active || ! $anchor?->is_active || $anchor->company_id !== $run->company_id
            || $anchor->environment !== $run->environment || ($run->anchor_version !== null && $anchor->version !== $run->anchor_version)
            || $c->version !== $run->connection_version || $c->company_id !== $run->company_id
            || $c->environment !== $run->environment || $run->document_type !== $this->documentType($c)) {
            throw new DomainException('GMAIL_CONNECTION_CHANGED');
        }
    }

    public function failed(string $id, string $reason = 'GMAIL_WORKER_FAILED'): void
    {
        $this->recordFailure($id, $reason, false);
    }

    private function recordFailure(string $id, string $reason, bool $retry, ?string $startedAt = null): void
    {
        DB::transaction(function () use ($id, $reason, $retry, $startedAt) {
            $mailboxId = MailFetchRun::whereKey($id)->value('mailbox_connection_id');
            if (! $mailboxId) {
                return;
            }
            $mailbox = MailboxConnection::whereKey($mailboxId)->lockForUpdate()->firstOrFail();
            $r = MailFetchRun::whereKey($id)->lockForUpdate()->firstOrFail();
            if ($mailbox->environment !== config('faros.data_partition') || in_array($r->status, ['completed', 'failed'], true) || ($startedAt !== null && $r->getRawOriginal('started_at') !== $startedAt)) {
                return;
            }
            if ($reason === 'GMAIL_WORKER_STALE' && $r->updated_at->greaterThanOrEqualTo(now('UTC')->subMinutes($r->status === 'queued' ? 30 : 16))) {
                return;
            }
            $status = $retry ? 'queued' : 'failed';
            $r->update(['status' => $status, 'error_code' => $reason, 'completed_at' => $retry ? null : now('UTC')]);
            if ($mailbox->version === $r->connection_version) {
                $changes = ['last_error' => $reason];
                if (in_array($reason, ['GMAIL_REAUTHORIZE_REQUIRED', 'GMAIL_TOKEN_SCOPE_INVALID'], true)) {
                    $changes += ['is_active' => false, 'schedule_enabled' => false, 'tokens' => null, 'version' => $mailbox->version + 1];
                }
                $mailbox->update($changes);
            }
            app(AuditTrailService::class)->append('gmail', $retry ? 'fetch.retry_pending' : 'fetch.failed', 'mail_fetch_run', $id, $r->actor_id, $r->company_id, after: [
                'status' => $status, 'reason_code' => $reason, 'counts' => ['imports' => $r->imported_count],
            ]);
        }, 3);
    }
}
