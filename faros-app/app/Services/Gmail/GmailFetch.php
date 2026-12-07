<?php

namespace App\Services\Gmail;

use App\Jobs\FetchGmail;
use App\Models\BankAccount;
use App\Models\MailboxConnection;
use App\Models\MailFetchRun;
use App\Models\User;
use App\Services\AccessControl;
use App\Services\AuditTrailService;
use App\Services\Intake\StatementIntake;
use Carbon\CarbonImmutable;
use DomainException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;

class GmailFetch
{
    public function request(User $actor, string $id, array $input): MailFetchRun
    {
        $c = MailboxConnection::findOrFail($id);
        app(AccessControl::class)->authorize($actor, 'bank.statement.upload', $c->company_id);
        $d = Validator::make($input, ['period_start' => ['required', 'date_format:Y-m-d'], 'period_end' => ['required', 'date_format:Y-m-d', 'after_or_equal:period_start', 'before_or_equal:today'], 'request_key' => ['required', 'uuid']])->validate();
        if (strtotime($d['period_end']) - strtotime($d['period_start']) > 31 * 86400) {
            throw new DomainException('GMAIL_WINDOW_TOO_LARGE');
        }

        return DB::transaction(function () use ($actor, $id, $d) {
            $c = MailboxConnection::whereKey($id)->lockForUpdate()->firstOrFail();
            app(AccessControl::class)->lockForMutation($actor, 'bank.statement.upload', $c->company_id);
            $key = hash('sha256', $d['request_key']);
            if ($old = MailFetchRun::where('mailbox_connection_id', $id)->where('idempotency_key', $key)->first()) {
                if ($old->period_start !== $d['period_start'] || $old->period_end !== $d['period_end']) {
                    throw new DomainException('GMAIL_IDEMPOTENCY_CONFLICT');
                }

return $old;
            }
            if (! $c->is_active || ! $c->tokens || ! BankAccount::whereKey($c->bank_account_id)->where('is_active', true)->where('company_id', $c->company_id)->where('environment', $c->environment)->exists()) {
                throw new DomainException('GMAIL_CONNECTION_NOT_READY');
            }
            if (MailFetchRun::where('mailbox_connection_id', $id)->whereIn('status', ['queued', 'running'])->exists()) {
                throw new DomainException('GMAIL_FETCH_ALREADY_PENDING');
            }
            $run = MailFetchRun::create(['id' => (string) Str::uuid(), 'mailbox_connection_id' => $id, 'company_id' => $c->company_id, 'actor_id' => $actor->id, 'environment' => $c->environment, 'connection_version' => $c->version, 'period_start' => $d['period_start'], 'period_end' => $d['period_end'], 'idempotency_key' => $key, 'status' => 'queued']);
            app(AuditTrailService::class)->append('gmail', 'fetch.queued', 'mail_fetch_run', $run->id, $actor->id, $c->company_id, after: ['status' => 'queued']);
            FetchGmail::dispatch($run->id)->onQueue('email')->afterCommit();

            return $run;
        }, 3);
    }

    public function schedule(User $actor, string $id, bool $enabled): void
    {
        $c = MailboxConnection::findOrFail($id);
        app(AccessControl::class)->authorize($actor, 'bank.statement.upload', $c->company_id);
        DB::transaction(function () use ($actor, $id, $enabled, $c) {
            app(AccessControl::class)->lockForMutation($actor, 'bank.statement.upload', $c->company_id);
            $row = MailboxConnection::whereKey($id)->lockForUpdate()->firstOrFail();
            if ($enabled && (! $row->is_active || ! $row->tokens)) {
                throw new DomainException('GMAIL_CONNECTION_NOT_READY');
            }$row->update(['schedule_enabled' => $enabled, 'actor_id' => $actor->id, 'version' => $row->version + 1]);
            app(AuditTrailService::class)->append('gmail', 'mailbox.schedule_changed', 'mailbox_connection', $id, $actor->id, $row->company_id, after: ['is_active' => $enabled, 'version' => $row->version]);
        }, 3);
    }

