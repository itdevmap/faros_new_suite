<?php

namespace App\Services\Reconciliation;

use App\Models\{BankAccount, BankAllocation, BankTransaction, ReconciliationSnapshot, User};
use App\Services\AccessControl;
use App\Support\Decimal as D;
use DomainException;

/** Document selection adapter. Money is published only by the original bank-GL workflow. */
class BankAllocationDocuments
{
    private const FAMILIES = [
        'IncomingPayments' => ['IP', 'ttReceipt'], 'VendorPayments' => ['OP', 'ttVendorPayment'],
        'Invoices' => ['AR', 'ttARInvoice'], 'PurchaseInvoices' => ['AP', 'ttAPInvoice'],
        'CreditNotes' => ['CM-AR', 'ttARCredItnote'], 'PurchaseCreditNotes' => ['CM-AP', 'ttAPCreditNote'],
    ];

    public function index(array $e, BankAccount $account, array $lines, string $cutoff): array
    {
        $journals = collect($e['objects']['JournalEntries'])->keyBy(fn ($j) => (string) $j['JdtNum']);
        $partnerReader = app(BankBusinessPartnerEvidence::class);
        $partnerIndex = $partnerReader->index($e, $cutoff);
        $linePartners = $partnerReader->forLines($e, $account, $lines, $cutoff);
        $docs = $byJournal = [];
        foreach (self::FAMILIES as $family => [$type, $journalType]) {
            foreach ($e['objects'][$family] ?? [] as $doc) {
                $docs[$family][(string) $doc['DocEntry']] = $doc;
                $byJournal[$journalType.':'.$doc['DocEntry']][] = [$family, $doc];
            }
        }
        $out = $represented = [];
        foreach ($lines as $line) {
            $je = $journals->get($line['journal_key']);
            $matches = $byJournal[($je['OriginalJournal'] ?? '').':'.($je['Original'] ?? '')] ?? [];
            [$family, $doc] = count($matches) === 1 ? $matches[0] : ['JournalEntries', $je];
            $type = self::FAMILIES[$family][0] ?? 'JE';
            $entry = (string) ($doc['DocEntry'] ?? $line['journal_key']);
            $row = $this->row($family, $type, $entry, $doc, $line, 'parent', $account, $linePartners[$line['key']] ?? []);
            if (count($matches) > 1) { $row['unavailable'] = 'Hubungan dokumen dan jurnal ambigu.'; }
            if ($family !== 'JournalEntries' && (($doc['Cancelled'] ?? null) !== 'tNO' || ($doc['DocCurrency'] ?? null) !== $account->currency_code)) {
                $row['unavailable'] = 'Pembatalan atau mata uang dokumen belum sesuai bukti rekening.';
            }
            $out[] = $row;
            $represented[$family.':'.$entry] = true;
            if (! in_array($family, ['IncomingPayments', 'VendorPayments'], true)) { continue; }
            $seenLinks = [];
            foreach ($doc['PaymentInvoices'] ?? [] as $position => $link) {
                $linkedFamily = match ((string) ($link['InvoiceType'] ?? '')) {
                    '13', 'it_Invoice' => 'Invoices', '18', 'it_PurchaseInvoice' => 'PurchaseInvoices',
                    '14', 'it_CredItnote' => 'CreditNotes', '19', 'it_PurchaseCreditNote' => 'PurchaseCreditNotes', default => null,
                };
                if (! $linkedFamily) { continue; }
                $linkedId = (string) ($link['DocEntry'] ?? '');
                $linked = $docs[$linkedFamily][$linkedId] ?? ['DocEntry' => $linkedId];
                $child = $this->row($linkedFamily, self::FAMILIES[$linkedFamily][0], $linkedId, $linked, $line, 'child:'.$linkedFamily.':'.$linkedId.':'.($link['InstallmentId'] ?? 0), $account, $partnerReader->document($linked, $linkedFamily, $partnerIndex, $cutoff));
                $child['parent_document'] = $row['document'];
                $child['parent_id'] = $row['id'];
                $child['unavailable'] = $row['unavailable'];
                $identity = $linkedFamily.':'.$linkedId.':'.($link['InstallmentId'] ?? 0);
                if (isset($seenLinks[$identity])) {
                    $child['unavailable'] = 'Hubungan invoice/installment berulang; perlu pemeriksaan bukti.';
                    $out[$seenLinks[$identity]]['unavailable'] = $child['unavailable'];
                } else { $seenLinks[$identity] = count($out); }
                if (! isset($docs[$linkedFamily][$linkedId]) || ($linked['Cancelled'] ?? null) !== 'tNO' || ($linked['DocCurrency'] ?? null) !== $account->currency_code || ! is_string($linked['CardCode'] ?? null) || trim($linked['CardCode']) === '' || ($linked['CardCode'] ?? null) !== ($doc['CardCode'] ?? null) || ! is_string($linked['DocDate'] ?? null) || substr($linked['DocDate'], 0, 10) > $cutoff || isset($link['LinkDate']) && substr($link['LinkDate'], 0, 10) > $cutoff) {
                    $child['unavailable'] = 'Invoice belum memiliki hubungan sumber, currency, BP dan tanggal yang sesuai.';
                }
                try {
                    $local = match ($line['amount_basis'] ?? null) { 'local' => true, 'foreign' => false, default => app(BankCurrencyBasis::class)->local($e, $account) };
                    if ($local === null) { throw new DomainException('BANK_GL_CURRENCY_UNPROVEN'); }
                    $field = $local ? 'SumApplied' : 'AppliedFC';
                    $child['amount'] = D::of($link[$field] ?? null, 'sap', false);
                    if (D::cmp($child['amount'], '0') <= 0) { $child['unavailable'] = 'Nominal aplikasi sumber tidak positif.'; }
                } catch (DomainException) { $child['amount'] = null; $child['unavailable'] = 'Nominal aplikasi sumber belum terbukti.'; }
                $out[] = $child;
                $represented[$linkedFamily.':'.$linkedId] = true;
            }
        }
        // Discoverable, but never create a cash leg for a standalone invoice/credit.
        foreach (self::FAMILIES as $family => [$type]) {
            foreach ($docs[$family] ?? [] as $id => $doc) {
                if (isset($represented[$family.':'.$id]) || ($doc['DocCurrency'] ?? null) !== $account->currency_code || substr($doc['DocDate'] ?? '', 0, 10) > $cutoff) { continue; }
                $line = ['key' => '', 'journal_key' => '', 'date' => substr($doc['DocDate'], 0, 10), 'amount' => '0.0000', 'signed' => '0.0000', 'currency' => $account->currency_code];
                $row = $this->row($family, $type, (string) $id, $doc, $line, 'unlinked', $account, $partnerReader->document($doc, $family, $partnerIndex, $cutoff));
                try {
                    $local = app(BankCurrencyBasis::class)->local($e, $account);
                    if ($local === null) { throw new DomainException('BANK_GL_CURRENCY_UNPROVEN'); }
                    $field = $local ? 'DocTotal' : 'DocTotalFc';
                    $row['amount'] = D::of($doc[$field] ?? null, 'sap', false);
                } catch (DomainException) { $row['amount'] = null; }
                $row['unavailable'] = 'Belum ada baris GL rekening bank yang menghubungkan dokumen ini. Tidak dapat dijadikan alokasi kas.';
                $out[] = $row;
            }
        }
        return $out;
    }

