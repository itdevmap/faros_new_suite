@props(['name'])
@php
$tabIcon = match($name) {
    'Bank', 'Rekening Bank' => 'bank',
    'Kartu Kredit' => 'credit-card',
    'Email Inbox' => 'mail',
    'Upload Manual' => 'upload',
    'PDF OCR Review', 'Matching', 'Open Items', 'Invoice Terbuka' => 'search',
    'Spreadsheet Mapping', 'Budget Mingguan', 'Budget vs Actual' => 'grid',
    'Review & Approval' => 'check-circle',
    'Riwayat', 'Aging', 'Aging & AR-to-GL', 'Aging & AP-to-GL' => 'clock',
    'Alokasi', 'Credit Memo' => 'layers',
    'Transfer', 'Incoming Payment', 'Outgoing Payment', 'Payment', 'Pembayaran', 'Funding Holding', 'IP/OP Otomatis' => 'sync',
    'Bank-to-GL', 'AR-to-GL', 'AP-to-GL', 'Saldo Cut-off' => 'coins',
    'Selisih & Issue', 'Exceptions', 'SLA' => 'alert',
    'Forecast', 'Ringkasan' => 'chart',
    default => 'statement',
};
@endphp
<x-ui.icon :name="$tabIcon" :size="21"/>
