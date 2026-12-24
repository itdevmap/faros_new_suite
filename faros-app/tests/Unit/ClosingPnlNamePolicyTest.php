<?php

namespace Tests\Unit;

use App\Services\Closing\ClosingPnlNamePolicy;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class ClosingPnlNamePolicyTest extends TestCase
{
    public static function names(): array
    {
        return [
            [['HPP Penjualan Barang Impor'], 'cogs'], [['Harga Pokok Penjualan - Afiliasi'], 'cogs'],
            [['Potongan Penjualan - Trading'], 'revenue'], [['Retur Penjualan - Afiliasi'], 'revenue'],
            [['Penjualan Mainan Lokal'], 'revenue'], [['Cost of Sales'], 'cogs'],
            [['Pendapatan Jasa Forwader'], 'revenue'],
            [['Beban PPh 21 Karyawan Tetap'], 'operating_expense'], [['Beban Pajak Daerah'], 'operating_expense'],
            [['Beban Konsultan Pajak'], 'operating_expense'], [['Beban Pajak Penghasilan Badan'], 'tax'],
            [['Beban PPh Badan'], 'tax'], [['Income Tax'], 'tax'], [['Pajak Tangguhan'], 'tax'],
            [['Beban Gaji Karyawan Tetap'], 'operating_expense'], [['Beban Peny. Inventaris Kantor'], 'operating_expense'],
            [['Beban Bunga Leasing'], 'nonoperating'], [['Pendapatan Bunga Bank'], 'nonoperating'],
            [['Beban Admin Bank'], 'nonoperating'], [['Selisih Pembulatan'], 'nonoperating'],
            [['Laba (Rugi) Selisih Kurs Realised'], 'nonoperating'],
            [['Laba (Rugi) Penjualan Kendaraan Kelompok Usaha'], 'nonoperating'],
            [['Pendapatan lain - lain'], 'nonoperating'], [['Beban Lain - lain Marketing'], 'operating_expense'],
            [['Beban Entertainment', 'BEBAN LAIN LAIN'], 'nonoperating'],
            [['Biaya Direksi', 'BEBAN NON-OPERASIONAL'], 'nonoperating'],
            [['Pendapatan Penjualan Avalan', 'PENDAPATAN LAIN-LAIN'], 'nonoperating'],
            [['Biaya Impor', 'HARGA POKOK PENJUALAN'], 'cogs'],
            [['Pendapatan Operasional Lain'], 'operating_income'],
            [['TIDAK DIKENAL'], null], [['TIDAK DIKENAL', 'BEBAN USAHA'], 'operating_expense'],
        ];
    }

    #[DataProvider('names')]
    public function test_authorized_name_semantics_have_explainable_priority(array $names, ?string $expected): void
    {
        $this->assertSame($expected, app(ClosingPnlNamePolicy::class)->classify($names));
    }

    private function account(string $name, ?string $parent = null, string $type = 'at_Expenses'): array
    {
        return ['name' => $name, 'parent' => $parent, 'type' => $type, 'group' => null, 'basis' => 'movement', 'sign' => 1];
    }

    public function test_own_hierarchy_explicit_overrides_unknown_names_and_contra_signs(): void
    {
        $accounts = ['ROOT' => $this->account('BEBAN LAIN LAIN', null, 'at_Other'),
            'ENT' => $this->account('Beban Entertainment', 'ROOT'), 'REV' => $this->account('Retur Penjualan', null, 'at_Revenues'),
            'TAX' => $this->account('Beban Pajak Penghasilan'), 'UNKNOWN' => $this->account('TIDAK DIKENAL'),
            'CASH' => $this->account('Kas', null, 'at_Other')];
        $profile = ['pl_name_policy' => ['finance_reference' => 'SYNTHETIC USER'], 'accounts' => ['TAX' => ['pl_group' => 'operating_expense', 'sign' => 1]]];
        [$resolved, $profile] = app(ClosingPnlNamePolicy::class)->resolve($accounts, $profile);
        $this->assertSame('nonoperating', $resolved['ENT']['group']);
        $this->assertSame(-1, $profile['accounts']['ENT']['pl_sign']);
        $this->assertSame('revenue', $resolved['REV']['group']);
        $this->assertSame(-1, $resolved['REV']['sign']);
        $this->assertSame('operating_expense', $profile['accounts']['TAX']['pl_group']);
        $this->assertArrayNotHasKey('UNKNOWN', $profile['accounts']);
        $this->assertNull($resolved['CASH']['group']);
    }

    public function test_missing_parent_does_not_silently_borrow_another_source_hierarchy(): void
    {
        $this->expectExceptionMessage('COA_PARENT_UNAVAILABLE');
        app(ClosingPnlNamePolicy::class)->resolve(['CHILD' => $this->account('Beban Umum', 'FOREIGN_PARENT')], ['accounts' => []]);
    }

    public function test_cyclic_hierarchy_is_rejected(): void
    {
        $this->expectExceptionMessage('COA_HIERARCHY_CYCLE');
        app(ClosingPnlNamePolicy::class)->resolve(['A' => $this->account('Beban A', 'B'), 'B' => $this->account('Beban B', 'A')], ['accounts' => []]);
    }
}
