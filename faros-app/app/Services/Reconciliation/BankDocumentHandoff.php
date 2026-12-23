<?php

namespace App\Services\Reconciliation;

use App\Models\AuditEvent;
use App\Models\BankAccount;
use App\Models\BankMatchCurrent;
use App\Models\BankMatchingRun;
use App\Models\BankMatchResult;
use App\Models\BankTransaction;
use App\Models\ReconciliationCase;
use App\Models\SapDataSource;
use App\Models\User;
use App\Services\AccessControl;
use App\Services\AuditTrailService;
use App\Support\Decimal;
use DomainException;
use Illuminate\Support\Facades\DB;

class BankDocumentHandoff
{
    private const OPENED = 'bank.document_handoff_opened';

    private const LINKED = 'bank.document_handoff_linked';

    public function open(User $actor, string $transactionId, string $module, string $snapshotId, string $cutoff): AuditEvent
    {
        $transaction = BankTransaction::findOrFail($transactionId);
        $this->authorize($actor, $module, $transaction->company_id, true);

        return DB::transaction(function () use ($actor, $transaction, $module, $snapshotId, $cutoff) {
            app(AccessControl::class)->lockForMutation($actor, 'bank.match.create', $transaction->company_id);
            app(AccessControl::class)->lockForMutation($actor, $module.'.reconcile', $transaction->company_id);
            $account = BankAccount::findOrFail($transaction->bank_account_id);
            SapDataSource::whereKey($account->sap_data_source_id)->lockForUpdate()->firstOrFail();
            $account = BankAccount::whereKey($account->id)->lockForUpdate()->firstOrFail();
            $context = $this->eligible($transaction, $account, $snapshotId, $cutoff, $module);
            $existing = AuditEvent::where('action', self::OPENED)->where('entity_id', $transaction->id)->orderByDesc('sequence')->first();
            if ($existing && ($existing->after_data['checksum'] ?? null) === $this->hash($context)) {
                $this->authenticate($existing);

                return $existing;
            }

            return AuditEvent::findOrFail(app(AuditTrailService::class)->append('bank', self::OPENED, 'bank_transaction', $transaction->id,
                $actor->id, $transaction->company_id, after: ['checksum' => $this->hash($context), 'status' => $module,
                    'reason_code' => 'NO_RELIABLE_CANDIDATE', 'entity_ids' => ['snapshot' => $snapshotId, 'run' => $context['run']->id]]));
        }, 3);
    }

    public function read(User $actor, string $id, string $module): array
    {
        $event = AuditEvent::where('action', self::OPENED)->whereIn('company_id', app(AccessControl::class)->companyIds($actor, 'bank.match.view'))->findOrFail($id);
        $this->authenticate($event);
        abort_unless(($event->after_data['status'] ?? null) === $module, 404);
        $transaction = BankTransaction::where('company_id', $event->company_id)->findOrFail($event->entity_id);
        $this->authorize($actor, $module, $transaction->company_id, false);
        $account = BankAccount::findOrFail($transaction->bank_account_id);
        $run = BankMatchingRun::findOrFail($event->after_data['entity_ids']['run']);
        $context = $this->eligible($transaction, $account, $event->after_data['entity_ids']['snapshot'], $run->cutoff, $module);
        if (! hash_equals($event->after_data['checksum'], $this->hash($context))) {
            throw new DomainException('BANK_HANDOFF_CHANGED');
        }

        return $context + ['event' => $event];
    }

    public function filters(array $context): array
    {
        return ['company_id' => $context['transaction']->company_id, 'source_id' => $context['run']->sap_data_source_id,
            'environment' => $context['run']->environment, 'cutoff' => $context['run']->cutoff,
            'currency' => $context['transaction']->currency_code];
    }

    public function linkedCase(User $actor, BankTransaction $transaction): ?ReconciliationCase
    {
        $event = AuditEvent::where('action', self::LINKED)->where('entity_id', $transaction->id)
            ->where('company_id', $transaction->company_id)->orderByDesc('sequence')->first();
        if (! $event) {
            return null;
        }
        $this->authenticate($event);
        $case = ReconciliationCase::findOrFail($event->after_data['entity_ids']['case']);
        if (! app(AccessControl::class)->allows($actor, $case->module.'.view', $case->company_id)) {
            return null;
        }
        app(ReconciliationWorkflow::class)->integrity($case);
        if ($case->company_id !== $transaction->company_id || $case->environment !== $transaction->environment
            || $case->currency_code !== $transaction->currency_code || $case->content_hash !== ($event->after_data['checksum'] ?? null)) {
            throw new DomainException('BANK_HANDOFF_CHANGED');
        }

        return $case;
    }

