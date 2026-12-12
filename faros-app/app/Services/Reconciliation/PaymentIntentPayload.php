<?php

namespace App\Services\Reconciliation;

use App\Services\Sap\SapLocalCurrency;
use App\Models\ReconciliationCase;
use App\Support\Decimal;
use DomainException;
use Illuminate\Support\Facades\Validator;

/** Canonical payment payload before provider mapping. */
class PaymentIntentPayload
{
    public function build(ReconciliationCase $case, array $context, array $allocations): array
    {
        $validated = Validator::make(['allocations' => $allocations], [
            'allocations' => 'required|array|min:1|max:100', 'allocations.*' => 'required|array:invoice,amount',
            'allocations.*.invoice' => ['required', 'string', 'regex:/^[1-9][0-9]{0,19}$/D', 'distinct'],
            'allocations.*.amount' => 'required|string|max:32',
        ])->validate()['allocations'];
        $engine = app(ReconciliationWorkflow::class)->documentEngine($case->module);
        $evidence = app(SnapshotEvidence::class)->readFinancial($case->sap_snapshot_id, $engine->requiredObjects(), $case->cutoff);
        $family = $case->module === 'ar' ? 'Invoices' : 'PurchaseInvoices';
        $invoices = collect($evidence['objects'][$family])->keyBy('DocEntry');
        $rows = collect($case->payload['rows'])->keyBy('invoice_key');
        $localCurrency = app(SapLocalCurrency::class)->resolve($evidence['source']);
        if (! $localCurrency) {
            throw new DomainException('PAYMENT_CURRENCY_UNPROVEN');
        }
        $partner = null;
        $lines = [];
        foreach ($validated as $allocation) {
            $id = $allocation['invoice'];
            $row = $rows->get($id);
            $invoice = $invoices->get($id);
            $amount = Decimal::of($allocation['amount'], 'plain', false);
            $bp = $invoice['CardCode'] ?? null;
            if (! $row || ! $invoice || ! is_string($bp) || $bp === '' || ($partner !== null && $partner !== $bp)
                || ($invoice['DocCurrency'] ?? null) !== $case->currency_code || ($invoice['Cancelled'] ?? null) !== 'tNO'
                || ($invoice['DocumentStatus'] ?? null) !== 'bost_Open' || $row['open_amount'] === null
                || app(DocumentExposure::class)->hasDrawnAdvance($invoice) || Decimal::cmp($amount, '0') <= 0) {
                throw new DomainException('PAYMENT_INVOICE_UNPROVEN');
            }
            $foreign = $case->currency_code !== $localCurrency;
            $native = Decimal::sub(Decimal::of($invoice[$foreign ? 'DocTotalFc' : 'DocTotal'] ?? null, 'sap', false),
                Decimal::of($invoice[$foreign ? 'PaidToDateFC' : 'PaidToDate'] ?? null, 'sap', false));
            if (Decimal::cmp($amount, $row['open_amount']) > 0 || Decimal::cmp($amount, $native) > 0) {
                throw new DomainException('PAYMENT_ALLOCATION_CAPACITY');
            }
            $partner = $bp;
            $lines[$id] = ['invoice' => $id, 'object_type' => $case->module === 'ar' ? 13 : 18, 'amount' => $amount,
                'capacity' => Decimal::cmp($native, $row['open_amount']) < 0 ? $native : $row['open_amount']];
        }
        ksort($lines, SORT_STRING);
        $cash = Decimal::sum(array_column($lines, 'amount'));
        if (Decimal::cmp($cash, $context['remaining']) !== 0) {
            throw new DomainException('PAYMENT_BANK_CAPACITY_MISMATCH');
        }

        return ['case_id' => $case->id, 'case_hash' => $case->content_hash, 'bank_transaction_id' => $context['transaction']->id,
            'bank_fingerprint' => $context['transaction']->fingerprint, 'company_id' => $case->company_id,
            'source_id' => $case->sap_data_source_id, 'environment' => $case->environment, 'company_db' => $case->company_db,
            'source_version' => $context['run']->source_version, 'payment_type' => $case->module === 'ar' ? 'incoming' : 'outgoing',
            'partner' => $partner, 'currency' => $case->currency_code, 'bank_gl' => $context['account']->gl_account,
            'document_date' => $context['transaction']->transaction_date, 'amount' => $cash, 'allocations' => array_values($lines)];
    }
}
