<?php

namespace Tests\Fixtures\PaymentPosting;

use App\Models\AuditEvent;
use App\Models\FarosPaymentAttempt;
use App\Models\FarosPaymentIntent;
use App\Models\ReconciliationCase;
use App\Models\ReconciliationSnapshot;
use App\Models\SapDataSource;
use App\Models\User;
use App\Services\AccessControl;
use App\Services\AuditTrailService;
use App\Services\Reconciliation\BankDocumentHandoff;
use App\Services\Reconciliation\MatchingEvidence;
use App\Services\Reconciliation\PaymentIntentPayload;
use App\Services\Reconciliation\ReconciliationWorkflow;
use App\Services\Reconciliation\SnapshotEvidence;
use App\Services\TestDatabaseGuard;
use App\Support\Decimal;
use DomainException;
use Illuminate\Support\Facades\DB;

/** Isolated QA orchestration. No live gateway is registered. */
class PaymentPosting
{
    private const PROOF = 'payment.mock_state_changed';

    private const CAPACITY_STATES = ['VALIDATED', 'READY_TO_POST', 'POSTING', 'UNKNOWN_OUTCOME', 'MOCK_CONFIRMED'];

    public function caseStatus(User $actor, ReconciliationCase $case): ?array
    {
        if ($case->status !== 'approved' || $case->environment !== 'Testing'
            || ! app()->environment('testing') || ! config('faros_payments.mock_enabled')
            || ! in_array($case->module, ['ar', 'ap'], true)
            || ! app(AccessControl::class)->allows($actor, $case->module.'.view', $case->company_id)) {
            return null;
        }
        $this->enabled();
        $intent = FarosPaymentIntent::where('reconciliation_case_id', $case->id)->where('company_id', $case->company_id)
            ->where('sap_data_source_id', $case->sap_data_source_id)->first();
        if (! $intent) {
            return null;
        }
        try {
            $this->verify($intent);
        } catch (DomainException) {
            return ['status' => 'EVIDENCE_INVALID', 'reference' => null];
        }

        return ['status' => $intent->status, 'reference' => $intent->provider_doc_entry];
    }

    public function prepare(User $actor, string $caseId, string $handoffId, array $allocations): FarosPaymentIntent
    {
        $this->enabled();
        $case = ReconciliationCase::findOrFail($caseId);
        $this->approvedCase($case);

        return DB::transaction(function () use ($actor, $case, $handoffId, $allocations) {
            app(AccessControl::class)->lockForMutation($actor, $case->module.'.reconcile', $case->company_id);
            $this->lockSource($case->sap_data_source_id);
            $context = $this->context($actor, $case, $handoffId);
            $payload = app(PaymentIntentPayload::class)->build($case, $context, $allocations);
            $hash = app(MatchingEvidence::class)->hash($payload);
            $old = FarosPaymentIntent::where('bank_transaction_id', $context['transaction']->id)->lockForUpdate()->first();
            if ($old) {
                $this->verify($old);
                if ($old->reconciliation_case_id !== $case->id || $old->handoff_event_id !== $handoffId
                    || ! hash_equals($old->payload_hash, $hash)) {
                    throw new DomainException('PAYMENT_INTENT_CONFLICT');
                }

                return $old;
            }
            $this->assertInvoiceCapacity($payload);
            $intent = FarosPaymentIntent::create(['bank_transaction_id' => $context['transaction']->id,
                'reconciliation_case_id' => $case->id, 'handoff_event_id' => $handoffId, 'company_id' => $case->company_id,
                'sap_data_source_id' => $case->sap_data_source_id, 'environment' => $case->environment, 'company_db' => $case->company_db,
                'source_version' => $payload['source_version'], 'payment_type' => $payload['payment_type'], 'integration_mode' => 'MOCK',
                'payload' => $payload, 'payload_hash' => $hash, 'requested_by' => $actor->id, 'status' => 'VALIDATED']);
            $this->audit($intent->refresh(), $actor);

            return $intent;
        }, 3);
    }

