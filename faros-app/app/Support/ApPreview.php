<?php

namespace App\Support;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Log;

/** Private presentation data only. No DB, SAP, settlement or approval service. */
class ApPreview
{
    public function data(array $preview): ?array
    {
        if (! app()->environment(['local', 'testing']) || ($preview['fixture_type'] ?? '') !== 'synthetic_ui_preview_only') {
            return null;
        }

        try {
            $metadata = json_decode(file_get_contents(resource_path('data/ap-preview.json')), true, flags: JSON_THROW_ON_ERROR);
            if (($metadata['fixture_type'] ?? '') !== 'synthetic_ui_preview_only') {
                return null;
            }
            $scope = ['company' => $preview['company'], 'source' => 'synthetic-ap-local', 'environment' => 'simulation', 'company_db' => null, 'currency' => 'IDR'];
            $invoices = [];
            $summary = ['total' => 0, 'current' => 0, 'overdue' => 0, 'unclassified' => 0, 'conflicts' => 0, 'unapplied' => null];
            foreach ($preview['ap'] as $row) {
                $dates = $metadata['invoice_metadata'][$row['id']];
                $conflict = $row['status'] === 'Settled' && $row['outstanding'] > 0;
                $invoice = $row + $dates + $scope + ['conflict' => $conflict];
                $invoices[] = $invoice;
                $summary['total'] += $row['outstanding'];
                if ($conflict || $dates['due_on'] === null) {
                    $summary['unclassified'] += $row['outstanding'];
                    $summary['conflicts'] += (int) $conflict;
                } elseif (CarbonImmutable::parse($dates['due_on'])->lt(CarbonImmutable::parse($preview['as_of']))) {
                    $summary['overdue'] += $row['outstanding'];
                } else {
                    $summary['current'] += $row['outstanding'];
                }
            }
            $candidate = $preview['candidates']['SIM-BANK-3'];
            $payment = $scope + ['id' => $candidate['document'], 'partner' => $candidate['partner'], 'amount' => $candidate['amount'], 'source_on' => $metadata['payment_source_on'], 'type' => $candidate['type'], 'status' => 'Kandidat ilustratif', 'evidence' => null];

            return ['fixture_type' => $metadata['fixture_type'], 'as_of' => $preview['as_of'], 'scope' => $scope, 'provenance' => $metadata['provenance'], 'invoices' => $invoices, 'payments' => [$payment], 'credit_memos' => null, 'gl_balance' => null, 'discount_terms' => null, 'duplicate_check' => null, 'holding_clearing' => null, 'summary' => $summary];
        } catch (\Throwable) {
            Log::warning('Local AP presentation unavailable. Showing foundation empty state.');

            return null;
        }
    }
}
