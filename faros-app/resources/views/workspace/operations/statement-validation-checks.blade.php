@php
    $checkLabels = [
        'account_identity' => 'Identitas rekening dari header asli', 'currency' => 'Mata uang sumber',
        'period' => 'Periode sumber & cut-off', 'opening' => 'Saldo awal tersedia', 'closing' => 'Saldo akhir tersedia',
        'source_headers' => 'Header tidak ambigu', 'source_environment' => 'Lingkungan data sesuai',
        'all_rows_read' => 'Seluruh baris terbaca', 'pages_complete' => 'Seluruh halaman tersedia',
        'row_values' => 'Tanggal & nilai transaksi valid', 'running_balance' => 'Saldo berjalan konsisten',
        'closing_equation' => 'Saldo akhir sesuai mutasi', 'unique_transactions' => 'Tidak ada transaksi ambigu/duplikat',
    ];
@endphp
<ul class="ops-source-checks">
    @foreach($selectedEvidence['validation']['checks'] as $check => $valid)
        <li><span @class(['control-pill', 'yes' => $valid, 'no' => ! $valid])>{{ $valid ? 'Lulus' : 'Periksa' }}</span>{{ $checkLabels[$check] ?? $check }}</li>
    @endforeach
</ul>