    public function approve(User $actor, string $id): FarosPaymentIntent
    {
        $this->enabled();
        $intent = FarosPaymentIntent::findOrFail($id);

        return DB::transaction(function () use ($actor, $intent) {
            $case = ReconciliationCase::findOrFail($intent->reconciliation_case_id);
            app(AccessControl::class)->lockForMutation($actor, $case->module.'.approve', $intent->company_id);
            $this->lockSource($intent->sap_data_source_id);
            $current = FarosPaymentIntent::whereKey($intent->id)->lockForUpdate()->firstOrFail();
            $this->verify($current);
            if ($current->status === 'READY_TO_POST' && $current->approved_by === $actor->id) {
                return $current;
            }
            if ($current->status !== 'VALIDATED' || $current->requested_by === $actor->id) {
                throw new DomainException('PAYMENT_APPROVAL_REQUIRED');
            }
            $this->revalidate($actor, $current);
            $current->update(['status' => 'READY_TO_POST', 'approved_by' => $actor->id]);
            $this->audit($current, $actor);

            return $current;
        }, 3);
    }

    public function execute(User $actor, string $id, PaymentPostingGateway $gateway): FarosPaymentIntent
    {
        $this->enabled();
        $intent = FarosPaymentIntent::findOrFail($id);
        $attempt = DB::transaction(function () use ($actor, $intent) {
            app(AccessControl::class)->lockForMutation($actor, 'payments.mock.execute', $intent->company_id);
            $this->lockSource($intent->sap_data_source_id);
            $current = FarosPaymentIntent::whereKey($intent->id)->lockForUpdate()->firstOrFail();
            $this->verify($current);
            if ($current->status !== 'READY_TO_POST' || $current->attempt_count !== 0) {
                throw new DomainException('PAYMENT_ATTEMPT_NOT_ALLOWED');
            }
            $approver = User::findOrFail($current->approved_by);
            $case = ReconciliationCase::findOrFail($current->reconciliation_case_id);
            $activeApproval = app(AccessControl::class)->allows($approver, $case->module.'.approve', $current->company_id);
            try {
                if (! $activeApproval) {
                    throw new DomainException('PAYMENT_APPROVAL_REQUIRED');
                }
                $this->revalidate($actor, $current);
            } catch (DomainException) {
                $current->update(['status' => 'APPROVAL_INVALIDATED']);
                $this->audit($current, $actor);

                return null;
            }
            $attempt = FarosPaymentAttempt::create(['payment_intent_id' => $current->id, 'sequence' => 1, 'status' => 'POSTING']);
            $current->update(['status' => 'POSTING', 'attempt_count' => 1]);
            $this->audit($current, $actor);

            return $attempt;
        }, 3);
        if (! $attempt) {
            return $intent->fresh();
        }

        $identity = $this->identity($intent);
        $existing = $gateway->lookup($identity);
        if ($existing !== null) {
            return $this->record($actor, $intent, $existing, 'EXISTING_IDENTITY');
        }
        $response = $gateway->submit($identity);

        return match ($response['status'] ?? null) {
            'REJECTED' => $this->record($actor, $intent, null, 'DECLARED_REJECTION', rejected: true),
            'ACCEPTED' => $this->record($actor, $intent, $gateway->lookup($identity), 'VERIFY_AFTER_SUBMIT'),
            default => $this->record($actor, $intent, null, 'OUTCOME_UNKNOWN'),
        };
    }

    public function recover(User $actor, string $id, PaymentPostingGateway $gateway): FarosPaymentIntent
    {
        $this->enabled();
        $intent = FarosPaymentIntent::findOrFail($id);
        app(AccessControl::class)->authorize($actor, 'payments.mock.execute', $intent->company_id);
        $this->verify($intent);
        if (! in_array($intent->status, ['POSTING', 'UNKNOWN_OUTCOME'], true)) {
            throw new DomainException('PAYMENT_ATTEMPT_NOT_ALLOWED');
        }

        return $this->record($actor, $intent, $gateway->lookup($this->identity($intent)), 'LOOKUP_ONLY');
    }

