@extends('layouts.app')
@section('title', $definition['label'].' · '.$tab)
@section('content')
<div class="breadcrumb">Workspace <span aria-hidden="true">/</span> {{ $definition['label'] }} <span aria-hidden="true">/</span> {{ $tab }}</div>
<div class="page-heading"><div><span class="eyebrow">{{ $module === 'working-capital' ? 'CASH PLANNING' : 'WORKSPACE' }}</span><h1>{{ $definition['label'] }}</h1><p>{{ $module === 'working-capital' ? 'Budget, rencana penerimaan dan pembayaran, realisasi, serta kebutuhan kas.' : 'Informasi dan aktivitas dalam satu area kerja yang terstruktur.' }}</p></div><span class="phase-badge">Belum aktif</span></div>
<nav class="module-tabs" aria-label="Tab {{ $definition['label'] }}">
    @foreach($definition['tabs'] as $label)<a data-tab-link href="{{ route('workspace.show', ['module'=>$module, 'tab'=>$label]) }}" class="{{ $tab === $label ? 'active' : '' }}" @if($tab === $label) aria-current="page" @endif>{{ $label }}</a>@endforeach
</nav>
<section class="empty-state" aria-labelledby="empty-title"><div class="empty-icon" aria-hidden="true">{{ $module === 'working-capital' ? '▥' : '▤' }}</div><span class="eyebrow">BELUM ADA DATA</span><h2 id="empty-title">{{ $tab }} belum tersedia</h2>
    @if($module === 'working-capital')
        <p>{{ [
            'Ringkasan'=>'Ringkasan kas akan tersedia setelah saldo cut-off dan rencana mingguan memiliki bukti yang memadai.',
            'Saldo Cut-off'=>'Saldo perlu didukung bukti per rekening. Verified, Provisional, Missing, dan Invalid Master akan ditampilkan secara terpisah.',
            'Budget Mingguan'=>'Budget penerimaan AR dan pembayaran AP adalah baseline per minggu yang memerlukan review serta approval tersendiri.',
            'Rencana AR'=>'Pilih rencana penerimaan dari dokumen yang berhak diakses, beserta tanggal, jumlah, dan probabilitasnya.',
            'Rencana AP'=>'Jadwalkan rencana pembayaran berdasarkan tagihan, tanggal, jumlah, dan prioritasnya.',
            'Forecast'=>'Proyeksi kas memerlukan saldo awal yang eligible, rencana AR/AP, dan funding yang telah disetujui.',
            'Funding Holding'=>'Permintaan dan approval pendanaan antarperusahaan akan dicatat terpisah. Proposal draft tidak menambah kas tersedia.',
            'Budget vs Actual'=>'Bandingkan baseline budget yang disetujui dengan actual tervalidasi dan coverage as-of. Actual yang belum tersedia tidak bernilai nol.',
            'Laporan'=>'Laporan per perusahaan, rekening, mata uang, dan minggu memerlukan sumber terverifikasi serta eliminasi transfer antarperusahaan.',
        ][$tab] }}</p>
    @elseif($module === 'sap')<p>Koneksi SAP belum dikonfigurasi. Belum ada autentikasi, sinkronisasi, atau data SAP yang dibaca oleh aplikasi ini.</p>
    @elseif($module === 'administration')<p>Pengaturan role, hak akses perusahaan, dan audit lengkap akan diaktifkan pada tahap berikutnya. Akun saat ini hanya memiliki akses ke kerangka workspace.</p>
    @else<p>Informasi akan tersedia setelah modul diaktifkan dan sumber datanya divalidasi. Tidak ada transaksi bisnis yang diproses dari halaman ini.</p>@endif
    <span class="empty-note">Rencana aktivasi · Tahap {{ $definition['phase'] }}</span><a class="button button-outline" href="{{ route('dashboard') }}">Kembali ke dashboard</a>
</section>
@endsection