    /** Called in the same source-locked transaction that creates the document case. */
    public function link(User $actor, string $handoffId, ReconciliationCase $case): void
    {
        if (DB::transactionLevel() === 0) {
            throw new DomainException('BANK_HANDOFF_CHANGED');
        }
        $context = $this->read($actor, $handoffId, $case->module);
        $transaction = $context['transaction'];
        $run = $context['run'];
        if ($case->maker_id !== $actor->id || $case->company_id !== $transaction->company_id
            || $case->sap_data_source_id !== $run->sap_data_source_id || $case->environment !== $run->environment
            || $case->company_db !== $run->company_db || $case->currency_code !== $transaction->currency_code
            || $case->cutoff !== $run->cutoff) {
            throw new DomainException('BANK_HANDOFF_CHANGED');
        }
        $existing = AuditEvent::where('action', self::LINKED)->where('entity_id', $transaction->id)->orderByDesc('sequence')->first();
        if ($existing) {
            $this->authenticate($existing);
            $linkedCase = ReconciliationCase::findOrFail($existing->after_data['entity_ids']['case']);
            app(ReconciliationWorkflow::class)->integrity($linkedCase);
            if ($linkedCase->id === $case->id) {
                return;
            }
            if ($linkedCase->status !== 'rejected') {
                throw new DomainException('BANK_HANDOFF_ALREADY_LINKED');
            }
        }
        app(AuditTrailService::class)->append('bank', self::LINKED, 'bank_transaction', $transaction->id, $actor->id,
            $transaction->company_id, after: ['checksum' => $case->content_hash, 'status' => $case->module,
                'entity_ids' => ['case' => $case->id, 'handoff' => $handoffId]]);
    }

    private function eligible(BankTransaction $transaction, BankAccount $account, string $snapshotId, string $cutoff, string $module): array
    {
        $state = BankMatchCurrent::whereKey($transaction->id)->first();
        if (! $state || $state->matching_status !== 'UNMATCHED' || $state->reconciliation_case_id || ! $state->bank_match_result_id) {
            throw new DomainException('BANK_HANDOFF_UNAVAILABLE');
        }
        app(BankMatchingState::class)->verify($state);
        $result = BankMatchResult::findOrFail($state->bank_match_result_id);
        $run = BankMatchingRun::findOrFail($result->bank_matching_run_id);
        $matching = app(SmartBankMatching::class);
        $matching->runIntegrity($run);
        $matching->resultIntegrity($result);
        $evidence = app(SnapshotEvidence::class)->publishedContext($snapshotId, ['ChartOfAccounts', 'JournalEntries', 'IncomingPayments', 'VendorPayments'], $cutoff);
        $engine = app(BankReconciliation::class);
        $engine->account($account->id, $evidence);
        $bank = $engine->bank($transaction, $cutoff);
        $direction = Decimal::cmp($bank['signed'], '0');
        if ($run->status !== 'completed' || $run->cutoff !== $cutoff || !app(PublicationIdentity::class)->same(\App\Models\SapSnapshot::findOrFail($run->sap_snapshot_id), $evidence['snapshot'])
            || $run->source_version !== $evidence['source']->version || $run->bank_account_id !== $account->id
            || $result->bank_transaction_id !== $transaction->id || $result->reason_code !== 'NO_RELIABLE_CANDIDATE'
            || $result->candidate_count !== 0 || $direction !== ($module === 'ar' ? 1 : -1)
            || Decimal::cmp($engine->bankConsumed($transaction->id), '0') !== 0) {
            throw new DomainException('BANK_HANDOFF_UNAVAILABLE');
        }

        return compact('transaction', 'account', 'run', 'module') + ['remaining' => $bank['amount']];
    }

    private function hash(array $context): string
    {
        return app(MatchingEvidence::class)->hash([$context['transaction']->id, $context['transaction']->fingerprint,
            $context['account']->id, $context['account']->version, $context['account']->gl_account,
            $context['run']->content_hash, $context['module'], $context['remaining']]);
    }

    private function authorize(User $actor, string $module, int $company, bool $write): void
    {
        if (! in_array($module, ['ar', 'ap'], true)) {
            throw new DomainException('BANK_HANDOFF_UNAVAILABLE');
        }
        $access = app(AccessControl::class);
        $access->authorize($actor, 'bank.match.view', $company);
        $access->authorize($actor, $module.'.view', $company);
        if ($write) {
            $access->authorize($actor, 'bank.match.create', $company);
            $access->authorize($actor, $module.'.reconcile', $company);
        }
    }

    private function authenticate(AuditEvent $event): void
    {
        if (! app(AuditTrailService::class)->authenticate($event->id)) {
            throw new DomainException('BANK_HANDOFF_CHANGED');
        }
    }
}