    private function row(string $family, string $type, string $id, array $doc, array $line, string $role, BankAccount $account, array $partner = []): array
    {
        // Stable across snapshots for capacity, isolated across source/company/environment/account.
        $namespace = implode('|', [$account->company_id, $account->sap_data_source_id, $account->environment, $account->id]);
        return ['id' => hash('sha256', $namespace.'|'.$family.'|'.$id.'|'.$line['key'].'|'.$role), 'family' => $family, 'type' => $type,
            'document' => $type.'-'.($doc['DocNum'] ?? $id), 'source_key' => $id, 'partner' => $partner['code'] ?? '',
            'partner_name' => $partner['name'] ?? null, 'partner_type' => $partner['type'] ?? 'unknown',
            'partner_label' => app(BankBusinessPartnerEvidence::class)->label($partner),
            'date' => $line['date'], 'currency' => $line['currency'], 'amount' => $line['amount'], 'gl_key' => $line['key'],
            'signed' => $line['signed'], 'role' => str_starts_with($role, 'child:') ? 'child' : $role,
            'parent_id' => null, 'parent_document' => null, 'unavailable' => null];
    }

    public function permission(User $actor, BankAccount $account, array $row): bool
    {
        $permission = match ($row['family']) { 'Invoices', 'CreditNotes' => 'ar.view', 'PurchaseInvoices', 'PurchaseCreditNotes' => 'ap.view', default => 'bank.match.view' };
        return app(AccessControl::class)->allows($actor, $permission, $account->company_id);
    }

