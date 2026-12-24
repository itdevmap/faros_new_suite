<?php

namespace App\Services\Reconciliation;

use App\Models\BankAccount;
use App\Models\BankTransaction;
use App\Support\Decimal as D;
use DateTimeImmutable;
use DomainException;

/** Pure analysis of already authenticated snapshot rows; no provider call or allocation publication. */
class BankCandidateGraph
{
    public function index(array $e, BankAccount $account, string $cutoff, ?array $verifiedLines = null): array
    {
        $lines = $verifiedLines ?? app(BankReconciliation::class)->lines($e, $account, $cutoff);
        if ($lines === []) {
            return [];
        }
        $journals = collect($e['objects']['JournalEntries'])->keyBy(fn ($je) => (string) $je['JdtNum']);
        $partners = app(BankBusinessPartnerEvidence::class)->forLines($e, $account, $lines, $cutoff);
        $payeeProof = app(BankInvoicePayee::class);
        $invoices = [];
        foreach ($e['objects']['PurchaseInvoices'] ?? [] as $invoice) {
            $invoices[$invoice['DocEntry']][] = $invoice;
        }
        $documents = [];
        foreach (['IncomingPayments' => 'ttReceipt', 'VendorPayments' => 'ttVendorPayment'] as $family => $type) {
            foreach ($e['objects'][$family] ?? [] as $payment) {
                $documents[$type.':'.(string) $payment['DocEntry']][] = ['family' => $family, 'document' => $payment];
            }
        }
        foreach ($lines as &$line) {
            $je = $journals->get($line['journal_key']);
            $linked = $documents[($je['OriginalJournal'] ?? '').':'.(string) ($je['Original'] ?? '')] ?? [];
            $payment = count($linked) === 1 ? $linked[0]['document'] : null;
            $family = count($linked) === 1 ? $linked[0]['family'] : 'JournalEntries';
            $line['economic_key'] = $account->sap_data_source_id.':'.$line['key'];
            $line['document_type'] = $family;
            $line['doc_entry'] = $payment ? (string) $payment['DocEntry'] : $line['journal_key'];
            $line['doc_num'] = $payment['DocNum'] ?? null;
            $line['business_partner_evidence'] = $partners[$line['key']];
            $line['business_partner'] = $partners[$line['key']]['code'];
            $line['business_partner_name'] = $partners[$line['key']]['name'];
            $line['business_partner_type'] = $partners[$line['key']]['type'];
            $line['references'] = array_values(array_unique(array_filter([$line['reference'], $payment['Reference1'] ?? null, $payment['Reference2'] ?? null, $payment['TransferReference'] ?? null], fn ($r) => is_string($r) && trim($r) !== '')));
            $line['document_links'] = array_map(fn ($row) => array_intersect_key($row, array_flip(['InvoiceType', 'DocEntry', 'SumApplied', 'AppliedFC', 'InstallmentId'])), $payment['PaymentInvoices'] ?? []);
            $notReversal = ($je['UseAutoStorno'] ?? null) === 'tNO' && array_key_exists('StornoDate', $je) && empty($je['StornoDate']);
            $manual = ($je['OriginalJournal'] ?? null) === 'ttJournalEntry' && (string) ($je['Original'] ?? '') === $line['journal_key'];
            $line['relationship_proven'] = $manual && $notReversal;
            $line['relationship_reasons'] = $line['relationship_proven'] ? ['VERIFIED_BANK_JOURNAL_LEG'] : ['PAYMENT_OR_REVERSAL_EVIDENCE_INCOMPLETE'];
            if ($payment) {
                $sumField = null;
                if (($payment['TransferAccount'] ?? null) === $account->gl_account) {
                    $sumField = 'TransferSum';
                } elseif (($payment['CashAccount'] ?? null) === $account->gl_account) {
                    $sumField = 'CashSum';
                }
                $date = substr($payment['DocDate'] ?? '', 0, 10);
                $matches = false;
                try {
                    $field = ($line['amount_basis'] ?? null) === 'local' ? $sumField : ($sumField ? $sumField.'FC' : null);
                    $matches = $field !== null && D::cmp(D::of($payment[$field] ?? null, 'sap', false), $line['amount']) === 0;
                } catch (DomainException) {
                    $matches = false;
                }
                $cashDirection = D::cmp($line['signed'], '0') === ($family === 'IncomingPayments' ? 1 : -1);
                $line['relationship_proven'] = $cashDirection && $notReversal && ($payment['Cancelled'] ?? null) === 'tNO' && ($payment['DocCurrency'] ?? null) === $account->currency_code && $date === $line['date'] && $date <= $cutoff && $matches;
                $line['relationship_reasons'] = $line['relationship_proven'] ? ['PAYMENT_JOURNAL_ACCOUNT_AMOUNT_VERIFIED'] : ['PAYMENT_CASH_LINK_OR_CANCELLATION_UNPROVEN'];
            } elseif (count($linked) > 1) {
                $line['relationship_reasons'] = ['PAYMENT_JOURNAL_IDENTITY_AMBIGUOUS'];
            }
            $line['counter_account'] = $line['relationship_proven'] ? $this->counterAccount($line, $je, $account) : null;
            $line['cash_classification'] = $line['relationship_proven'] ? $this->classification($line, $payment, $account) : null;
            if ($line['cash_classification'] === 'account_payment' && $family === 'VendorPayments'
                && ($payment['TransferAccount'] ?? null) === $account->gl_account) {
                $line['account_transfer'] = true;
            }
            if ($payment && ($payee = $payeeProof->forPayment($line, $payment, $invoices, $account->gl_account))) {
                $line['invoice_payee'] = $payee;
            }
        }
        unset($line);
        return $lines;
    }

