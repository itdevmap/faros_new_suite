<?php

namespace App\Services\Reconciliation;

use App\Models\BankAccount;
use App\Models\SapSnapshotRow;
use App\Models\User;
use App\Models\ZPaymentProposal;
use App\Services\UserNik;
use App\Support\Decimal;
use Carbon\CarbonImmutable;
use DomainException;

/** Prepares known fields from the approved FAROS proposal without contacting the payment API. */
final class PaymentApiDraft
{
    public function preview(ZPaymentProposal $proposal, BankAccount $account, User $sender): array
    {
        if ($proposal->bank_account_id !== $account->id || $proposal->sap_data_source_id !== $account->sap_data_source_id
            || $proposal->company_id !== $account->company_id || $proposal->environment !== $account->environment) {
            throw new DomainException('Rekening tidak sesuai dengan usulan pembayaran.');
        }
        $family = $proposal->module === 'ar' ? 'Invoices' : 'PurchaseInvoices';
        $invoice = $this->invoice($proposal, $family);
        $payment = $proposal->payload;
        $today = CarbonImmutable::today('Asia/Jakarta')->toDateString();
        $nik = app(UserNik::class)->forAccount($sender);
        $pendingSender = $nik === null ? ['User'] : [];
        $common = [
            'DB' => $proposal->company_db,
            'DocDate' => $today,
            'DocDueDate' => $today,
            'TaxDate' => $today,
            'TransferDate' => $today,
            'Currency' => $payment['currency'],
            'Project' => '',
            'User' => $nik,
            'Remarks' => is_string($invoice['Comments'] ?? null) ? $invoice['Comments'] : '',
            'FeeTransfer' => 0,
        ];
        $application = ['WTax' => 0, 'Disc' => 0, 'NilaiBayar' => $payment['outstanding']];
        $documentNumber = isset($invoice['DocNum']) ? (string) $invoice['DocNum'] : null;

        if ($proposal->module === 'ap') {
            return ['payment_type' => 'OP', 'status' => 'DRAFT', 'common_fields' => $common,
                'invoice' => ['doc_entry' => $proposal->invoice_key, 'doc_number' => $documentNumber,
                    'vendor_code' => $payment['partner'], 'vendor_name' => $invoice['CardName'] ?? null] + $application,
                'bank_gl' => $account->gl_account, 'pending' => ['OP_CONTRACT', ...$pendingSender]];
        }

        $row = ['NoIP' => 'IP.FAROS.'.strtoupper(str_replace('-', '', $proposal->id)),
            'CustCode' => $payment['partner'], 'CustName' => $invoice['CardName'] ?? null] + $common + [
                'TipeIncoming' => (string) config('z_payments.incoming_type'),
                'TotalBayar' => $payment['outstanding'], 'BayarLebih' => 'N', 'CashAccount' => '', 'JumlahCash' => 0,
                'TransferAccount' => $account->gl_account, 'JumlahTransfer' => $payment['outstanding'],
                'Invoice' => [['NoAR' => $documentNumber] + $application],
            ];
        $pending = ['CashFlowID', 'TransferAccountFormat', ...$pendingSender];
        if (! preg_match('/^[0-9]{1,8}$/D', $row['TipeIncoming'])) {
            $pending[] = 'TipeIncoming';
        }
        if (! $row['CustName']) {
            $pending[] = 'CustName';
        }
        if (! $documentNumber) {
            $pending[] = 'NoAR';
        }

        return ['payment_type' => 'IP', 'status' => 'DRAFT', 'payload' => [$row], 'pending' => $pending];
    }

    public function incoming(ZPaymentProposal $proposal, BankAccount $account, User $sender, int $cashFlowId): array
    {
        $row = $this->preview($proposal, $account, $sender)['payload'][0] ?? null;
        if (! is_array($row) || ! is_string($row['CustName']) || blank($row['CustName']) || $row['User'] === null
            || ! preg_match('/^[1-9][0-9]{0,19}$/D', $row['Invoice'][0]['NoAR'] ?? '') || ! preg_match('/^[0-9]{1,8}$/D', $row['TipeIncoming'])) {
            throw new DomainException('Identitas invoice, NIK, atau tipe Incoming Payment belum lengkap.');
        }

        $coa = $this->sourceRow($proposal, 'ChartOfAccounts', $account->gl_account ?? '');
        if (($coa['Code'] ?? null) !== $account->gl_account || blank($account->gl_account)) {
            throw new DomainException('Akun transfer belum dapat diverifikasi.');
        }
        $row['TransferAccount'] = filled($coa['FormatCode'] ?? null) ? $coa['FormatCode'] : $account->gl_account;
        $amount = Decimal::of($row['TotalBayar'], negative: false);
        if (Decimal::cmp($amount, '0') <= 0 || ! is_string($row['TransferAccount']) || blank($row['TransferAccount'])) {
            throw new DomainException('Nominal atau akun transfer belum valid.');
        }

        $row['CashFlowID'] = $cashFlowId;
        $row['TotalBayar'] = $row['JumlahTransfer'] = $row['Invoice'][0]['NilaiBayar'] = $amount;
        // These three decimal strings have been normalized above. Emit exact JSON numbers without converting them to floats.
        $body = preg_replace('/("(?:TotalBayar|JumlahTransfer|NilaiBayar)":)"([0-9]+\.[0-9]{4})"/', '$1$2',
            json_encode([$row], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE), count: $amountFields);
        if ($amountFields !== 3) {
            throw new DomainException('Nominal payload IP tidak dapat disiapkan.');
        }

        return ['row' => $row, 'body' => $body];
    }

    private function invoice(ZPaymentProposal $proposal, string $family): array
    {
        $invoice = $this->sourceRow($proposal, $family, $proposal->invoice_key);
        if ((string) ($invoice['DocEntry'] ?? '') !== $proposal->invoice_key
            || ($invoice['CardCode'] ?? null) !== $proposal->payload['partner']
            || ($invoice['DocCurrency'] ?? null) !== $proposal->payload['currency']) {
            throw new DomainException('Detail invoice untuk menyusun payload belum dapat diverifikasi.');
        }

        return $invoice;
    }

    private function sourceRow(ZPaymentProposal $proposal, string $family, string $key): array
    {
        $evidence = app(SnapshotEvidence::class);
        $context = $evidence->historicalContext($proposal->sap_snapshot_id, [$family], $proposal->cutoff);
        $snapshot = $context['snapshot'];
        $rows = SapSnapshotRow::where('sap_snapshot_id', $snapshot->id)->where('object_type', $family)
            ->where('source_key', $key)->limit(2)->get();
        $row = $rows->count() === 1 ? $rows->first() : null;
        $payload = $row?->payload;
        if (! $row || ! is_array($payload) || $row->company_id !== $proposal->company_id || $row->sap_data_source_id !== $proposal->sap_data_source_id
            || $row->environment !== $proposal->environment || $row->company_db !== $proposal->company_db
            || ! hash_equals($row->version_hash, $evidence->hash($payload))) {
            throw new DomainException('Bukti SAP untuk menyusun payload belum dapat diverifikasi.');
        }

        return $payload;
    }
}
