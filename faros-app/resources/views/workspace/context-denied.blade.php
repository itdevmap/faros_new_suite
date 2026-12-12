@extends('layouts.dashboard-v3')
@section('title','Hak Akses Modul')
@section('content')
<section class="v3-page-header"><span class="v3-page-symbol" aria-hidden="true"><x-ui.icon name="shield" :size="30"/></span><div class="v3-heading-copy"><h1>Hak akses modul diperlukan</h1><x-ui.workspace-heading-info><p>Sumber global tetap aktif. Akses data modul mengikuti izin akun Anda.</p></x-ui.workspace-heading-info></div></section>
<section class="v3-card"><p role="alert">Akun ini belum memiliki izin untuk modul/perusahaan yang diminta. Tidak ada data keuangan ditampilkan.</p><p>Admin yang berwenang dapat mengatur role dan akses perusahaan melalui Otorisasi & Audit. Pilihan sumber tidak menambahkan hak unggah, laporan, review atau approval.</p><a href="{{ route('context.index') }}">Kembali ke sumber global</a></section>
@endsection
