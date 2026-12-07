<?php

return [
    'phase' => 1,
    'display_timezone' => 'Asia/Jakarta',
    'modules' => [
        'statements' => ['label' => 'Rekening Koran', 'phase' => '04–05', 'tabs' => ['Email Inbox', 'Upload Manual', 'PDF OCR Review', 'Spreadsheet Mapping', 'Review & Approval', 'Riwayat']],
        'bank' => ['label' => 'Rekonsiliasi Bank', 'phase' => '06', 'tabs' => ['Matching', 'Command Center', 'Transfer', 'Selisih & Issue', 'Bank-to-GL', 'Laporan']],
        'ar' => ['label' => 'Rekonsiliasi AR', 'phase' => '07', 'tabs' => ['Invoice', 'Incoming Payment', 'Credit Memo', 'Alokasi', 'Aging & AR-to-GL']],
        'ap' => ['label' => 'Rekonsiliasi AP', 'phase' => '08', 'tabs' => ['Tagihan', 'Outgoing Payment', 'Credit Memo', 'Alokasi', 'Aging & AP-to-GL']],
        'working-capital' => ['label' => 'Working Capital', 'phase' => '09', 'tabs' => ['Ringkasan', 'Saldo Cut-off', 'Budget Mingguan', 'Rencana AR', 'Rencana AP', 'Forecast', 'Funding Holding', 'Budget vs Actual', 'Laporan']],
        'sap' => ['label' => 'Koneksi SAP & Sync', 'phase' => '03', 'tabs' => ['Data Source', 'Test Koneksi', 'Sync Periode', 'Riwayat']],
        'administration' => ['label' => 'Administrasi', 'phase' => '02', 'tabs' => ['Roles', 'Pengguna', 'Menu Permissions', 'Action Permissions', 'Company Access', 'Approval Matrix', 'Audit Trail']],
    ],
];
