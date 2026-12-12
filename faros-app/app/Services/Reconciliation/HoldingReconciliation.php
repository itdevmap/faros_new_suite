<?php

namespace App\Services\Reconciliation;

use App\Services\Sap\SapLocalCurrency;
use App\Models\AuditEvent;
use App\Models\BankAccount;
use App\Models\BankAllocation;
use App\Models\BankTransaction;
use App\Models\HoldingPaymentLink;
use App\Models\ReconciliationCase;
use App\Models\ReconciliationSnapshot;
use App\Support\Decimal as D;
use DomainException;
use Illuminate\Support\Str;

class HoldingReconciliation
{
    public function apEvidence(string $id): ReconciliationSnapshot
    {
        $s = ReconciliationSnapshot::where('module', 'ap')->findOrFail($id);
        $case = ReconciliationCase::findOrFail($s->reconciliation_case_id);
        $audit = AuditEvent::where('action', 'recon.snapshot_completed')->where('entity_id', $s->id)->first();
        if ($case->status !== 'approved' || $case->module !== 'ap' || $case->content_hash !== $s->content_hash || ! hash_equals($s->content_hash, app(SnapshotEvidence::class)->hash($s->payload)) || ! $audit || ($audit->after_data['checksum'] ?? null) !== $s->content_hash) {
            throw new DomainException('HOLDING_AP_REVIEW_INTEGRITY');
        }

        return $s;
    }

