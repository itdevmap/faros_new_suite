<?php

namespace App\Services;

use App\Models\AuthEvent;
use Illuminate\Support\Str;
use Illuminate\Support\Facades\DB;

class AuthEventRecorder
{
    public function record(string $action, ?int $userId = null, ?string $identity = null): void
    {
        DB::transaction(function () use ($action, $userId, $identity) {
            $event = AuthEvent::create([
                'user_id' => $userId,
                'request_id' => request()->attributes->get('request_id', (string) Str::uuid()),
                'action' => $action,
                'identity_hash' => $identity === null ? null : hash_hmac('sha256', mb_strtolower(trim($identity)), config('app.key')),
                'occurred_at' => now('UTC'),
            ]);
            app(AuditTrailService::class)->append('auth', $action, 'auth_event', $event->id, $userId);
        });
    }
}