    private function counterAccount(array $line, array $journal, BankAccount $bank): ?string
    {
        $entries = $journal['JournalEntryLines'] ?? [];
        if (count($entries) !== 2) {
            return null;
        }
        $counter = collect($entries)->first(fn ($entry) => ($entry['AccountCode'] ?? null) !== $bank->gl_account);
        if (! is_string($counter['AccountCode'] ?? null)) {
            return null;
        }
        $foreign = $line['amount_basis'] === 'foreign';
        if (($foreign && ($counter['FCCurrency'] ?? null) !== $bank->currency_code)
            || (! $foreign && ! empty($counter['FCCurrency']) && $counter['FCCurrency'] !== $bank->currency_code)) {
            return null;
        }
        try {
            $signed = D::sub(D::of($counter[$foreign ? 'FCDebit' : 'Debit'] ?? null, 'sap', false),
                D::of($counter[$foreign ? 'FCCredit' : 'Credit'] ?? null, 'sap', false));
        } catch (DomainException) {
            return null;
        }

        return D::cmp(D::add($line['signed'], $signed), '0') === 0 ? $counter['AccountCode'] : null;
    }

    private function classification(array $line, ?array $payment, BankAccount $bank): ?string
    {
        $category = config('sap.bank_counter_categories')[$bank->sap_data_source_id][$line['counter_account'] ?? ''] ?? null;
        $sign = D::cmp($line['signed'], '0');
        if (($sign === 1 && in_array($category, ['interest_income', 'refund_in'], true))
            || ($sign === -1 && in_array($category, ['bank_fee', 'interest_expense', 'refund_out'], true))) {
            return $category;
        }
        $type = $payment['DocType'] ?? null;
        if ($type === 'rAccount') {
            return 'account_payment';
        }
        if (in_array($type, ['rCustomer', 'rSupplier'], true) && ($payment['PaymentInvoices'] ?? null) === []
            && ($payment['PaymentAccounts'] ?? null) === []) {
            return $type === 'rCustomer' ? 'customer_payment_on_account' : 'vendor_payment_on_account';
        }

        return null;
    }

