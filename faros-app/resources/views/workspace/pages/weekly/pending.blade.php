@extends('layouts.dashboard-v3')
@section('title','Working Capital — Menyiapkan bukti')
@section('content')
<link rel="stylesheet" href="{{ asset('css/weekly-workspace.css') }}?v={{ filemtime(public_path('css/weekly-workspace.css')) }}">
<div class="wcw" data-weekly-workspace data-weekly-preparing="{{ $display['status'] }}">
<section class="v3-page-header"><button type="button" class="v3-icon-button" data-v3-sidebar-toggle aria-label="Buka atau ciutkan navigasi" aria-expanded="true"><x-ui.icon name="menu"/></button><span class="v3-page-symbol"><x-ui.icon name="chart"/></span><div><h1>Working Capital & Budget Mingguan</h1><p>{{ $environment }} · {{ $currency }} · cut-off {{ $cutoff }} · minggu {{ $week }}</p></div></section>
<nav class="control-tabs" aria-label="Working Capital">@foreach($definition['tabs'] as $name)<a href="{{ request()->fullUrlWithQuery(['tab'=>$name]) }}" @if($name===$tab) aria-current="page" @endif>{{ $name }}</a>@endforeach</nav>
<section class="wcw-panel" role="status" aria-live="polite"><h2>Menyiapkan ringkasan dari bukti tersimpan</h2><p>{{ count($selected) }} perusahaan · {{ $accounts->count() }} rekening. Validasi sumber dan proyeksi dikerjakan oleh worker; halaman tetap dapat digunakan.</p><p data-weekly-prepare-message>@if($display['status']==='WORKER_REQUIRED')Worker antrean belum tersedia. Hubungi administrator untuk mengaktifkan worker display.@elseif($display['status']==='FAILED')Perhitungan belum berhasil. Bukti belum dinyatakan valid; coba muat ulang atau periksa kesehatan antrean.@else Halaman diperbarui otomatis setelah pemeriksaan selesai.@endif</p><progress aria-label="Persiapan ringkasan"></progress><a class="control-button" href="{{ request()->fullUrl() }}">Periksa kembali</a><p>Angka yang belum diketahui tetap belum tersedia. Tidak ada sync penuh, transfer bank atau posting SAP dari halaman ini.</p></section>
</div>
@endsection
