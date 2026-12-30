<?php

namespace App\Services\Reconciliation;

use App\Models\BankAccount;
use App\Models\PaymentApiReceipt;
use App\Models\SapDataSource;
use App\Models\User;
use App\Models\ZPaymentProposal;
use App\Services\AccessControl;
use App\Services\AuditTrailService;
use DomainException;
use Illuminate\Support\Facades\DB;
use Throwable;

final class IncomingPaymentSubmission
{
    private const STARTED = 'payment.api_submission_started';

    public function __construct(private PaymentMiddlewareApi $api, private PaymentApiHistory $history, private ZPaymentWorkflow $workflow) {}

    public function submit(User $sender, BankAccount $account, ZPaymentProposal $proposal, ?int $cashFlowId): PaymentApiReceipt
    {
        if ($receipt = $this->existing($proposal)) {
            return $receipt;
        }
        $url = $this->api->endpoint('ip');
        $this->api->endpoint('cash_flow');
        if ($cashFlowId === null) {
            throw new DomainException('Pilih Cash Flow untuk pembayaran IP.');
        }
        if (! array_key_exists($cashFlowId, $this->api->cashFlows($proposal->company_db))) {
            throw new DomainException('Cash Flow yang dipilih tidak tersedia untuk CompanyDB ini.');
        }

        $attempt = DB::transaction(function () use ($sender, $account, $proposal, $cashFlowId) {
            $source = SapDataSource::whereKey($account->sap_data_source_id)->lockForUpdate()->firstOrFail();
            $lockedAccount = BankAccount::whereKey($account->id)->lockForUpdate()->firstOrFail();
            app(PaymentFindings::class)->assertSource($lockedAccount, $source);
            abort_unless(app(PaymentSubmissionScope::class)->allowsCompanyDb($source->company_db), 403);
            app(AccessControl::class)->lockForMutation($sender, 'ar.approve', $lockedAccount->company_id);
            $lockedProposal = $this->workflow->proposals($sender, $lockedAccount)->lockForUpdate()->findOrFail($proposal->id);
            if ($receipt = $this->existing($lockedProposal, lock: true)) {
                return $receipt;
            }

            $this->workflow->assertIncomingReady($sender, $lockedAccount, $lockedProposal);
            $payload = app(PaymentApiDraft::class)->incoming($lockedProposal, $lockedAccount, $sender->refresh(), $cashFlowId);
            $requestId = app(AuditTrailService::class)->append('bank', self::STARTED, 'z_payment_proposal', $lockedProposal->id,
                $sender->id, $lockedProposal->company_id, after: ['status' => 'pending_confirmation', 'checksum' => hash('sha256', $payload['body']),
                    'source_id' => $source->id, 'company_db' => $source->company_db, 'environment' => $source->environment]);

            return ['payload' => $payload, 'request_id' => $requestId];
        }, 3);
        if ($attempt instanceof PaymentApiReceipt) {
            return $attempt;
        }

        // The committed audit marker prevents a second write even if the remote reply or local receipt is lost.
        try {
            $confirmation = $this->api->submitIncoming($url, $proposal->company_db, $attempt['payload']['body'], $attempt['payload']['row']);

            return $this->history->recordConfirmed($sender, $account, $proposal->id, $confirmation + ['request_id' => $attempt['request_id']]);
        } catch (Throwable) {
            throw new DomainException('PAYMENT_SUBMISSION_UNCONFIRMED');
        }
    }

    private function existing(ZPaymentProposal $proposal, bool $lock = false): ?PaymentApiReceipt
    {
        $query = DB::table('audit_events')->where('action', self::STARTED)->where('entity_id', $proposal->id);
        $started = $query->when($lock, fn ($query) => $query->lockForUpdate())->first(['id']);
        $receipt = $this->history->forProposal($proposal);
        if (! $receipt && $started) {
            throw new DomainException('PAYMENT_SUBMISSION_UNCONFIRMED');
        }

        return $receipt;
    }
}
