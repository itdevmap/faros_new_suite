<?php

namespace App\Services\Reconciliation;

use App\Models\ApDocumentResult;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

class InvoiceEvidenceFilter
{
    public const TYPES = ['down_payment', 'credit', 'payment'];

    /** Read the authenticated analysis already selected by the workspace. */
    public function apply(Builder $results, array $verifiedRunIds, string $type): void
    {
        $model = $results->getModel();
        $ap = $model instanceof ApDocumentResult;
        $analysis = app($ap ? ApAnalysis::class : ArAnalysis::class);
        $relatedFamily = match ($type) {
            'down_payment' => $ap ? 'PurchaseDownPayments' : 'DownPayments',
            'credit' => $ap ? 'PurchaseCreditNotes' : 'CreditNotes',
            'payment' => $ap ? 'VendorPayments' : 'IncomingPayments',
        };
        $invoiceIds = [];
        $invoices = $model->newQuery()
            ->whereIn($ap ? 'ap_analysis_run_id' : 'ar_analysis_run_id', $verifiedRunIds)
            ->where('family', $ap ? 'PurchaseInvoices' : 'Invoices');
        foreach ($invoices->lazyById(200) as $invoice) {
            $document = $analysis->document($invoice);
            if (in_array($type, array_column($document['applications'] ?? [], 'kind'), true)) {
                $invoiceIds[] = $invoice->id;

                continue;
            }
            foreach ($document['source_links'] ?? [] as $link) {
                if (($link['family'] ?? null) === $relatedFamily
                    && ($type !== 'payment' || str_starts_with($link['basis'] ?? '', 'PaymentInvoices.DocEntry'))) {
                    $invoiceIds[] = $invoice->id;
                    break;
                }
            }
        }

        // Materialize the match set once, as in the signed portfolio join.
        $matches = DB::query()->fromRaw(
            "JSON_TABLE(?, '$[*]' COLUMNS (invoice_id CHAR(36) PATH '$')) AS invoice_evidence",
            [json_encode($invoiceIds, JSON_THROW_ON_ERROR)]
        )->select('invoice_id')->limit(count($invoiceIds) + 1);
        $results->joinSub($matches, 'evidence_matches', fn ($join) => $join->on($model->qualifyColumn('id'), '=', 'evidence_matches.invoice_id'));
    }
}