    public function prepare(string $apSnapshotId, string $bankId, string $invoice, string $application, string $amount): array
    {
        $s = $this->apEvidence($apSnapshotId);
        $amount = D::of($amount, 'plain', false);
        if (D::cmp($amount, '0') <= 0) {
            throw new DomainException('HOLDING_POSITIVE_AMOUNT');
        }
        $row = collect($s->payload['rows'])->firstWhere('invoice_key', $invoice);
        $event = $row ? collect($row['applications'])->firstWhere('key', $application) : null;
        if (! $row || ! $event || $event['kind'] !== 'manual_ir' || $row['document_total'] === null || array_diff($row['reasons'], ['IR_COVERAGE_NOT_EXHAUSTIVE'])) {
            throw new DomainException('HOLDING_INDEPENDENT_CLEARING_REQUIRED');
        }
        $e = app(SnapshotEvidence::class)->readFinancial($s->sap_snapshot_id, app(ApReconciliation::class)->requiredObjects(), $s->cutoff);
        $tx = BankTransaction::findOrFail($bankId);
        $bank = app(BankReconciliation::class)->bank($tx, $s->cutoff);
        $account = BankAccount::whereKey($tx->bank_account_id)->where('is_active', true)->firstOrFail();
        if ($tx->company_id === $s->company_id || $tx->environment !== $s->environment || $tx->currency_code !== $s->currency_code || D::cmp($bank['signed'], '0') >= 0) {
            throw new DomainException('HOLDING_COMPANY_CURRENCY_ENVIRONMENT');
        }
        if (D::cmp(app(BankReconciliation::class)->bankConsumed($tx->id), $bank['amount']) !== 0) {
            throw new DomainException('HOLDING_BANK_NOT_FULLY_MATCHED');
        }
        $matching = [];
        $allocations = app(BankAllocationReversal::class)->active(BankAllocation::where('bank_transaction_id', $tx->id)->get());
        foreach ($allocations->pluck('reconciliation_snapshot_id')->unique()->sort() as $id) {
            $match = ReconciliationSnapshot::findOrFail($id);
            if ($match->cutoff > $s->cutoff) {
                throw new DomainException('HOLDING_MATCH_AFTER_CUTOFF');
            }if ($match->sap_data_source_id !== $account->sap_data_source_id || $match->company_id !== $tx->company_id || $match->environment !== $tx->environment) {
                throw new DomainException('HOLDING_BANK_NAMESPACE');
            }
            $bankSource = app(SnapshotEvidence::class)->readFinancial($match->sap_snapshot_id, ['JournalEntries', 'ChartOfAccounts'], $match->cutoff);
            app(BankReconciliation::class)->account($account->id, $bankSource);
            $gl = app(BankReconciliation::class)->lines($bankSource, $account, $match->cutoff);
            foreach ($match->payload['allocations'] as $allocation) {
                if ($allocation['bank_transaction_id'] === $tx->id && (! isset($gl[$allocation['gl_key']]) || $gl[$allocation['gl_key']]['amount'] !== $match->payload['gl_evidence'][$allocation['gl_key']]['amount'])) {
                    throw new DomainException('HOLDING_BANK_NAMESPACE');
                }
            }$matching[] = $match->id;
        }
        $clearing = config('sap.holding_clearing_accounts.'.$s->sap_data_source_id.'.'.$tx->company_id);
        if (! is_string($clearing) || $clearing === '') {
            throw new DomainException('HOLDING_CLEARING_ACCOUNT_UNMAPPED');
        }
        $coa = collect($e['objects']['ChartOfAccounts'])->firstWhere('Code', $clearing);
        if (! $coa || ! in_array($coa['Currency'] ?? null, [$s->currency_code, '##'], true)) {
            throw new DomainException('HOLDING_CLEARING_CURRENCY');
        }
        $je = collect($e['objects']['JournalEntries'])->first(fn ($j) => (string) $j['JdtNum'] === $event['journal_id']);
        if (! $je || ($je['OriginalJournal'] ?? null) !== 'ttJournalEntry' || substr($je['ReferenceDate'], 0, 10) > $s->cutoff) {
            throw new DomainException('HOLDING_CLEARING_JOURNAL');
        }
        if (trim($tx->reference) === '' || mb_strtoupper(trim((string) ($je['Reference'] ?? ''))) !== mb_strtoupper(trim($tx->reference))) {
            throw new DomainException('HOLDING_REFERENCE_UNPROVEN');
        }
        $control = $s->payload['control_account'];
        $ap = '0.0000';
        $offset = '0.0000';
        $lc = app(SapLocalCurrency::class)->resolve($s->sap_data_source_id);
        foreach ($je['JournalEntryLines'] ?? [] as $line) {
            $value = app(ApReconciliation::class)->lineSigned($line, $s->currency_code, $lc);
            if (D::cmp($value, '0') === 0) {
                continue;
            }
            if (($line['AccountCode'] ?? null) === $control && ($line['ShortName'] ?? null) === $row['card_code'] && D::cmp($value, '0') > 0) {
                $ap = D::add($ap, $value);
            } elseif (($line['AccountCode'] ?? null) === $clearing && D::cmp($value, '0') < 0) {
                $offset = D::add($offset, D::abs($value));
            } else {
                throw new DomainException('HOLDING_CLEARING_OFFSET_CONFLICT');
            }
        }
        if (D::cmp($ap, $offset) !== 0 || D::cmp($ap, $event['amount']) < 0) {
            throw new DomainException('HOLDING_CLEARING_OFFSET_CONFLICT');
        }
        $bankConsumed = $this->bankClaimed($bankId);
        $applicationConsumed = $this->applicationClaimed($s->sap_data_source_id, $invoice, $application);
        if (D::cmp(D::add($bankConsumed, $amount), $bank['amount']) > 0 || D::cmp(D::add($applicationConsumed, $amount), $event['amount']) > 0) {
            throw new DomainException('HOLDING_ATTRIBUTION_CAPACITY');
        }
        $companies = [$s->company_id, $tx->company_id];
        sort($companies);

        return ['kind' => 'holding_attribution', 'company_ids' => $companies, 'ap_snapshot_id' => $s->id, 'ap_content_hash' => $s->content_hash, 'bank_transaction_id' => $bankId, 'bank' => $bank, 'bank_matching_snapshots' => $matching, 'holding_source_id' => $account->sap_data_source_id, 'subsidiary_source_id' => $s->sap_data_source_id, 'holding_company_id' => $tx->company_id, 'subsidiary_company_id' => $s->company_id, 'environment' => $s->environment, 'company_db' => $s->company_db, 'invoice_key' => $invoice, 'application_key' => $application, 'application' => $event, 'ap_financial_status' => $row['status'], 'ap_open_amount' => $row['open_amount'], 'clearing_gl' => $clearing, 'clearing_journal' => $event['journal_id'], 'currency' => $s->currency_code, 'cutoff' => $s->cutoff, 'amount' => $amount, 'bank_remaining' => D::sub($bank['amount'], D::add($bankConsumed, $amount)), 'application_remaining' => D::sub($event['amount'], D::add($applicationConsumed, $amount)), 'result' => 'independent_clearing_linked', 'evidence_scope' => 'Attribution only; AP settlement comes from subsidiary source clearing, never Holding bank match; vendor relationship subject to independent review'];
    }

