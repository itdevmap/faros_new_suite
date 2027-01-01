<?php

namespace App\Services\Closing;

use App\Models\Company;
use App\Models\SapDataSource;
use App\Models\SapSnapshot;
use DomainException;

/** Metadata prerequisites only. No snapshot payload, source HTTP, queue or worker access. */
class ClosingSelection
{
    public function load(array $scope, string $start, string $end, string $currency, ?string $tab = null): array
    {
        $members = [];
        $issues = [];
        $companies = $scope['companies'] ?? Company::whereIn('id', $scope['ids'])->where('is_active', true)->orderBy('company_code')->get(['id', 'company_code', 'company_name']);
        foreach ($companies as $company) {
            try {
                $sources = SapDataSource::where('company_id', $company->id)->where('environment', $scope['environment'])
                    ->where('is_active', true)->when($scope['source_id'], fn ($q, $id) => $q->whereKey($id))->get();
                if ($sources->count() !== 1) {
                    throw new DomainException($sources->isEmpty() ? 'SOURCE_MISSING' : 'SOURCE_AMBIGUOUS');
                }
                $source = $sources->first();
                $snapshot = app(ClosingComposite::class)->select($source, $start, $end, $tab !== 'profit-loss') ?? SapSnapshot::where('sap_data_source_id', $source->id)->where('company_id', $company->id)
                    ->where('environment', $source->environment)->where('company_db', $source->company_db)
                    ->where('period_start', '<=', $start)->where('period_end', '>=', $end)->orderByDesc('captured_at')->first();
                if (! $snapshot) {
                    throw new DomainException('PERIOD_COVERAGE_MISSING');
                }
                $definition = app(ClosingDefinition::class);
                $profile = $definition->profile($source);
                $local = app(ClosingFactStore::class)->currency($source) ?? config('sap.local_currencies.'.$source->id) ?? $profile['local_currency'] ?? null;
                if ($local !== $currency) {
                    throw new DomainException('REPORT_CURRENCY_UNPROVEN');
                }
                if ($tab === 'profit-loss' && empty($profile['pl_reference'])) {
                    throw new DomainException('REPORT_PNL_MAPPING_REQUIRED');
                }
                if ($tab === 'cash-flow' && ! $definition->cashReady($profile['cash_flow'] ?? null)) {
                    throw new DomainException('REPORT_CASH_FLOW_MAPPING_REQUIRED');
                }
                $members[] = compact('company', 'source', 'snapshot', 'profile');
            } catch (DomainException $e) {
                $issues[] = ['company' => $company->company_code, 'code' => $e->getMessage()];
            }
        }

        return compact('members', 'issues');
    }

    public static function message(string $code): string
    {
        return match ($code) {
            'SOURCE_MISSING' => 'Belum ada sumber SAP aktif pada environment yang dipilih.',
            'SOURCE_AMBIGUOUS' => 'Ada beberapa sumber SAP aktif. Pilih satu sumber melalui filter global.',
            'PERIOD_COVERAGE_MISSING' => 'Snapshot belum mencakup seluruh periode laporan yang dipilih.',
            'REPORT_CURRENCY_UNPROVEN' => 'Mata uang lokal company belum terverifikasi atau berbeda dari pilihan laporan.',
            'REPORT_CASH_FLOW_MAPPING_REQUIRED' => 'Metode langsung sudah ditetapkan; pemetaan akun kas dan alokasi transaksi Cash Flow belum lengkap.',
            'REPORT_PNL_MAPPING_REQUIRED' => 'Definisi kelompok akun Profit & Loss belum dikonfigurasi.',
            'REPORT_PROFILE_SOURCE_CHANGED' => 'Mapping laporan perlu ditinjau karena identitas atau versi sumber berubah.',
            'WORKER_REQUIRED' => 'Worker persiapan laporan belum tersedia.',
            'CLOSING_PREPARATION_FAILED' => 'Persiapan laporan gagal. Periksa kembali setelah penyebab operasional ditangani.',
            default => $code,
        };
    }
}
