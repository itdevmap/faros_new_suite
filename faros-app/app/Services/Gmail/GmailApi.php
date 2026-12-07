<?php

namespace App\Services\Gmail;

use App\Models\MailboxConnection;
use App\Services\AuditTrailService;
use DomainException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;

class GmailApi
{
    public function token(#[\SensitiveParameter] array $data): array
    {
        try {
            $r = Http::asForm()->timeout(30)->connectTimeout(5)->withoutRedirecting()->withOptions(['verify' => true])->post('https://oauth2.googleapis.com/token', $data + ['client_id' => config('gmail.client_id'), 'client_secret' => config('gmail.client_secret')]);
        } catch (\Throwable) {
            throw new DomainException('GMAIL_TOKEN_TRANSPORT_FAILED');
        }
        if (! $r->successful()) {
            throw new DomainException('GMAIL_TOKEN_REJECTED');
        }
        $d = $r->json();
        $scope = explode(' ', trim($d['scope'] ?? (($data['grant_type'] ?? '') === 'refresh_token' ? config('gmail.scope') : '')));
        if (! is_array($d) || ! is_string($d['access_token'] ?? null) || ! $d['access_token'] || ($d['token_type'] ?? '') !== 'Bearer' || array_diff($scope, [config('gmail.scope')]) || ! in_array(config('gmail.scope'), $scope, true) || ! is_numeric($d['expires_in'] ?? null) || $d['expires_in'] < 1 || $d['expires_in'] > 86400) {
            throw new DomainException('GMAIL_TOKEN_SCOPE_INVALID');
        }

        return ['access_token' => $d['access_token'], 'refresh_token' => $d['refresh_token'] ?? null, 'expires_at' => now('UTC')->timestamp + (int) $d['expires_in'], 'scope' => config('gmail.scope')];
    }

    public function profile(#[\SensitiveParameter] string $token): array
    {
        return $this->getWithToken($token, 'profile');
    }

    public function get(MailboxConnection $connection, string $resource, array $query = []): array
    {
        $token = DB::transaction(function () use ($connection) {
            $c = MailboxConnection::whereKey($connection->id)->lockForUpdate()->firstOrFail();
            if (! $c->is_active || ! $c->tokens || $c->version !== $connection->version) {
                throw new DomainException('GMAIL_CONNECTION_NOT_READY');
            }
            $t = $c->tokens;
            if (($t['scope'] ?? '') !== config('gmail.scope')) {
                throw new DomainException('GMAIL_TOKEN_SCOPE_INVALID');
            }
            if (($t['expires_at'] ?? 0) <= now('UTC')->timestamp + 60) {
                if (empty($t['refresh_token'])) {
                    throw new DomainException('GMAIL_REAUTHORIZE_REQUIRED');
                }
                $new = $this->token(['grant_type' => 'refresh_token', 'refresh_token' => $t['refresh_token']]);
                $new['refresh_token'] = $new['refresh_token'] ?: $t['refresh_token'];
                $c->update(['tokens' => $new]);
                $t = $new;
                app(AuditTrailService::class)->append('gmail', 'mailbox.token_refreshed', 'mailbox_connection', $c->id, companyId: $c->company_id, after: ['status' => 'refreshed']);
            }

            return $t['access_token'];
        }, 1);

        return $this->getWithToken($token, $resource, $query);
    }

    private function getWithToken(#[\SensitiveParameter] string $token, string $resource, array $query = []): array
    {
        if (in_array($resource, ['messages/send', 'messages/trash', 'messages/untrash', 'messages/modify', 'messages/batchModify', 'messages/batchDelete', 'messages/import', 'messages/insert'], true)) {
            throw new DomainException('GMAIL_RESOURCE_FORBIDDEN');
        }
        if (! preg_match('~^(?:profile|messages|messages/[A-Za-z0-9_-]{1,256}(?:/attachments/[A-Za-z0-9_-]{1,256})?)$~D', $resource)) {
            throw new DomainException('GMAIL_RESOURCE_FORBIDDEN');
        }
        for ($attempt = 1; $attempt <= 3; $attempt++) {
            try {
                $r = Http::withToken($token)->acceptJson()->timeout(30)->connectTimeout(5)->withoutRedirecting()->withOptions(['verify' => true])->get('https://gmail.googleapis.com/gmail/v1/users/me/'.$resource, $query);
            } catch (\Throwable) {
                if ($attempt === 3) {
                    throw new DomainException('GMAIL_TRANSPORT_FAILED');
                }usleep($attempt * 100000);

                continue;
            }
            if ($r->successful()) {
                $data = $r->json();
                if (! is_array($data)) {
                    throw new DomainException('GMAIL_RESPONSE_INVALID');
                }

return $data;
            }
            if (! in_array($r->status(), [429, 502, 503, 504], true) || $attempt === 3) {
                throw new DomainException($r->status() === 401 ? 'GMAIL_REAUTHORIZE_REQUIRED' : 'GMAIL_HTTP_FAILED');
            }
            usleep($attempt * 100000);
        }
        throw new DomainException('GMAIL_HTTP_FAILED');
    }
}