    public function bankClaimed(string $id): string
    {
        return $this->sum(HoldingPaymentLink::where('bank_transaction_id', $id)->get());
    }

    public function applicationClaimed(int $source, string $invoice, string $application): string
    {
        return $this->sum(HoldingPaymentLink::where('sap_data_source_id', $source)->where('invoice_key', $invoice)->where('application_key', $application)->get());
    }

    private function sum($links): string
    {
        $sum = '0.0000';
        $snapshots = [];
        foreach ($links as $link) {
            if (! isset($snapshots[$link->reconciliation_snapshot_id])) {
                $s = ReconciliationSnapshot::where('module', 'ap_hold')->findOrFail($link->reconciliation_snapshot_id);
                $a = AuditEvent::where('action', 'recon.snapshot_completed')->where('entity_id', $s->id)->first();
                if (! hash_equals($s->content_hash, app(SnapshotEvidence::class)->hash($s->payload)) || ! $a || ($a->after_data['checksum'] ?? null) !== $s->content_hash) {
                    throw new DomainException('HOLDING_LINK_INTEGRITY');
                }$snapshots[$s->id] = $s;
            }
            $p = $snapshots[$link->reconciliation_snapshot_id]->payload;
            if ($link->bank_transaction_id !== $p['bank_transaction_id'] || $link->ap_reconciliation_snapshot_id !== $p['ap_snapshot_id'] || $link->invoice_key !== $p['invoice_key'] || $link->application_key !== $p['application_key'] || $link->amount !== $p['amount'] || $link->currency_code !== $p['currency'] || $link->company_id !== $p['subsidiary_company_id'] || $link->holding_company_id !== $p['holding_company_id'] || $link->sap_data_source_id !== $p['subsidiary_source_id'] || $link->holding_sap_data_source_id !== $p['holding_source_id'] || $link->environment !== $p['environment'] || $link->company_db !== $p['company_db']) {
                throw new DomainException('HOLDING_LINK_INTEGRITY');
            }$sum = D::add($sum, $link->amount);
        }

        return $sum;
    }

    public function publish(ReconciliationSnapshot $s): void
    {
        $p = $s->payload;
        HoldingPaymentLink::create(['id' => (string) Str::uuid(), 'reconciliation_snapshot_id' => $s->id, 'ap_reconciliation_snapshot_id' => $p['ap_snapshot_id'], 'bank_transaction_id' => $p['bank_transaction_id'], 'company_id' => $p['subsidiary_company_id'], 'holding_company_id' => $p['holding_company_id'], 'sap_data_source_id' => $p['subsidiary_source_id'], 'holding_sap_data_source_id' => $p['holding_source_id'], 'environment' => $p['environment'], 'company_db' => $p['company_db'], 'invoice_key' => $p['invoice_key'], 'application_key' => $p['application_key'], 'amount' => $p['amount'], 'currency_code' => $p['currency']]);
    }
}
