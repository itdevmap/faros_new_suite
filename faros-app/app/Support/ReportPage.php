<?php

namespace App\Support;

class ReportPage
{
    public const VIEW = 'workspace.pages.report-center';

    public function operational(array $data): array
    {
        $data['reportPage'] = ['label' => 'DATA OPERASIONAL FAROS', 'note' => 'sesuai scope akses · SAP read-only'];

        return $data;
    }
}