    private function record(User $actor, FarosPaymentIntent $intent, ?array $response, string $reason, bool $rejected = false): FarosPaymentIntent
    {
        return DB::transaction(function () use ($actor, $intent, $response, $reason, $rejected) {
            app(AccessControl::class)->lockForMutation($actor, 'payments.mock.execute', $intent->company_id);
            $current = FarosPaymentIntent::whereKey($intent->id)->lockForUpdate()->firstOrFail();
            $this->verify($current);
            if (! in_array($current->status, ['POSTING', 'UNKNOWN_OUTCOME'], true)) {
                return $current;
            }
            $proof = $this->confirmation($current, $response);
            $status = $proof ? 'MOCK_CONFIRMED' : ($rejected ? 'POSTING_FAILED' : 'UNKNOWN_OUTCOME');
            $attempt = FarosPaymentAttempt::where('payment_intent_id', $intent->id)->where('sequence', 1)->lockForUpdate()->sole();
            $attempt->update(['status' => $status, 'reason_code' => $proof || ! $response ? $reason : 'VERIFICATION_MISMATCH',
                'response_hash' => $proof ? app(MatchingEvidence::class)->hash($proof) : null]);
            $current->update(['status' => $status, 'provider_doc_entry' => $proof['doc_entry'] ?? null,
                'provider_doc_num' => $proof['doc_num'] ?? null, 'confirmed_at' => $proof ? now('UTC') : null]);
            $this->audit($current, $actor);

            return $current;
        }, 3);
    }

    private function confirmation(FarosPaymentIntent $intent, ?array $response): ?array
    {
        if (! $response || ($response['canceled'] ?? null) !== false || ! is_array($response['identity'] ?? null)
            || ! hash_equals(app(MatchingEvidence::class)->hash($this->identity($intent)), app(MatchingEvidence::class)->hash($response['identity']))) {
            return null;
        }
        foreach (['doc_entry', 'doc_num'] as $key) {
            if (! is_string($response[$key] ?? null) || ! preg_match('/^[A-Z0-9-]{1,32}$/D', $response[$key])) {
                return null;
            }
        }

        return ['doc_entry' => $response['doc_entry'], 'doc_num' => $response['doc_num'], 'payload_hash' => $intent->payload_hash];
    }

    private function context(User $actor, ReconciliationCase $case, string $handoffId): array
    {
        $context = app(BankDocumentHandoff::class)->read($actor, $handoffId, $case->module);
        $link = AuditEvent::where('action', 'bank.document_handoff_linked')->where('entity_id', $context['transaction']->id)
            ->orderByDesc('sequence')->first();
        if (! $link || ($link->after_data['entity_ids'] ?? null) !== ['case' => $case->id, 'handoff' => $handoffId]
            || ($link->after_data['checksum'] ?? null) !== $case->content_hash || ! app(AuditTrailService::class)->authenticate($link->id)) {
            throw new DomainException('PAYMENT_HANDOFF_REQUIRED');
        }

        return $context;
    }

    private function revalidate(User $actor, FarosPaymentIntent $intent): void
    {
        $case = ReconciliationCase::findOrFail($intent->reconciliation_case_id);
        $this->approvedCase($case);
        $context = $this->context($actor, $case, $intent->handoff_event_id);
        $allocations = array_map(fn ($allocation) => array_intersect_key($allocation, ['invoice' => true, 'amount' => true]), $intent->payload['allocations']);
        $payload = app(PaymentIntentPayload::class)->build($case, $context, $allocations);
        if (! hash_equals($intent->payload_hash, app(MatchingEvidence::class)->hash($payload))) {
            throw new DomainException('PAYMENT_APPROVAL_REQUIRED');
        }
    }

