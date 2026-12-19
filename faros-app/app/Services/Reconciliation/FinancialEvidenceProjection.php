<?php

namespace App\Services\Reconciliation;

/** Analysis fields only; called AFTER authenticating the complete original row. No coercion/defaults. */
class FinancialEvidenceProjection
{
    /** Module analysis never consumes invoice item lines or journal narrative text.
     * Full raw rows are authenticated before calling this method. Credit base links,
     * all payment allocations and every monetary journal sibling remain intact.
     */
    public function documentRow(string $object, array $row): array
    {
        $result = $this->row($object, $row);
        if (in_array($object, ['Invoices', 'PurchaseInvoices', 'DownPayments', 'PurchaseDownPayments'], true)) unset($result['DocumentLines']);
        if ($object === 'JournalEntries') {
            unset($result['Memo'], $result['Reference']);
            if (is_array($result['JournalEntryLines'] ?? null)) {
                foreach ($result['JournalEntryLines'] as &$line) {
                    if (is_array($line)) unset($line['Reference1'], $line['LineMemo']);
                }
                unset($line);
            }
        }
        return $result;
    }

    public function row(string $object, array $row): array
    {
        if ($object === 'InternalReconciliations') {
            return $row;
        }
        if ($object === 'Deposits') {
            return $this->only($row, 'AbsEntry DepositDate DepositType DepositAccount AllocationAccount DepositCurrency DocRate TotalLC TotalFC TotalSC CheckLines CreditLines BOELines');
        }
        if ($object === 'ChartOfAccounts') {
            return $this->only($row, 'Code Name FormatCode Currency AcctCurrency ActiveAccount CashAccount FrozenFor');
        }
        if ($object === 'JournalEntries') {
            $result = $this->only($row, 'JdtNum ReferenceDate Reference Memo OriginalJournal Original UseAutoStorno StornoDate JournalEntryLines');
            if (is_array($result['JournalEntryLines'] ?? null)) {
                $result['JournalEntryLines'] = array_map(fn ($line) => is_array($line) ? $this->only($line, 'Line_ID AccountCode ShortName Debit Credit FCCurrency FCDebit FCCredit Reference1 LineMemo') : $line, $result['JournalEntryLines']);
            }

            return $result;
        }
        if (in_array($object, ['IncomingPayments', 'VendorPayments'], true)) {
            // Keep every allocation field: linkage/discount/capacity evidence must not disappear.
            $result = $this->only($row, 'DocEntry DocNum DocType DocDate DocCurrency CardCode CardName Cancelled PaymentInvoices PaymentChecks PaymentCreditCards PaymentAccounts CashSum TransferSum CheckSum CreditSum CashSumFC TransferSumFC CheckSumFC CreditSumFC Reference1 Reference2 TransferReference JournalRemarks CounterReference CashAccount TransferAccount CheckAccount BankChargeAmount BankChargeAmountInFC');
            foreach (['PaymentChecks'=>'LineNum CheckSum Currency', 'PaymentCreditCards'=>'LineNum CreditSum CreditCur', 'PaymentAccounts'=>'LineNum AccountCode SumPaid SumPaidFC'] as $collection=>$fields) {
                if (is_array($result[$collection] ?? null)) { $result[$collection] = array_map(fn($line)=>is_array($line)?$this->only($line,$fields):$line,$result[$collection]); }
            }
            return $result;
        }
        $result = $this->only($row, 'DocEntry DocNum DocDate DocDueDate UpdateDate DocCurrency CardCode CardName DocumentStatus CancelStatus Cancelled PaidToDate PaidToDateFC NumAtCard ControlAccount TransNum DocTotal DocTotalFc WTApplied DocumentLines DownPaymentType DownPaymentsToDraw DownPaymentAmount DownPaymentAmountFC DownPaymentAmountSC NumberOfInstallments DocumentInstallments');
        if (in_array($object, ['Invoices', 'PurchaseInvoices'], true) && is_array($row['DocumentReferences'] ?? null)) {
            $result['DocumentReferences'] = array_map(
                fn ($reference) => $this->only($reference, 'refObjType refDocEntr refDocNum ReferencedObjectType ReferencedDocEntry ReferencedDocNumber'),
                array_values(array_filter($row['DocumentReferences'], 'is_array'))
            );
        }
        if(is_array($result['DocumentInstallments']??null)){$result['DocumentInstallments']=array_map(fn($line)=>is_array($line)?$this->only($line,'InstallmentId DueDate Total TotalFC PaidToDate PaidToDateFC'): $line,$result['DocumentInstallments']);}
        if (is_array($result['DocumentLines'] ?? null)) {
            $result['DocumentLines'] = array_map(fn ($line) => is_array($line) ? $this->only($line, 'BaseType BaseEntry') : $line, $result['DocumentLines']);
        }

        return $result;
    }

    private function only(array $row, string $fields): array
    {
        return array_intersect_key($row, array_flip(explode(' ', $fields)));
    }
}
