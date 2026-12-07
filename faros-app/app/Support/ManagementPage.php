<?php

namespace App\Support;

use Illuminate\Pagination\LengthAwarePaginator;

class ManagementPage
{
    public const VIEW = 'workspace.pages.management-report';

    /** Empty read-only presentation, with no financial or saved-report query. */
    public function fixture(string $tab): array
    {
        return [
            'tab' => $tab, 'companies' => collect(),
            'input' => ['company_ids' => [], 'environment' => 'Testing', 'currency' => 'IDR',
                'period_start' => now('Asia/Jakarta')->startOfMonth()->toDateString(), 'cutoff' => now('Asia/Jakarta')->toDateString(),
                'ar_control' => null, 'ap_control' => null, 'sla_hours' => 48],
            'error' => null, 'analysis' => null,
            'history' => new LengthAwarePaginator([], 0, 10), 'rows' => new LengthAwarePaginator([], 0, 15),
            'canExport' => false, 'report' => null, 'managementWorkspace' => true, 'operational' => false,
            'preview' => ['company' => 'SIMULASI LOKAL', 'as_of' => now('Asia/Jakarta')->toDateString()],
            'managementPage' => ['fixture' => true],
        ];
    }
}
