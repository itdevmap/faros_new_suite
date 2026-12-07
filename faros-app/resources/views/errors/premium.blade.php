@extends('layouts.dashboard-v3')
@section('title','Status Permintaan')
@section('content')
@php
$statusCode=$statusCode??500;
$heading=$statusCode===403?'Hak akses modul diperlukan':($statusCode===404?'Halaman tidak ditemukan':($statusCode===419?'Sesi formulir telah berakhir':($statusCode===429?'Terlalu banyak permintaan':'Permintaan belum dapat diselesaikan')));
@endphp
<section data-canonical-page="request-state" data-state-code="{{ $statusCode }}">
<header class="v3-page-header control-heading"><button type="button" class="v3-page-symbol" data-v3-sidebar-toggle aria-controls="v3-primary-nav" aria-expanded="true" aria-label="Ciutkan navigasi"><x-ui.icon name="shield" :size="34"/></button><div><h1>{{ $heading }}</h1><p>Status {{ $statusCode }} · Sumber dan izin akun tetap berlaku.</p></div></header>
<x-ui.card :title="$heading" icon="info"><p role="alert">{{ $statusCode===403?'Akun ini belum memiliki izin untuk modul/perusahaan yang diminta. Tidak ada data keuangan ditampilkan.':'Periksa alamat, sesi dan sumber yang dipilih. Muat ulang halaman sebelum mencoba kembali.' }}</p><p class="control-caption">Perubahan sumber tidak menambahkan izin. Jangan mengirim ulang transaksi sebelum memeriksa hasil sebelumnya di riwayat.</p><a class="control-button control-primary" href="{{ route('context.index') }}" data-premium-nav>Kembali ke sumber global</a><a class="control-button" href="{{ route('dashboard') }}" data-premium-nav>Dashboard</a></x-ui.card>
</section>
@endsection
