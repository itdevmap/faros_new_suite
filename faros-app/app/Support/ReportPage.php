<?php

namespace App\Support;

use Illuminate\Pagination\LengthAwarePaginator;

/** One report presentation; simulation never calls calculation or reads stored reports. */
class ReportPage
{
    public const VIEW = 'workspace.pages.report-center';

    public function operational(array $data): array
    {
        $data['reportPage'] = ['label' => 'DATA OPERASIONAL FAROS', 'note' => 'sesuai scope akses · SAP read-only'];

        return $data;
    }

    public function fixture(array $tabs, string $kind, array $input): array
    {
        // Authorization already checked by the controller, before reaching this provider.
        $empty = fn () => new LengthAwarePaginator([], 0, 10, 1, ['path' => request()->url()]);

        return ['tabs' => $tabs, 'kind' => $kind, 'input' => array_replace($input, ['company_ids' => [], 'source_id' => null, 'bank_account_id' => null]),
            'analysis' => null, 'error' => null, 'companies' => collect(), 'sources' => collect(), 'accounts' => collect(),
            'rows' => $empty(), 'history' => $empty(), 'canExport' => false, 'canCapture' => false, 'report' => null,
            'preview' => ['company' => 'SIMULASI LOKAL', 'as_of' => now('Asia/Jakarta')->toDateString()],
            'managementWorkspace' => true, 'reportCenterWorkspace' => true, 'operational' => false,
            'reportPage' => ['label' => 'SIMULASI LOKAL', 'note' => 'tanpa perhitungan atau bukti operasional']];
    }
}
