@extends('layouts.dashboard-v3')
@section('title','Hak Akses Modul')
@section('content')
<section class="v3-page-header"><button type="button" class="v3-page-symbol" data-v3-sidebar-toggle aria-controls="v3-primary-nav" aria-expanded="true" aria-label="Ciutkan navigasi"><x-ui.icon name="shield" :size="30"/></button><div><h1>Hak akses modul diperlukan</h1><p>Sumber global tetap aktif. Akses data modul mengikuti izin akun Anda.</p></div></section>
<section class="v3-card"><p role="alert">Akun ini belum memiliki izin untuk modul/perusahaan yang diminta. Tidak ada data keuangan ditampilkan.</p><p>Admin yang berwenang dapat mengatur role dan akses perusahaan melalui Otorisasi & Audit. Pilihan sumber tidak menambahkan hak unggah, laporan, review atau approval.</p><a href="{{ route('context.index') }}">Kembali ke sumber global</a></section>
@endsection
