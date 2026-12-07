@extends('layouts.dashboard-v3')
@section('title','Sumber Data Global')
@section('content')
<section class="v3-page-header"><button type="button" class="v3-page-symbol" data-v3-sidebar-toggle aria-controls="v3-primary-nav" aria-expanded="true" aria-label="Ciutkan navigasi"><x-ui.icon name="database" :size="30"/></button><div><h1>Sumber Data Global</h1><p>Satu pilihan untuk Dashboard, Rekening Koran, Bank, AR, AP, Working Capital dan Laporan.</p></div></section>
@if(session('status'))<p role="status" class="control-feedback">{{ session('status') }}</p>@endif
@if(session('control_error'))<p role="alert" class="control-feedback error">{{ session('control_error') }}</p>@endif
@if($errors->any())<p role="alert" class="control-feedback error">Pilihan belum diterapkan. Periksa perusahaan dan sumber.</p>@endif
<section class="v3-card" data-global-source-overview>
    <h2>{{ $context ? ($context['mode']==='preview'?'Simulasi lokal aktif':'Sumber operasional aktif') : 'Pilih sumber di bagian atas' }}</h2>
    @if($source)
    <p><strong>SAP {{ $source->company_db }} · {{ $source->environment }}</strong></p>
    <p>{{ $source->last_test_at ? 'Koneksi metadata pernah berhasil diuji.' : 'Sumber belum berhasil diuji.' }} Snapshot SAP tersimpan: <strong>{{ $snapshotCount }}</strong>.</p>
    @if(!$snapshotCount)<p>Belum ada snapshot data bisnis. Daftar dan angka operasional tetap kosong sampai sinkronisasi berhasil; data contoh tidak digunakan.</p>@endif
    @elseif($context && $context['mode']==='operational')<p>Data MySQL FAROS, lingkungan {{ $context['environment'] }}, {{ $context['company_id'] ? 'perusahaan terpilih' : 'seluruh perusahaan yang diizinkan' }}. Semua sumber dalam lingkup ini tersedia untuk konsolidasi dan transaksi lintas perusahaan sesuai hak akses.</p>@endif
    <p>Pilihan tersimpan dalam sesi ini dan tetap berlaku saat berpindah menu. Pergantian tidak menjalankan sinkronisasi, mengubah izin, atau melakukan posting SAP.</p>
    <p>Halaman yang dibuka sebelum pergantian sumber harus dimuat ulang sebelum menyimpan. Arsip laporan dari sumber berbeda memerlukan pilihan semua sumber.</p>
    <p>Hak konfigurasi tidak otomatis membuka laporan keuangan, unggah, review atau approval.</p>
    <div class="global-source-links"><a href="{{ route('workspace.show',['module'=>'sap']) }}">Konfigurasi & Sinkronisasi SAP</a><a href="{{ route('workspace.show',['module'=>'statements']) }}">Rekening Koran</a><a href="{{ route('dashboard') }}">Dashboard</a><a href="{{ route('reports.index') }}">Laporan</a></div>
</section>
@endsection
