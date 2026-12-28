<?php

namespace App\Support;

use App\Services\Reporting\MonthlyClosing;
use Carbon\CarbonImmutable;

class MonthlyClosingPage
{
    public const VIEW = 'workspace.pages.closing';

    public function present(array $check): array
    {
        $paper = $check['workpaper'] ?? (new MonthlyClosing)->workpaper($check['evidence']);
        $passed = count(array_filter($check['checks'], fn ($row) => $row['passed']));
        $banks = count(array_filter($paper['banks'], fn ($row) => ! empty($row['period_covered']) && empty($row['reason'])));
        $differences = array_filter(array_column(array_column($paper['banks'], 'balance'), 'difference'), fn ($value) => $value !== null);
        $nonzero = array_filter($differences, fn ($value) => Decimal::cmp($value, '0') !== 0);
        $balances = ['comparable' => count($differences), 'with_difference' => count($nonzero),
            'net' => $differences ? Decimal::sum($differences) : null,
            'absolute' => $differences ? Decimal::sum(array_map(Decimal::abs(...), $differences)) : null];
        $documents = [];
        foreach (['ar', 'ap'] as $module) {
            $rows = array_values(array_filter($paper['documents'], fn ($row) => $row['module'] === $module));
            $known = $rows && ! array_filter($rows, fn ($row) => ! $row['available'] || $row['open_amount'] === null);
            $documents[$module] = ['rows' => $rows, 'total' => count($rows),
                'available' => count(array_filter($rows, fn ($row) => $row['available'])),
                'outstanding' => $known ? array_reduce($rows, fn ($sum, $row) => Decimal::add($sum, $row['open_amount']), '0.0000') : null];
        }
        $closed = ($check['record_type'] ?? '') === 'closed' || $check['status'] === 'Sudah ditutup';
        $state = $closed ? 'Ditutup' : ($check['status'] === 'Perlu diperiksa ulang' ? 'Perlu diperiksa ulang' : ($check['ready'] ? 'Siap ditutup' : 'Perlu dilengkapi'));
        $month = CarbonImmutable::parse($check['parameters']['period_start'])->locale('id')->translatedFormat('F Y');

        return ['paper' => $paper, 'passed' => $passed, 'total' => count($check['checks']),
            'pending' => count($check['checks']) - $passed, 'banks_complete' => $banks, 'balances' => $balances,
            'documents' => $documents, 'state' => $state, 'closed' => $closed,
            'company' => $check['company_code'] ?? 'BU #'.$check['parameters']['company_ids'][0], 'month' => $month,
            'reference' => 'CL-'.str_replace('-', '', substr($check['parameters']['period_start'], 0, 7)).'-'
                .$check['parameters']['company_ids'][0].'-'.strtoupper(substr($check['fingerprint'], 0, 8)),
            'scope' => $check['parameters']['environment'].' · '.$check['parameters']['currency'],
            'description' => $closed ? 'Catatan penutupan internal telah tersimpan.'
                : ($check['ready'] ? 'Seluruh pemeriksaan lengkap. Pengguna berwenang dapat menutup periode.'
                    : 'Selesaikan pemeriksaan yang belum lengkap, lalu periksa kembali periode ini.')];
    }

    public function money(?string $value): string
    {
        if ($value === null) {
            return 'Belum tersedia';
        }
        [$whole, $fraction] = array_pad(explode('.', $value, 2), 2, '');
        $fraction = rtrim($fraction, '0');

        return preg_replace('/\B(?=(\d{3})+(?!\d))/', '.', $whole).($fraction !== '' ? ','.$fraction : '');
    }
}
