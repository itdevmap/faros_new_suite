<!doctype html>
<html lang="id"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<title>Laporan Closing — {{ $page['company'] }} — {{ $page['month'] }}</title>
@if($pdfMode)<style>{!! file_get_contents(public_path('css/closing-report.css')) !!}</style>
@else<link rel="stylesheet" href="{{ \App\Support\FrontendAsset::url('css/closing-report.css') }}"><script src="{{ \App\Support\FrontendAsset::url('js/closing-report.js') }}" defer></script>@endif
</head><body class="closing-report">
@unless($pdfMode)<nav class="report-toolbar" aria-label="Tindakan laporan"><span>Pratinjau laporan · {{ $page['reference'] }}</span><button type="button" data-report-print>Cetak / Simpan PDF</button></nav>@endunless
<main class="report-paper">
    <table class="report-letterhead"><tr><td><strong class="report-brand">FAROS</strong><div class="report-brand-caption">Finance Reconciliation &amp; Working Capital Suite</div></td>
        <td class="report-heading"><h1>{{ ($check['record_type'] ?? 'live') === 'closed' ? 'Laporan Penutupan Internal' : 'Laporan Pemeriksaan Closing' }}</h1><p>{{ $page['company'] }} · {{ $page['month'] }}</p><span>{{ $page['reference'] }}</span></td></tr></table>
    <table class="report-context"><tr><td><span>Perusahaan / BU</span><strong>{{ $page['company'] }}</strong></td><td><span>Periode</span><strong>{{ $page['month'] }}</strong></td><td><span>Environment</span><strong>{{ $check['parameters']['environment'] }}</strong></td><td><span>Mata uang</span><strong>{{ $check['parameters']['currency'] }}</strong></td></tr>
        <tr><td><span>Bukti sampai</span><strong>{{ \Carbon\CarbonImmutable::parse($check['parameters']['cutoff'])->locale('id')->translatedFormat('j F Y') }}</strong></td><td><span>Pemeriksaan lengkap</span><strong>{{ $page['passed'] }} dari {{ $page['total'] }}</strong></td><td colspan="2"><span>Status periode</span><strong class="report-status {{ $page['closed'] || $page['state'] === 'Siap ditutup' ? 'is-complete' : '' }}">{{ $page['state'] }}</strong></td></tr></table>
    <p class="report-introduction">{{ $page['description'] }} {{ ($check['record_type'] ?? 'live') === 'live' ? 'Laporan ini memuat hasil pemeriksaan terkini pada waktu yang tercantum.' : 'Laporan ini menggunakan bukti historis yang tersimpan dan tidak dihitung ulang.' }}</p>
    @foreach($tables as $key => $table)
        @if($section === 'all' || $section === ($table['section'] ?? $key))
            <section class="report-section"><h2>{{ ['checks' => '1. Hasil Pemeriksaan', 'bank' => '2. Kelengkapan Rekening Bank', 'bank_balances' => '3. Selisih Saldo Bank dan SAP GL', 'bank_bridge' => '4. Pembentuk Selisih Saldo', 'documents' => '5. Posisi Piutang dan Utang'][$key] }}</h2>
                <table class="report-data report-{{ $key }}"><thead><tr>@foreach($table['headers'] as $header)<th>{{ $header }}</th>@endforeach</tr></thead><tbody>
                    @forelse($table['rows'] as $row)<tr>@foreach($row as $column => $value)<td @class(['report-amount' => in_array($column, $table['money'], true), 'report-count' => is_int($value)])>{{ in_array($column, $table['money'], true) ? app(\App\Support\MonthlyClosingPage::class)->money($value) : ($value ?? 'Belum tersedia') }}</td>@endforeach</tr>
                    @empty<tr><td colspan="{{ count($table['headers']) }}">Belum ada data terverifikasi dalam cakupan ini.</td></tr>@endforelse
                </tbody></table>
                @if($key === 'documents')<p class="report-caption">Outstanding mencakup seluruh invoice pada cut-off, termasuk invoice lama. Invoice Open dengan saldo diketahui dapat diteruskan ke bulan berikutnya. Nilai belum tersedia tidak dianggap nol.</p>@endif
                @if($key === 'bank')<p class="report-caption">Matching mutasi dan approval kas merupakan status yang berbeda. Periode rekening koran yang belum tersedia perlu dilengkapi pada modul Dokumen Bank.</p>@endif
                @if($key === 'bank_balances')<p class="report-caption">Mata uang {{ $check['parameters']['currency'] }}. Selisih dihitung dari saldo bank dikurangi saldo SAP GL pada tanggal yang sama.</p>@endif
                @if($key === 'bank_bridge')<p class="report-caption">Selisih akhir = selisih awal + pengaruh mutasi masuk + pengaruh mutasi keluar. Pengaruh mutasi keluar dihitung dari nominal keluar SAP GL dikurangi bank. Mutasi neto sudah mencakup kedua arus.</p>@endif
            </section>
        @endif
    @endforeach
    <section class="report-section report-notes"><h2>6. Catatan Pemeriksaan</h2><p>{{ $check['notes'] ?? 'Tidak ada catatan tambahan pada pemeriksaan ini.' }}</p>
        <table class="report-signoff"><tr><td><span>Diperiksa oleh</span><strong>{{ $check['actor_name'] ?? 'Belum tersedia' }}</strong></td>
            <td><span>Waktu pemeriksaan</span><strong>{{ !empty($check['checked_at']) ? \Carbon\CarbonImmutable::parse($check['checked_at'], 'UTC')->timezone('Asia/Jakarta')->format('d/m/Y H:i:s').' WIB' : 'Belum tersedia' }}</strong></td>
            <td><span>Jenis catatan</span><strong>{{ match ($check['record_type'] ?? 'live') { 'closed' => 'Penutupan internal tersimpan', 'check' => 'Pemeriksaan tersimpan', default => 'Pemeriksaan terkini' } }}</strong></td></tr></table>
    </section>
    <section class="report-section report-provenance"><h2>7. Identitas Bukti</h2><p class="report-digest">SHA-256: {{ $check['fingerprint'] }}</p>
        <p class="report-caption">Referensi snapshot, analisis, dan bukti rekening koran tersedia pada lembar Referensi Bukti dalam file Excel atau rincian CSV. Identitas bukti ini mengikat seluruh hasil pemeriksaan pada cakupan yang sama.</p>
    </section>
    <footer class="report-footer">Laporan internal FAROS · {{ $page['company'] }} · {{ $page['month'] }}. Laporan ini tidak menutup periode SAP atau menggantikan persetujuan laporan keuangan.</footer>
</main></body></html>
