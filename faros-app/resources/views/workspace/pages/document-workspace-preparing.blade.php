@extends('layouts.dashboard-v3')
@section('title', 'Rekonsiliasi '.strtoupper($module))
@section('content')
<section class="v3-page-header"><div><h1>Rekonsiliasi {{ strtoupper($module) }}</h1><p>{{ $tab }} · Sumber dan hak akses terpilih</p></div></section>
<section class="v3-panel" data-document-display="{{ $display['status'] }}" style="padding:24px;border:1px solid #c7e9db;border-radius:16px;background:#f7fffa" role="status" aria-live="polite">
<h2>{{ $display['status']==='PREPARING'?'Menyiapkan data terverifikasi':'Data belum dapat dimuat' }}</h2>
<p data-document-display-message>{{ $display['status']==='PREPARING'?'Pemeriksaan bukti berjalan di worker. Halaman ini akan diperbarui otomatis; Anda dapat membuka menu lain.':'Periksa worker pembacaan atau coba kembali. Nominal belum ditampilkan karena pemeriksaan belum selesai.' }}</p>
<a href="{{ request()->fullUrlWithoutQuery(['display_status']) }}">Coba lagi</a>
</section>
@endsection
