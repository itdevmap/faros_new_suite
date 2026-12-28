<?php

namespace App\Support;

use Illuminate\Support\Arr;

class ManagementPage
{
    public const VIEW = 'workspace.pages.management-report';

    public const LABELS = [
        'Ringkasan' => 'Ringkasan', 'Bank' => 'Bank', 'AR' => 'Piutang (AR)', 'AP' => 'Utang (AP)',
        'Exceptions' => 'Temuan', 'SLA' => 'Batas waktu proses',
        'Closing Readiness' => 'Kesiapan tutup buku', 'Riwayat' => 'Riwayat laporan',
    ];

    public static function query(array $input, string $tab = 'Exceptions'): array
    {
        return Arr::only($input, [
            'company_ids', 'source_id', 'environment', 'currency', 'period_start', 'cutoff',
            'ar_control', 'ap_control', 'sla_hours',
        ]) + ['tab' => $tab];
    }

    public static function reason(?string $code): string
    {
        return match ($code) {
            null, '' => '—',
            'VERIFIED', 'EVIDENCED' => 'Bukti terverifikasi',
            'READY_IN_SELECTED_SCOPE' => 'Pemeriksaan lengkap',
            'NEEDS_EVIDENCE' => 'Bukti perlu dilengkapi',
            'CONTROL_NOT_SELECTED' => 'Akun kontrol belum dipilih',
            'BANK_MASTER_MISSING' => 'Rekening bank belum tersedia',
            'MISSING', 'CASH_STATEMENT_MISSING' => 'Rekening koran belum tersedia',
            'CASH_LAST_KNOWN_ONLY' => 'Saldo terakhir belum membuktikan saldo pada akhir periode',
            'PROVISIONAL' => 'Bukti saldo belum lengkap',
            'INVALID_MASTER' => 'Pengaturan rekening perlu diperiksa',
            'SAP_SOURCE_MISSING' => 'Sumber SAP belum tersedia',
            'BANK_UNMATCHED' => 'Sebagian mutasi belum terbukti sebagai arus kas final',
            'BANK_PERIOD_COVERAGE_MISSING' => 'Rekening koran belum mencakup seluruh periode',
            'APPROVED_WHOLE_CONTROL_REVIEW_MISSING' => 'Hasil pemeriksaan akun kontrol belum tersedia',
            'DOCUMENT_OR_GL_EVIDENCE_INCOMPLETE' => 'Bukti dokumen atau jurnal belum lengkap',
            'REPORT_REVIEW_STALE' => 'Hasil pemeriksaan perlu diperbarui',
            'WORKFLOW_DRAFT' => 'Proses belum diselesaikan',
            'WORKFLOW_SUBMITTED' => 'Menunggu pemeriksaan',
            'WORKFLOW_REVIEWED' => 'Menunggu persetujuan',
            'WORKFLOW_MATCHED' => 'Pencocokan selesai',
            'WORKFLOW_CHANGES_REQUESTED' => 'Perlu perbaikan',
            'WORKFLOW_REJECTED' => 'Proses ditolak',
            'DOCUMENT_OPEN' => 'Masih Open dan memiliki sisa outstanding',
            'DOCUMENT_CLOSED_CHECK' => 'Sudah Closed, bukti pelunasan perlu diperiksa',
            'DOCUMENT_BALANCE_UNVERIFIED' => 'Saldo invoice belum dapat diverifikasi',
            'DOCUMENT_CURRENCY_UNCLASSIFIED' => 'Mata uang invoice belum dapat diverifikasi',
            'DOCUMENT_DISCREPANCY' => 'Ada selisih yang perlu diperiksa',
            'REPORT_CONTROL_SCOPE_UNAVAILABLE' => 'Ringkasan akun terpilih belum tersedia; periksa di modul AR/AP',
            'DOCUMENT_ANALYSIS_NOT_READY' => 'Hasil analisis belum lengkap pada periode ini',
            'BANK_STATEMENT_UNVERIFIED' => 'Bukti rekening koran belum dapat diverifikasi',
            'BANK_SOURCE_MAPPING_INVALID' => 'Pemetaan rekening ke sumber SAP perlu diperiksa',
            default => 'Periksa kelengkapan bukti pada modul terkait',
        };
    }

    /** Presentation only: setup notes and completed matching remain in the original report. */
    public static function actionable(array $exceptions): array
    {
        return array_values(array_filter($exceptions, fn ($row) => ! in_array($row['reason'] ?? null, [
            'CONTROL_NOT_SELECTED', 'WORKFLOW_MATCHED', 'WORKFLOW_APPROVED',
        ], true)));
    }
}