    public function capacities(int $source, array $lines): array
    {
        // Authenticate original published allocations before reading their document attribution.
        $glUsed = app(BankReconciliation::class)->glConsumedBatch($source, $lines);
        $rows = BankAllocation::where('sap_data_source_id', $source)->whereIn('journal_key', array_unique(array_column($lines, 'journal_key')))->get();
        $ids = app(BankAllocationReversal::class)->active($rows)->pluck('reconciliation_snapshot_id')->unique();
        $used = [];
        foreach (ReconciliationSnapshot::whereIn('id', $ids)->get() as $s) {
            foreach ($s->payload['document_evidence'] ?? [] as $row) { $used[$row['id']] = D::add($used[$row['id']] ?? '0', $row['allocation']); }
        }
        return [$glUsed, $used];
    }

    public function resolve(array $e, BankAccount $account, string $cutoff, string $bankId, array $selections, ?array $lines = null): array
    {
        if (! $selections || count($selections) > 100) { throw new DomainException('BANK_DOCUMENT_SELECTION_INVALID'); }
        $lines ??= app(BankReconciliation::class)->lines($e, $account, $cutoff);
        $catalog = collect($this->index($e, $account, $lines, $cutoff))->keyBy('id');
        [, $used] = $this->capacities($account->sap_data_source_id, $lines);
        $selected = $roles = $amounts = $input = [];
        foreach ($selections as $item) {
            if (! is_array($item) || array_diff(array_keys($item), ['document_id', 'amount']) || ! is_string($item['document_id'] ?? null) || isset($selected[$item['document_id']])) { throw new DomainException('BANK_DOCUMENT_SELECTION_INVALID'); }
            $row = $catalog->get($item['document_id']);
            if (! $row || $row['unavailable'] || ! isset($lines[$row['gl_key']])) { throw new DomainException('BANK_DOCUMENT_LINK_REQUIRED'); }
            $amount = D::of($item['amount'] ?? null, 'plain', false);
            $cap = D::sub($row['amount'], $used[$row['id']] ?? '0');
            if (D::cmp($amount, '0') <= 0 || D::cmp($amount, $cap) > 0) { throw new DomainException('BANK_DOCUMENT_CAPACITY_EXCEEDED'); }
            $key = $row['gl_key'];
            $roles[$key][$row['role']] = true;
            if (count($roles[$key]) > 1) { throw new DomainException('BANK_DOCUMENT_DUPLICATE_CASH_LEG'); }
            $amounts[$key] = D::add($amounts[$key] ?? '0', $amount);
            $selected[$row['id']] = $row + ['allocation' => $amount];
            $input[] = ['document_id' => $row['id'], 'amount' => $amount];
        }
        ksort($amounts); ksort($selected);
        usort($input, fn ($a, $b) => strcmp($a['document_id'], $b['document_id']));
        $allocations = [];
        foreach ($amounts as $key => $amount) { $allocations[] = ['bank_transaction_id' => $bankId, 'gl_key' => $key, 'amount' => $amount]; }
        return ['allocations' => $allocations, 'document_evidence' => array_values($selected), 'document_allocations' => $input, 'allocation_bank_transaction_id' => $bankId];
    }
}