    public function execute(string $id): void
    {
        $run = DB::transaction(function () use ($id) {
            $r = MailFetchRun::whereKey($id)->lockForUpdate()->firstOrFail();
            if ($r->status !== 'queued') {
                return null;
            }$r->update(['status' => 'running', 'started_at' => now('UTC')]);
            app(AuditTrailService::class)->append('gmail', 'fetch.started', 'mail_fetch_run', $id, $r->actor_id, $r->company_id, after: ['status' => 'running']);

            return $r;
        }, 3);
        if (! $run) {
            return;
        }
        try {
            $actor = User::findOrFail($run->actor_id);
            app(AccessControl::class)->authorize($actor, 'bank.statement.upload', $run->company_id);
            $c = MailboxConnection::findOrFail($run->mailbox_connection_id);
            $this->sameConnection($run, $c);
            $api = app(GmailApi::class);
            $processed = $imported = $skipped = 0;
            $token = null;
            $seen = [];
            $start = CarbonImmutable::parse($run->period_start, 'Asia/Jakarta')->startOfDay()->timestamp;
            $end = CarbonImmutable::parse($run->period_end, 'Asia/Jakarta')->addDay()->startOfDay()->timestamp;
            do {
                $query = ['maxResults' => 50, 'q' => 'has:attachment after:'.($start - 1).' before:'.$end.' {'.implode(' ', array_map(fn ($s) => 'from:'.$s, $c->allowed_senders)).'}'];
                if ($token) {
                    $query['pageToken'] = $token;
                }
                $list = $api->get($c, 'messages', $query);
                if (! is_array($list['messages'] ?? [])) {
                    throw new DomainException('GMAIL_RESPONSE_INVALID');
                }
                foreach ($list['messages'] ?? [] as $entry) {
                    if (++$processed > config('gmail.max_messages')) {
                        throw new DomainException('GMAIL_MESSAGE_LIMIT');
                    }
                    $messageId = $this->identifier($entry['id'] ?? '');
                    $message = $api->get($c, 'messages/'.$messageId, ['format' => 'full']);
                    if (($message['id'] ?? '') !== $messageId) {
                        throw new DomainException('GMAIL_MESSAGE_ID_MISMATCH');
                    }
                    $received = (int) floor(((int) ($message['internalDate'] ?? 0)) / 1000);
                    if ($received < $start || $received >= $end || ! $this->trustedSender($c, $message['payload']['headers'] ?? [])) {
                        $skipped++;
                        $this->progress($run, $processed, $imported, $skipped);

                        continue;
                    }
                    $parts = $this->attachments($message['payload'] ?? []);
                    foreach ($parts as $part) {
                        $body = $part['body'] ?? [];
                        $attachment = isset($body['attachmentId']) ? $this->identifier($body['attachmentId']) : 'inline_'.$this->identifier($part['partId'] ?? '0');
                        if (isset($body['attachmentId'])) {
                            $body = $api->get($c, 'messages/'.$messageId.'/attachments/'.$attachment);
                        }
                        $data = $body['data'] ?? '';
                        if (! is_string($data) || strlen($data) > ceil(config('intake.max_bytes') * 4 / 3) + 4 || ! preg_match('/^[A-Za-z0-9_=-]*$/D', $data)) {
                            throw new DomainException('GMAIL_ATTACHMENT_INVALID');
                        }
                        $bytes = base64_decode(strtr($data, '-_', '+/'), true);
                        if ($bytes === false || strlen($bytes) > config('intake.max_bytes')) {
                            throw new DomainException('GMAIL_ATTACHMENT_INVALID');
                        }
                        $tempDir = storage_path('app/private/intake-temp');
                        if (! is_dir($tempDir)) {
                            mkdir($tempDir, 0700, true);
                        }$path = tempnam($tempDir, 'gmail-');
                        try {
                            file_put_contents($path, $bytes);
                            $this->sameConnection($run, $c->fresh());
                            app(AccessControl::class)->authorize($actor, 'bank.statement.upload', $run->company_id);
                            $document = app(StatementIntake::class)->upload($actor, $c->bank_account_id, $path, $part['filename'], $c, $messageId, $attachment);
                            $document->wasRecentlyCreated ? $imported++ : $skipped++;
                        } finally {
                            if (is_file($path)) {
                                unlink($path);
                            }
                        }
                    }
                    $this->progress($run, $processed, $imported, $skipped);
                }
                $token = $list['nextPageToken'] ?? null;
                if ($token !== null && (! is_string($token) || strlen($token) > 1024 || isset($seen[$token]))) {
                    throw new DomainException('GMAIL_PAGINATION_INVALID');
                }
                if ($token) {
                    $seen[$token] = true;
                }
                if ($token && ($processed >= config('gmail.max_messages') || count($seen) > 10)) {
                    throw new DomainException('GMAIL_MESSAGE_LIMIT');
                }
            } while ($token);
            DB::transaction(function () use ($run, $actor, $c) {
                app(AccessControl::class)->lockForMutation($actor, 'bank.statement.upload', $run->company_id);
                $current = MailboxConnection::whereKey($c->id)->lockForUpdate()->firstOrFail();
                $this->sameConnection($run, $current);
                $r = MailFetchRun::whereKey($run->id)->lockForUpdate()->firstOrFail();
                if ($r->status !== 'running') {
                    throw new DomainException('GMAIL_RUN_CHANGED');
                }$r->update(['status' => 'completed', 'completed_at' => now('UTC')]);
                $current->update(['last_fetch_at' => now('UTC')]);
                app(AuditTrailService::class)->append('gmail', 'fetch.completed', 'mail_fetch_run', $run->id, $actor->id, $run->company_id, after: ['status' => 'completed', 'counts' => ['messages' => $r->processed_count, 'imports' => $r->imported_count, 'skipped' => $r->skipped_count]]);
            }, 3);
        } catch (\Throwable $e) {
            $this->failed($id, $e instanceof DomainException && preg_match('/^(GMAIL|INTAKE)_[A-Z0-9_]+$/D', $e->getMessage()) ? $e->getMessage() : 'GMAIL_FETCH_FAILED');
        }
    }