    public function evaluate(BankTransaction $tx, array $candidate, string $bankRemaining, string $glRemaining, string $cutoff, bool $coverageComplete, array $weights = [], ?array $referenceException = null, ?array $partnerResolution = null, ?int $dateTolerance = null): array
    {
        $weights = array_replace(BankMatchingRules::DEFAULT_WEIGHTS, $weights);
        $bankSigned = D::sub($tx->credit_amount, $tx->debit_amount);
        $exact = D::cmp($bankRemaining, $glRemaining) === 0 && D::cmp($bankRemaining, '0') > 0;
        $reference = trim($tx->reference) !== '' && in_array(mb_strtoupper(trim($tx->reference)), array_map(fn ($r) => mb_strtoupper(trim($r)), $candidate['references']), true);
        $waived = ($referenceException['definition']['enabled'] ?? false) === true && ! $reference;
        $referenceEffective = $reference || $waived;
        $bankDate = $this->date($tx->transaction_date);
        $candidateDate = $this->date($candidate['date']);
        $days = abs((int) $bankDate->diff($candidateDate)->format('%r%a'));
        $dateTolerance ??= (int) config('bank_matching.date_tolerance_days');
        $dateAllowed = $days <= $dateTolerance && $candidate['date'] <= $cutoff && $tx->transaction_date <= $cutoff;
        $constraints = ['namespace_currency' => $candidate['currency'] === $tx->currency_code, 'direction' => D::cmp($bankSigned, '0') === D::cmp($candidate['signed'], '0'), 'within_seven_days_and_cutoff' => $dateAllowed, 'positive_capacity' => D::cmp($bankRemaining, '0') > 0 && D::cmp($glRemaining, '0') > 0, 'exact_residual_amount' => $exact, 'strong_reference' => $referenceEffective, 'verified_relationship' => $candidate['relationship_proven'], 'search_coverage_complete' => $coverageComplete];
        $parts = ['amount' => $exact ? $weights['amount'] : 0, 'reference' => $referenceEffective ? $weights['reference'] : 0, 'relationship' => $candidate['relationship_proven'] ? $weights['relationship'] : 0, 'date' => $dateAllowed ? intdiv($weights['date'] * ($dateTolerance + 1 - $days), $dateTolerance + 1) : 0, 'business_partner' => 0];
        $partnerVerification = app(BankPartnerNameMatcher::class)->verify($partnerResolution, $candidate['business_partner_evidence'] ?? []);
        if (isset($candidate['invoice_payee'])) {
            $payeeMethod = $exact ? app(BankInvoicePayee::class)->method($tx, $candidate, $partnerResolution) : null;
            $payeeMatched = $payeeMethod !== null;
            $constraints['invoice_payee_consistent'] = $payeeMatched;
            if ($payeeMatched) {
                $partnerVerification = array_replace($partnerVerification, ['matched' => true, 'compatible' => true,
                    'status' => 'matched', 'method' => $payeeMethod, 'matched_tokens' => $candidate['invoice_payee']['tokens']]);
            }
        }
        $narrative = $exact ? app(BankAccountPaymentNarrative::class)->match($tx, $candidate, $partnerResolution) : null;
        if ($narrative !== null) {
            $partnerVerification = array_replace($partnerVerification, [
                'matched' => true, 'compatible' => true, 'status' => 'matched',
                'method' => $narrative, 'matched_tokens' => $partnerResolution['matched_tokens'],
            ]);
        }
        $parts['business_partner'] = $partnerVerification['matched'] ? $weights['business_partner'] : 0;
        if (($partnerResolution['status'] ?? 'unproven') !== 'unproven') { $constraints['bank_partner_consistent'] = $partnerVerification['compatible']; }
        // Waiving a reference is not evidence that unrelated cash legs belong together.
        // A high score or available capacity cannot substitute for a proven party/payee.
        if ($waived) {
            $constraints['reference_exception_identity_proven'] = $partnerVerification['matched'];
        }
        $eligible = ! in_array(false, $constraints, true);
        $amount = D::cmp($bankRemaining, $glRemaining) < 0 ? $bankRemaining : $glRemaining;
        return $candidate + ['business_partner_verification'=>$partnerVerification, 'remaining' => $glRemaining, 'suggested_amount' => $amount, 'difference' => D::sub($bankRemaining, $glRemaining), 'date_distance' => $days, 'reference_verification' => ['matched' => $reference, 'waived' => $waived, 'exception_event_id' => $waived ? $referenceException['event_id'] : null], 'hard_constraints' => $constraints, 'eligible' => $eligible, 'confidence' => ['score' => array_sum($parts), 'components' => $parts, 'reasons' => array_merge($candidate['relationship_reasons'], $waived ? ['TEMPORARY_REFERENCE_EXCEPTION'] : [], array_keys(array_filter($constraints))), 'meaning' => 'Ranking aturan; eligibility dan approval diperiksa terpisah']];
    }

    private function date(string $value): DateTimeImmutable
    {
        $date = DateTimeImmutable::createFromFormat('!Y-m-d', $value);
        if (! $date || $date->format('Y-m-d') !== $value) {
            throw new DomainException('BANK_MATCH_DATE_UNPROVEN');
        }
        return $date;
    }

    public function groupProposal(BankTransaction $tx, array $candidates, string $remaining, int $maxComponents): ?array
    {
        $parts=array_values(array_filter($candidates,fn($c)=>!in_array(false,array_diff_key($c['hard_constraints'],['exact_residual_amount'=>true]),true)));
        if(count($parts)<2||count($parts)>$maxComponents||D::cmp(D::sum(array_column($parts,'remaining')),$remaining)!==0){return null;}
        $keys=array_column($parts,'key');sort($keys);$first=$parts[0];
        return array_replace($first,['key'=>'group:'.hash('sha256',implode('|',$keys)),'economic_key'=>'group:'.hash('sha256',implode('|',array_column($parts,'economic_key'))),'document_type'=>'GROUP_PROPOSAL','doc_entry'=>'manual review','doc_num'=>null,'amount'=>$remaining,'remaining'=>$remaining,'suggested_amount'=>$remaining,'difference'=>'0.0000','eligible'=>false,'group_allocations'=>array_map(fn($c)=>['bank_transaction_id'=>$tx->id,'gl_key'=>$c['key'],'amount'=>$c['remaining']],$parts),'hard_constraints'=>['group_sum_exact'=>true,'requires_manual_review'=>false],'confidence'=>['score'=>0,'components'=>[],'reasons'=>['EXACT_REFERENCE_GROUP_SUM','MANUAL_GROUP_REVIEW_REQUIRED'],'meaning'=>'Usulan grup; tidak pernah auto-match']]);
    }
}
