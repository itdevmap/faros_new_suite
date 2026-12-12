<?php

namespace App\Services\Gmail;

use App\Models\BankAccount;
use App\Models\MailboxConnection;
use App\Models\OAuthChallenge;
use App\Models\User;
use App\Services\AccessControl;
use App\Services\AuditTrailService;
use DomainException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;

class GmailOAuth
{
    public function create(User $actor, #[\SensitiveParameter] array $input): MailboxConnection
    {
        app(AccessControl::class)->authorize($actor, 'admin.email');
        $d = Validator::make($input, $this->filterRules() + [
            'bank_account_id' => ['required', 'integer', 'exists:bank_accounts,id'],
            'mailbox_address' => ['required', 'email', 'regex:/^[A-Za-z0-9._+-]+@[A-Za-z0-9.-]+\.[A-Za-z]{2,}$/D', 'max:254'],
        ])->validate();

        return DB::transaction(function () use ($actor, $d) {
            app(AccessControl::class)->lockForMutation($actor, 'admin.email');
            $a = BankAccount::whereKey($d['bank_account_id'])->where('is_active', true)->lockForUpdate()->firstOrFail();
            $address = mb_strtolower($d['mailbox_address']);
            if (MailboxConnection::where('bank_account_id', $a->id)->get(['mailbox_address'])->contains(fn ($row) => $row->mailbox_address === $address)) {
                throw new DomainException('GMAIL_CONNECTION_EXISTS');
            }
            $c = MailboxConnection::create($this->filters($d) + ['id' => (string) Str::uuid(), 'company_id' => $a->company_id, 'bank_account_id' => $a->id, 'actor_id' => $actor->id, 'environment' => $a->environment, 'provider' => 'gmail', 'mailbox_address' => $address, 'is_active' => false, 'schedule_enabled' => false, 'version' => 1]);
            app(AuditTrailService::class)->append('gmail', 'mailbox.registered', 'mailbox_connection', $c->id, $actor->id, $a->company_id, after: ['environment' => $a->environment, 'status' => 'awaiting_consent']);

            return $c;
        }, 3);
    }

    public function updateFilters(User $actor, string $id, #[\SensitiveParameter] array $input): void
    {
        app(AccessControl::class)->authorize($actor, 'admin.email');
        $data = Validator::make($input, $this->filterRules() + ['version' => ['required', 'integer', 'min:1']])->validate();
        DB::transaction(function () use ($actor, $id, $data) {
            app(AccessControl::class)->lockForMutation($actor, 'admin.email');
            $mailbox = MailboxConnection::whereKey($id)->lockForUpdate()->firstOrFail();
            if ($mailbox->version !== (int) $data['version']) {
                throw new DomainException('GMAIL_CONNECTION_CHANGED');
            }
            $mailbox->update($this->filters($data) + ['history_id' => null, 'history_floor' => null, 'version' => $mailbox->version + 1]);
            app(AuditTrailService::class)->append('gmail', 'mailbox.filters_changed', 'mailbox_connection', $id, $actor->id, $mailbox->company_id, after: ['version' => $mailbox->version]);
        }, 3);
    }

    private function filterRules(): array
    {
        return [
            'allowed_senders' => ['required', 'array', 'min:1', 'max:10'],
            'allowed_senders.*' => ['required', 'email', 'regex:/^[A-Za-z0-9._+-]+@[A-Za-z0-9.-]+\.[A-Za-z]{2,}$/D', 'distinct:ignore_case', 'max:254'],
            'label_id' => ['nullable', 'regex:/^[A-Za-z0-9_-]{1,128}$/D'],
            'subject_filter' => ['nullable', 'string', 'max:120', 'not_regex:/[\p{Cc}\p{Cf}]/u'],
        ];
    }

    private function filters(#[\SensitiveParameter] array $data): array
    {
        return [
            'allowed_senders' => array_values(array_map('mb_strtolower', $data['allowed_senders'])),
            'label_id' => $data['label_id'] ?? null,
            'subject_filter' => $data['subject_filter'] ?? null,
        ];
    }

    public function configured(): bool
    {
        return is_string(config('gmail.client_id')) && str_ends_with(config('gmail.client_id'), '.apps.googleusercontent.com') && is_string(config('gmail.client_secret')) && config('gmail.client_secret') !== '';
    }

    private function configuration(): void
    {
        if (! $this->configured()) {
            throw new DomainException('GMAIL_OAUTH_NOT_CONFIGURED');
        }
        $u = parse_url((string) config('gmail.redirect_uri'));
        $a = parse_url(config('app.url'));
        if (! $u || ! isset($u['host'], $u['scheme']) || isset($u['user']) || isset($u['pass']) || isset($u['query']) || isset($u['fragment'])
            || ($u['path'] ?? '') !== '/gmail/callback' || $u['scheme'] !== ($a['scheme'] ?? '') || $u['host'] !== ($a['host'] ?? '') || ($u['port'] ?? null) !== ($a['port'] ?? null)
            || ($u['scheme'] !== 'https' && ($u['scheme'] !== 'http' || ! in_array($u['host'], ['127.0.0.1', 'localhost'], true)))) {
            throw new DomainException('GMAIL_REDIRECT_INVALID');
        }
    }

    public function start(User $actor, string $id, string $sessionId): string
    {
        app(AccessControl::class)->authorize($actor, 'admin.email');
        $this->configuration();
        $state = Str::random(64);
        $verifier = Str::random(96);
        $connection = DB::transaction(function () use ($actor, $id, $sessionId, $state, $verifier) {
            app(AccessControl::class)->lockForMutation($actor, 'admin.email');
            $c = MailboxConnection::whereKey($id)->lockForUpdate()->firstOrFail();
            OAuthChallenge::create(['id' => (string) Str::uuid(), 'mailbox_connection_id' => $id, 'user_id' => $actor->id, 'connection_version' => $c->version, 'state_hash' => hash('sha256', $state), 'session_hash' => hash_hmac('sha256', $sessionId, config('app.key')), 'verifier' => $verifier, 'expires_at' => now('UTC')->addMinutes(10)]);
            app(AuditTrailService::class)->append('gmail', 'oauth.started', 'mailbox_connection', $id, $actor->id, $c->company_id, after: ['status' => 'consent_pending']);

            return $c;
        }, 3);

        $parameters = ['client_id' => config('gmail.client_id'), 'redirect_uri' => config('gmail.redirect_uri'), 'response_type' => 'code', 'scope' => config('gmail.scope'), 'state' => $state, 'access_type' => 'offline', 'code_challenge' => rtrim(strtr(base64_encode(hash('sha256', $verifier, true)), '+/', '-_'), '='), 'code_challenge_method' => 'S256'];
        if (! $connection->is_active || empty($connection->tokens['refresh_token'])) {
            $parameters['prompt'] = 'consent';
        }

        return 'https://accounts.google.com/o/oauth2/v2/auth?'.http_build_query($parameters);
    }

    public function callback(User $actor, string $state, #[\SensitiveParameter] ?string $code, string $sessionId): void
    {
        app(AccessControl::class)->authorize($actor, 'admin.email');
        $this->configuration();
        if (strlen($state) !== 64) {
            throw new DomainException('GMAIL_STATE_INVALID');
        }
        $challenge = DB::transaction(function () use ($actor, $state, $sessionId) {
            $c = OAuthChallenge::where('state_hash', hash('sha256', $state))->lockForUpdate()->first();
            if (! $c || $c->used_at || $c->expires_at->isPast() || $c->user_id !== $actor->id || ! hash_equals($c->session_hash, hash_hmac('sha256', $sessionId, config('app.key')))) {
                throw new DomainException('GMAIL_STATE_INVALID');
            }
            $c->update(['used_at' => now('UTC')]);

            return $c;
        }, 3);
        $current = MailboxConnection::findOrFail($challenge->mailbox_connection_id);
        if ($current->version !== $challenge->connection_version) {
            throw new DomainException('GMAIL_CONNECTION_CHANGED');
        }
        if (! $code || strlen($code) > 4096) {
            throw new DomainException('GMAIL_CONSENT_NOT_COMPLETED');
        }
        // One-time state consumed before network; no replay after provider failure.
        $tokens = app(GmailApi::class)->token(['grant_type' => 'authorization_code', 'code' => $code, 'redirect_uri' => config('gmail.redirect_uri'), 'code_verifier' => $challenge->verifier]);
        $profile = app(GmailApi::class)->profile($tokens['access_token']);
        DB::transaction(function () use ($actor, $challenge, $tokens, $profile) {
            app(AccessControl::class)->lockForMutation($actor, 'admin.email');
            $c = MailboxConnection::whereKey($challenge->mailbox_connection_id)->lockForUpdate()->firstOrFail();
            if ($c->version !== $challenge->connection_version) {
                throw new DomainException('GMAIL_CONNECTION_CHANGED');
            }
            if (! is_string($profile['emailAddress'] ?? null) || mb_strtolower($profile['emailAddress']) !== $c->mailbox_address) {
                throw new DomainException('GMAIL_MAILBOX_IDENTITY_MISMATCH');
            }
            $tokens['refresh_token'] = $tokens['refresh_token'] ?: ($c->tokens['refresh_token'] ?? null);
            if (! $tokens['refresh_token']) {
                throw new DomainException('GMAIL_OFFLINE_CONSENT_REQUIRED');
            }
            $reconnect = $c->last_fetch_at || $c->consented_by || $c->is_active;
            $c->update(['tokens' => $tokens, 'is_active' => true, 'last_error' => null, 'consented_by' => $actor->id, 'schedule_enabled' => false, 'version' => $c->version + 1]);
            app(AuditTrailService::class)->append('gmail', $reconnect ? 'oauth.reconnected' : 'oauth.connected', 'mailbox_connection', $c->id, $actor->id, $c->company_id, after: ['status' => 'connected', 'version' => $c->version]);
        }, 3);
    }

    public function deactivate(User $actor, string $id, bool $revoke = false): void
    {
        app(AccessControl::class)->authorize($actor, 'admin.email');
        [$token, $company] = DB::transaction(function () use ($actor, $id, $revoke) {
            app(AccessControl::class)->lockForMutation($actor, 'admin.email');
            $c = MailboxConnection::whereKey($id)->lockForUpdate()->firstOrFail();
            $token = null;
            if ($revoke) {
                $shared = MailboxConnection::withoutGlobalScope('workspace_source')->whereKeyNot($id)
                    ->get(['mailbox_address'])->contains(fn ($other) => $other->mailbox_address === $c->mailbox_address);
                if ($c->consented_by !== $actor->id || $shared || empty($c->tokens['refresh_token'])) {
                    throw new DomainException('GMAIL_REVOCATION_NOT_PERMITTED');
                }
                $token = $c->tokens['refresh_token'];
            }
            $c->update(['is_active' => false, 'schedule_enabled' => false, 'tokens' => null, 'version' => $c->version + 1]);
            app(AuditTrailService::class)->append('gmail', 'mailbox.disconnected', 'mailbox_connection', $id, $actor->id, $c->company_id, after: ['status' => 'disconnected', 'version' => $c->version]);

            return [$token, $c->company_id];
        }, 3);
        if ($token !== null) {
            $revoked = app(GmailApi::class)->revoke($token);
            app(AuditTrailService::class)->append('gmail', 'oauth.revocation_attempted', 'mailbox_connection', $id, $actor->id, $company, after: ['status' => $revoked ? 'revoked' : 'unconfirmed']);
            if (! $revoked) {
                throw new DomainException('GMAIL_REVOCATION_UNCONFIRMED');
            }
        }
    }
}
