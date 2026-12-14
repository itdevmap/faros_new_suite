<?php

namespace App\Services\Parsing;

use App\Models\{AuditEvent, BankAccount, BankStatement, User};
use App\Services\{AccessControl, AuditTrailService};
use DomainException;
use Illuminate\Support\Facades\DB;

/** Explicit source-bound identity evidence; never a general account-number normalization. */
class StatementAccountConfirmation
{
    private const ACTION = 'statement.account_identity_confirmed';

    private function eligible(string $source, string $registered): bool
    {
        return $source !== $registered && ctype_digit($source) && ctype_digit($registered)
            && ltrim($source, '0') !== '' && ltrim($source, '0') === ltrim($registered, '0');
    }

    private function checksum(BankAccount $account, string $source, string $checksum): string
    {
        $key = config('intake.account_hash_key');
        if (! is_string($key) || $key === '') throw new DomainException('STATEMENT_IDENTITY_KEY_REQUIRED');
        return hash_hmac('sha256', json_encode([$account->id, $account->company_id, $account->environment,
            $account->bank_code, $account->currency_code, $account->account_number, $source, $checksum], JSON_THROW_ON_ERROR), $key);
    }

    public function matches(BankAccount $account, string $source, ?string $sourceChecksum): bool
    {
        if (! $sourceChecksum || ! $this->eligible($source, $account->account_number)) return false;
        $checksum = $this->checksum($account, $source, $sourceChecksum);
        $events = AuditEvent::where('action', self::ACTION)->where('entity_type', 'bank_account')
            ->where('entity_id', (string) $account->id)->where('company_id', $account->company_id)->get();
        foreach ($events as $event) {
            if ($event->actor_id !== null && ($event->after_data['checksum'] ?? null) === $checksum
                && ($event->after_data['reason_code'] ?? null) === 'USER_CONFIRMED_LEADING_ZERO_IDENTITY'
                && app(AuditTrailService::class)->authenticate($event->id)) return true;
        }
        return false;
    }

    public function confirm(User $actor, string $statementId): string
    {
        $initial = BankStatement::findOrFail($statementId);
        app(AccessControl::class)->authorize($actor, 'admin.companies');
        app(AccessControl::class)->authorize($actor, 'bank.statement.upload', $initial->company_id);
        return DB::transaction(function () use ($actor, $statementId) {
            app(AccessControl::class)->lockForMutation($actor, 'admin.companies');
            $statement = BankStatement::whereKey($statementId)->lockForUpdate()->firstOrFail();
            app(AccessControl::class)->lockForMutation($actor, 'bank.statement.upload', $statement->company_id);
            if (! in_array($statement->status, ['draft', 'changes_requested'], true)) throw new DomainException('STATEMENT_MAKER_DRAFT_REQUIRED');
            $account = BankAccount::whereKey($statement->bank_account_id)->lockForUpdate()->firstOrFail();
            $evidence = app(StatementEvidence::class)->check($statement);
            $source = $evidence['result']['metadata']['account'] ?? '';
            if (! $this->eligible($source, $account->account_number)) throw new DomainException('STATEMENT_IDENTITY_CONFIRMATION_INVALID');
            foreach (BankAccount::where('company_id', $account->company_id)->where('environment', $account->environment)
                ->where('bank_code', $account->bank_code)->where('is_active', true)->whereKeyNot($account->id)->get() as $other) {
                if (ctype_digit($other->account_number) && ltrim($other->account_number, '0') === ltrim($source, '0')) {
                    throw new DomainException('STATEMENT_IDENTITY_ACCOUNT_COLLISION');
                }
            }
            $checksum = $this->checksum($account, $source, $statement->source_checksum);
            $existing = AuditEvent::where('action', self::ACTION)->where('entity_type', 'bank_account')
                ->where('entity_id', (string) $account->id)->where('company_id', $account->company_id)->get()
                ->first(fn($event) => ($event->after_data['checksum'] ?? null) === $checksum);
            if ($existing) {
                if (! app(AuditTrailService::class)->authenticate($existing->id)) throw new DomainException('STATEMENT_IDENTITY_PROOF_INVALID');
                return $existing->id;
            }
            return app(AuditTrailService::class)->append('statements', self::ACTION, 'bank_account', $account->id,
                $actor->id, $account->company_id, after: ['checksum' => $checksum, 'environment' => $account->environment,
                    'reason_code' => 'USER_CONFIRMED_LEADING_ZERO_IDENTITY', 'entity_ids' => [$statement->id, $statement->statement_import_id],
                    'description' => 'User explicitly confirmed this source identity differs only by leading zero padding; original source and account master retained.']);
        }, 3);
    }
}