    private function progress(MailFetchRun $r, int $processed, int $imported, int $skipped): void
    {
        MailFetchRun::whereKey($r->id)->where('status', 'running')->update(['processed_count' => $processed, 'imported_count' => $imported, 'skipped_count' => $skipped]);
    }

    private function identifier(mixed $id): string
    {
        if (! is_string($id) || ! preg_match('/^[A-Za-z0-9_-]{1,256}$/D', $id)) {
            throw new DomainException('GMAIL_IDENTIFIER_INVALID');
        }

return $id;
    }

    private function sameConnection(MailFetchRun $r, MailboxConnection $c): void
    {
        if (! $c->is_active || $c->version !== $r->connection_version || $c->company_id !== $r->company_id || $c->environment !== $r->environment) {
            throw new DomainException('GMAIL_CONNECTION_CHANGED');
        }
    }

    private function trustedSender(MailboxConnection $c, #[\SensitiveParameter] array $headers): bool
    {
        $from = [];
        $auth = [];
        foreach ($headers as $h) {
            if (strcasecmp($h['name'] ?? '', 'From') === 0) {
                $from[] = $h['value'] ?? '';
            }if (strcasecmp($h['name'] ?? '', 'Authentication-Results') === 0) {
                $auth[] = $h['value'] ?? '';
            }
        }
        if (count($from) !== 1 || ! $auth || ! preg_match('/^mx\.google\.com\s*;/i', trim($auth[0])) || ! preg_match('/\bdkim=pass\b/i', $auth[0]) || ! preg_match('/\bdmarc=pass\b/i', $auth[0])) {
            return false;
        }
        $from = trim($from[0]);
        if (preg_match('/<([^<>]+)>$/D', $from, $m)) {
            $from = $m[1];
        }

        return filter_var($from, FILTER_VALIDATE_EMAIL) && in_array(mb_strtolower($from), $c->allowed_senders, true);
    }

    private function attachments(#[\SensitiveParameter] array $part, int $depth = 0): array
    {
        if ($depth > 10) {
            throw new DomainException('GMAIL_MIME_LIMIT');
        }$out = [];
        if (! empty($part['filename'])) {
            if (! is_string($part['filename']) || strlen($part['filename']) > 255) {
                throw new DomainException('GMAIL_ATTACHMENT_INVALID');
            }
            if (in_array(strtolower(pathinfo($part['filename'], PATHINFO_EXTENSION)), ['csv', 'pdf', 'xlsx'], true)) {
                $out[] = $part;
            }
        }
        if (count($part['parts'] ?? []) > 100) {
            throw new DomainException('GMAIL_MIME_LIMIT');
        }
        foreach ($part['parts'] ?? [] as $child) {
            $out = array_merge($out, $this->attachments($child, $depth + 1));
            if (count($out) > config('gmail.max_attachments')) {
                throw new DomainException('GMAIL_ATTACHMENT_LIMIT');
            }
        }

        return $out;
    }

    public function failed(string $id, string $reason = 'GMAIL_WORKER_FAILED'): void
    {
        DB::transaction(function () use ($id, $reason) {
            $r = MailFetchRun::whereKey($id)->lockForUpdate()->first();
            if (! $r || in_array($r->status,['completed', 'failed'],true)) {
                return;
            }$r->update(['status' => 'failed', 'error_code' => $reason, 'completed_at' => now('UTC')]);
            app(AuditTrailService::class)->append('gmail','fetch.failed','mail_fetch_run',$id,$r->actor_id,$r->company_id,after: ['status' => 'failed', 'reason_code' => $reason, 'counts' => ['imports' => $r->imported_count]]);
        }, 3);
    }
}
