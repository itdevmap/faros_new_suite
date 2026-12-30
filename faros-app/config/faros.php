<?php

use App\Services\Reconciliation\ApWorkspace;
use App\Services\Reconciliation\ArWorkspace;

return [
    // Stored with signed financial evidence. Legacy partitions are retained as history.
    'data_partition' => 'Production',
    'e2e_uat' => env('FAROS_E2E_UAT', false),
    'phase' => 1,
    'display_timezone' => 'Asia/Jakarta',
    'sidebar_hidden' => ['dashboard-bank', 'working-capital', 'reports', 'reference'],
    'navigation' => [
        'utama' => ['label' => 'Utama', 'items' => ['dashboard', 'dashboard-bank']],
        'rekonsiliasi' => ['label' => 'Rekonsiliasi', 'items' => ['statements', 'bank', 'ar', 'ap', 'ar-ap-bank', 'closing']],
        'analisis' => ['label' => 'Analisis Keuangan', 'items' => ['working-capital', 'reports']],
        'integrasi' => ['label' => 'Konfigurasi & Integrasi', 'items' => ['sap']],
        'administrasi' => ['label' => 'Administrasi & Master Data', 'items' => ['administration', 'master-data']],
    ],
    'modules' => [
        'statements' => ['label' => 'Dokumen Bank', 'phase' => '04–05', 'tabs' => ['Email Inbox', 'Review & Approval', 'Riwayat'],
            'inbox_tools' => ['Kartu Kredit', 'Upload Manual', 'PDF OCR Review', 'Spreadsheet Mapping'],
            'credit_card_tab' => 'Kartu Kredit', 'tab_labels' => ['Email Inbox' => 'Inbox Masuk'],
            'tab_aliases' => ['Inbox Masuk' => 'Email Inbox', 'Dokumen Kartu Kredit' => 'Kartu Kredit']],
        'bank' => ['label' => 'Rekonsiliasi Bank', 'phase' => '06', 'tabs' => ['Matching', 'Bank-to-GL', 'Selisih & Issue', 'Laporan'],
            'tab_labels' => ['Selisih & Issue' => 'Temuan']],
        'ar' => ['label' => 'Rekonsiliasi AR', 'phase' => '07', 'tabs' => ArWorkspace::TABS],
        'ap' => ['label' => 'Rekonsiliasi AP', 'phase' => '08', 'tabs' => ApWorkspace::TABS],
        'ar-ap-bank' => ['label' => 'Rekonsiliasi AR/AP - Bank', 'icon' => 'sync', 'tabs' => ['Invoice & Bank', 'IP/OP Otomatis']],
        'closing' => ['label' => 'Closing', 'icon' => 'check-circle', 'tabs' => ['Closing Readiness']],
        'working-capital' => ['label' => 'Working Capital', 'phase' => '09', 'tabs' => ['Ringkasan', 'Saldo Cut-off', 'Budget Mingguan', 'Funding Holding', 'Budget vs Actual', 'Laporan']],
        'sap' => ['label' => 'Koneksi SAP & Sync', 'phase' => '03', 'tabs' => ['Data Source', 'Test Koneksi', 'Sync Periode', 'Riwayat']],
        'administration' => ['label' => 'Administrasi', 'phase' => '02', 'tabs' => ['Roles', 'Pengguna', 'Menu Permissions', 'Action Permissions', 'Company Access', 'Approval Matrix', 'Audit Trail']],
        'master-data' => ['label' => 'Master Data', 'icon' => 'database', 'tabs' => ['Bank', 'Rekening Bank', 'Kartu Kredit']],
    ],
];
