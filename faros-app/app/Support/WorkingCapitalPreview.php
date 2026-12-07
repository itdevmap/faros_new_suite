<?php

namespace App\Support;

use Illuminate\Support\Facades\Log;

/** Local presentation input, never a budgeting, approval or forecast service. */
class WorkingCapitalPreview
{
    public function data(array $preview): ?array
    {
        if (! app()->environment(['local', 'testing']) || ($preview['fixture_type'] ?? '') !== 'synthetic_ui_preview_only') {
            return null;
        }

        try {
            $data = json_decode(file_get_contents(resource_path('data/working-capital-preview.json')), true, flags: JSON_THROW_ON_ERROR);
            if (($data['fixture_type'] ?? '') !== 'synthetic_ui_preview_only') {
                return null;
            }
            // Only remap the original PMO fixture identity when a test supplies alternate context.
            foreach (['cutoff_accounts', 'ar_plan', 'ap_plan'] as $key) {
                $data[$key] = array_map(function ($row) use ($preview) {
                    if ($row['company'] === 'PMO') {
                        $row['company'] = $preview['company'];
                    }

                    return $row;
                }, $data[$key]);
            }

            return $data + [
                'as_of' => $preview['as_of'], 'cutoff' => $preview['cutoff'], 'currency' => 'IDR',
                'company' => $preview['company'], 'companies' => array_values(array_unique(array_column($data['cutoff_accounts'], 'company'))),
                'scope' => ['company' => $preview['company'], 'source' => 'synthetic-wc-local', 'environment' => 'simulation', 'company_db' => null, 'currency' => 'IDR'],
                'weeks' => $preview['weeks'], 'funding' => array_map(fn ($row) => array_replace($row, ['company' => $row['company'] === 'PMO' ? $preview['company'] : $row['company']]), $preview['funding']),
                'minimum_cash' => null, 'free_cash' => null, 'verified_operational_balance' => null,
                'approved_budget_version' => null, 'financial_audit' => null,
            ];
        } catch (\Throwable) {
            Log::warning('Local Working Capital presentation unavailable. Showing foundation empty state.');

            return null;
        }
    }
}