    private function approvedCase(ReconciliationCase $case): void
    {
        app(ReconciliationWorkflow::class)->integrity($case);
        $snapshot = ReconciliationSnapshot::where('reconciliation_case_id', $case->id)->first();
        if ($case->status !== 'approved' || $case->environment !== 'Testing' || ! in_array($case->module, ['ar', 'ap'], true)
            || ($case->payload['kind'] ?? null) !== 'document_review' || ! $snapshot || $snapshot->content_hash !== $case->content_hash
            || ! hash_equals($snapshot->content_hash, app(SnapshotEvidence::class)->hash($snapshot->payload))) {
            throw new DomainException('PAYMENT_APPROVAL_REQUIRED');
        }
        app(MatchingEvidence::class)->event('recon.snapshot_completed', $snapshot->id, $snapshot->content_hash);
    }

    private function assertInvoiceCapacity(array $payload): void
    {
        $used = [];
        $pending = FarosPaymentIntent::where('sap_data_source_id', $payload['source_id'])->where('environment', $payload['environment'])
            ->where('payment_type', $payload['payment_type'])->whereIn('status', self::CAPACITY_STATES)->lockForUpdate()->get();
        foreach ($pending as $intent) {
            $this->verify($intent);
            foreach ($intent->payload['allocations'] as $allocation) {
                $key = $allocation['invoice'];
                $used[$key] = Decimal::add($used[$key] ?? '0', $allocation['amount']);
            }
        }
        foreach ($payload['allocations'] as $allocation) {
            if (Decimal::cmp(Decimal::add($used[$allocation['invoice']] ?? '0', $allocation['amount']), $allocation['capacity']) > 0) {
                throw new DomainException('PAYMENT_ALLOCATION_CAPACITY');
            }
        }
    }

    private function lockSource(int $id): void
    {
        SapDataSource::whereKey($id)->where('environment', 'Testing')->lockForUpdate()->firstOrFail();
    }

    private function identity(FarosPaymentIntent $intent): array
    {
        return ['source_app' => 'FAROS', 'schema' => 1, 'tx_id' => $intent->id, 'mode' => 'MOCK',
            'payload_hash' => $intent->payload_hash, 'payload' => $intent->payload];
    }

    private function proof(FarosPaymentIntent $intent): string
    {
        return app(MatchingEvidence::class)->hash($intent->only(['id', 'bank_transaction_id', 'handoff_event_id',
            'reconciliation_case_id', 'company_id', 'sap_data_source_id', 'environment', 'company_db', 'source_version',
            'payment_type', 'integration_mode', 'payload_hash', 'status', 'requested_by', 'approved_by', 'attempt_count',
            'provider_doc_entry', 'provider_doc_num', 'confirmed_at']));
    }

    private function audit(FarosPaymentIntent $intent, User $actor): void
    {
        app(AuditTrailService::class)->append('payment', self::PROOF, 'faros_payment_intent', $intent->id,
            $actor->id, $intent->company_id, after: ['checksum' => $this->proof($intent), 'status' => $intent->status]);
    }

    private function verify(FarosPaymentIntent $intent): void
    {
        if ($intent->integration_mode !== 'MOCK' || $intent->environment !== 'Testing'
            || ! hash_equals($intent->payload_hash, app(MatchingEvidence::class)->hash($intent->payload))) {
            throw new DomainException('PAYMENT_INTENT_INTEGRITY');
        }
        app(MatchingEvidence::class)->event(self::PROOF, $intent->id, $this->proof($intent));
    }

    private function enabled(): void
    {
        if (! app()->environment('testing') || ! config('faros_payments.mock_enabled')) {
            throw new DomainException('PAYMENT_POSTING_BLOCKED');
        }
        TestDatabaseGuard::assertSafe(app()->environment(), config('database.connections.'.config('database.default')), app()->configurationIsCached());
    }
}
