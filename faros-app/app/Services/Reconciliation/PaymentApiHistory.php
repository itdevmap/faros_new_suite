<?php

namespace App\Services\Reconciliation;

use App\Models\BankAccount;
use App\Models\PaymentApiReceipt;
use App\Models\SapDataSource;
use App\Models\User;
use App\Models\ZPaymentProposal;
use App\Services\AccessControl;
use App\Services\AuditTrailService;
use Carbon\CarbonImmutable;
use DomainException;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Validator;

final class PaymentApiHistory
{
    private const AUDIT = 'payment.api_posting_confirmed';

    public function available(): bool
    {
        return Schema::hasTable('payment_api_receipts');
    }

    public function forProposal(ZPaymentProposal $proposal): ?PaymentApiReceipt
    {
        $receipt = PaymentApiReceipt::find($proposal->id);
        if ($receipt) {
            $this->verify($receipt, $proposal);
        }

        return $receipt;
    }

    public function read(User $actor, BankAccount $account, string $from, string $until): LengthAwarePaginator
    {
        $workflow = app(ZPaymentWorkflow::class);
        $proposals = $workflow->proposals($actor, $account)->where('status', 'approved')->select('id');
        $receipts = PaymentApiReceipt::where('sap_data_source_id', $account->sap_data_source_id)
            ->whereIn('proposal_id', $proposals)->with('proposal')
            ->where('confirmed_at', '>=', CarbonImmutable::parse($from, 'Asia/Jakarta')->utc()->toDateTimeString())
            ->where('confirmed_at', '<', CarbonImmutable::parse($until, 'Asia/Jakarta')->addDay()->utc()->toDateTimeString())
            ->orderByDesc('confirmed_at')->orderByDesc('proposal_id')->paginate(15, ['*'], 'posted_page');

        foreach ($receipts as $receipt) {
            $proposal = $receipt->proposal;
            if (! $proposal || $proposal->status !== 'approved' || $proposal->sap_data_source_id !== $receipt->sap_data_source_id
                || $proposal->module !== $receipt->module) {
                throw new DomainException('Konfirmasi API tidak sesuai dengan usulan pembayaran.');
            }
            $workflow->verify($proposal);
            $this->verify($receipt, $proposal);
        }

        return $receipts;
    }

    /** Server-only entry point for a trusted adapter after verifying a final SAP posting response. */
    public function recordConfirmed(User $actor, BankAccount $account, string $proposalId, array $confirmation): PaymentApiReceipt
    {
        $data = Validator::make($confirmation, [
            'company_db' => ['required', 'string', 'max:128'],
            'payment_type' => ['required', 'in:IP,OP'],
            'request_id' => ['required', 'uuid'],
            'sap_doc_entry' => ['required', 'string', 'regex:/^[1-9][0-9]{0,19}$/D'],
            'sap_doc_number' => ['nullable', 'string', 'regex:/^[1-9][0-9]{0,19}$/D'],
            'sap_journal' => ['nullable', 'string', 'regex:/^[1-9][0-9]{0,19}$/D'],
        ])->validate();

        return DB::transaction(function () use ($actor, $account, $proposalId, $data) {
            $source = SapDataSource::whereKey($account->sap_data_source_id)->lockForUpdate()->firstOrFail();
            $account = BankAccount::whereKey($account->id)->lockForUpdate()->firstOrFail();
            app(PaymentFindings::class)->assertSource($account, $source);
            abort_unless(app(PaymentSubmissionScope::class)->allowsCompanyDb($source->company_db), 403);

            $workflow = app(ZPaymentWorkflow::class);
            $proposal = $workflow->proposals($actor, $account)->lockForUpdate()->findOrFail($proposalId);
            app(AccessControl::class)->lockForMutation($actor, $proposal->module.'.approve', $proposal->company_id);
            $workflow->verify($proposal);
            if ($proposal->status !== 'approved' || $source->company_db !== $data['company_db']
                || $proposal->payload['payment_type'] !== $data['payment_type']) {
                throw new DomainException('Konfirmasi API tidak sesuai dengan usulan pembayaran yang disetujui.');
            }

            $facts = ['proposal_id' => $proposal->id, 'sap_data_source_id' => $source->id, 'module' => $proposal->module,
                'request_id' => strtolower($data['request_id']), 'sap_doc_entry' => $data['sap_doc_entry'],
                'sap_doc_number' => $data['sap_doc_number'] ?? null, 'sap_journal' => $data['sap_journal'] ?? null];
            $existing = PaymentApiReceipt::find($proposal->id);
            if ($existing) {
                $this->verify($existing, $proposal);
                if ($existing->only(array_keys($facts)) !== $facts) {
                    throw new DomainException('Usulan sudah memiliki konfirmasi API yang berbeda.');
                }

                return $existing;
            }
            $receipt = new PaymentApiReceipt;
            $receipt->forceFill($facts + ['confirmed_at' => now('UTC')->toDateTimeString()]);
            $receipt->content_hash = $this->hash($receipt, $proposal);
            $receipt->save();
            app(AuditTrailService::class)->append('bank', self::AUDIT, 'payment_api_receipt', $proposal->id, $actor->id,
                $proposal->company_id, after: ['checksum' => $receipt->content_hash]);

            return $receipt;
        }, 3);
    }

    private function verify(PaymentApiReceipt $receipt, ZPaymentProposal $proposal): void
    {
        if (! hash_equals($receipt->content_hash, $this->hash($receipt, $proposal))) {
            throw new DomainException('Bukti konfirmasi API pembayaran tidak konsisten.');
        }
        app(MatchingEvidence::class)->event(self::AUDIT, $proposal->id, $receipt->content_hash);
    }

    private function hash(PaymentApiReceipt $receipt, ZPaymentProposal $proposal): string
    {
        return app(MatchingEvidence::class)->hash($receipt->only(['proposal_id', 'sap_data_source_id', 'module', 'request_id',
            'sap_doc_entry', 'sap_doc_number', 'sap_journal', 'confirmed_at']) + ['proposal_hash' => $proposal->content_hash]);
    }
}
