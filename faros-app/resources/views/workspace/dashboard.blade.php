@extends('layouts.app')
@section('title', 'Dashboard')
@section('content')
<div class="breadcrumb">Workspace <span aria-hidden="true">/</span> Dashboard</div>
<div class="page-heading"><div><span class="eyebrow">OVERVIEW</span><h1>Dashboard keuangan</h1><p>Selamat datang, {{ auth()->user()->name }}. Mulai dari informasi yang dapat diverifikasi.</p></div><span class="phase-badge">Tahap 1 · Fondasi</span></div>
<section class="metric-grid" aria-label="Ringkasan keuangan">
    @foreach(['Saldo bank terverifikasi','Piutang outstanding','Utang outstanding','Proyeksi kas akhir'] as $metric)
        <article class="metric-card"><span class="metric-icon" aria-hidden="true">{{ ['▧','↙','↗','▥'][$loop->index] }}</span><h2>{{ $metric }}</h2><strong aria-label="Belum tersedia">—</strong><p>Belum tersedia</p></article>
    @endforeach
</section>
<section class="welcome-card"><div class="welcome-art" aria-hidden="true"><span></span><span></span><span></span><span></span><span></span></div><div><span class="eyebrow">WORKSPACE ANDA SUDAH SIAP</span><h2>Data yang tepat, keputusan yang lebih tenang.</h2><p>Modul bisnis akan tersedia secara bertahap. Saldo, realisasi, dan proyeksi muncul setelah sumber data serta kontrolnya diaktifkan.</p><a class="button button-primary" href="{{ route('workspace.show', 'working-capital') }}">Jelajahi Working Capital <span aria-hidden="true">→</span></a></div></section>
<div class="section-heading"><h2>Area kerja</h2><span>Rekonsiliasi & perencanaan</span></div>
<section class="area-grid" aria-label="Area kerja FAROS">
    @foreach(['statements'=>'Kelola penerimaan rekening koran dan tinjau bukti sumber.','bank'=>'Telusuri pencocokan mutasi bank dengan bukti akuntansi.','ar'=>'Pantau invoice, penerimaan, dan alokasi piutang.','ap'=>'Tinjau tagihan, pembayaran, dan alokasi utang.','working-capital'=>'Pisahkan budget, rencana kas, actual, dan kebutuhan funding.'] as $key=>$description)
        <a class="area-card" href="{{ route('workspace.show', $key) }}"><div><span class="area-number">0{{ $loop->iteration }}</span><span class="availability">Belum aktif</span></div><h3>{{ config('faros.modules.'.$key.'.label') }} <span aria-hidden="true">↗</span></h3><p>{{ $description }}</p></a>
    @endforeach
</section>
@endsection
