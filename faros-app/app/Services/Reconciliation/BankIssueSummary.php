<?php

namespace App\Services\Reconciliation;

use App\Support\Decimal as D;

/** Totals for one account and panel across all pages of the selected period. */
class BankIssueSummary
{
    public static function summarize(array $issues): array
    {
        $transactions = $candidates = $journals = $glAmounts = $remaining = $bankRemaining = $recommendations = [];
        $payments = ['IncomingPayments' => [], 'VendorPayments' => []];
        $documents = ['ar' => [], 'ap' => []];

        foreach ($issues as $issue) {
            foreach ($issue['bank_transactions'] as $transaction) {
                $transactions[$transaction['id']] = $transaction['amount'];
                if (isset($issue['bank_transaction_remaining'])) {
                    $bankRemaining[$transaction['id']] = $issue['bank_transaction_remaining'];
                }
            }
            foreach ($issue['bank_candidates'] ?? [] as $candidate) {
                $candidates[$candidate['id']] = true;
            }

            $key = $issue['line'];
            if ($key !== null) {
                $journals[explode(':', $key, 2)[0]] = true;
                $glAmounts[$key] = $issue['amount'];
                if (isset($issue['bank_remaining'])) {
                    $remaining[$key] = $issue['bank_remaining'];
                }
            }
            $title = $issue['recommendation']['title'];
            $recommendations[$title] = ($recommendations[$title] ?? 0) + 1;

            $detail = $issue['sap_detail'] ?? [];
            if ($origin = $detail['document'] ?? null) {
                $family = $origin['family'];
                if (isset($payments[$family])) {
                    $payments[$family][$origin['key']] ??= $detail['total'];
                } else {
                    self::addDocument($documents, $origin);
                }
            }
            foreach ($detail['references'] ?? [] as $reference) {
                self::addDocument($documents, $reference);
                foreach ($reference['draws'] as $draw) {
                    self::addDocument($documents, $draw);
                }
            }
            foreach ($issue['invoice_observations'] ?? [] as $invoice) {
                self::addDocument($documents, $invoice);
                foreach ($invoice['relations'] as $reference) {
                    self::addDocument($documents, $reference);
                }
            }
        }

        arsort($recommendations);
        $paymentTotals = [...array_values($payments['IncomingPayments']), ...array_values($payments['VendorPayments'])];
        $knownPayments = array_filter($paymentTotals, fn ($amount) => $amount !== null);

        return [
            'mutations' => count($transactions),
            'mutation_amount' => D::sum($transactions),
            'candidates' => count(array_diff_key($candidates, $transactions)),
            'journals' => count($journals),
            'gl_lines' => count($glAmounts),
            'gl_amount' => D::sum($glAmounts),
            'bank_remaining' => $remaining ? D::sum($remaining) : null,
            'mutation_remaining' => $bankRemaining ? D::sum($bankRemaining) : null,
            'incoming_payments' => count($payments['IncomingPayments']),
            'outgoing_payments' => count($payments['VendorPayments']),
            'payment_amount' => $knownPayments ? D::sum($knownPayments) : null,
            'unknown_payment_amounts' => count($paymentTotals) - count($knownPayments),
            'ar_documents' => count($documents['ar']),
            'ap_documents' => count($documents['ap']),
            'recommendations' => $recommendations,
        ];
    }

    private static function addDocument(array &$documents, array $reference): void
    {
        $documents[$reference['module']][$reference['family'].':'.$reference['key']] = true;
    }
}
