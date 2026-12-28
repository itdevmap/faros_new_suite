<p class="control-feedback" role="status"><span data-bank-page-message>Memuat data {{ $tab }}… Menu sudah dapat digunakan.</span> <button type="button" class="control-button" data-bank-page-retry hidden>Coba lagi</button></p>
<noscript><p><a href="{{ $bankLoadUrl }}">Tampilkan data {{ $tab }}</a></p></noscript>
@if($tab === 'Matching')
<link rel="stylesheet" href="{{ asset('css/bank-summary.css') }}?v={{ filemtime(public_path('css/bank-summary.css')) }}">
<link rel="stylesheet" href="{{ asset('css/bank-workbench.css') }}?v={{ filemtime(public_path('css/bank-workbench.css')) }}">
<section class="bank-summary" aria-label="Memuat ringkasan rekonsiliasi">
@foreach(['Matched', 'Perlu Review', 'Unmatched', 'Selisih Mutasi Neto Bank–GL'] as $title)
<article class="bank-summary-card"><div class="bank-summary-copy"><header><h2>{{ $title }}</h2></header><strong class="bank-summary-value">Memuat…</strong></div></article>
@endforeach
</section>
<div class="wb-grid">
@foreach(['Daftar Mutasi Bank', 'Detail Mutasi Bank'] as $title)
<section class="wb-card {{ $loop->first ? 'wb-list' : 'wb-detail' }}"><header class="wb-card-header"><h2>{{ $title }}</h2></header><p class="control-caption">Memuat data dan memeriksa bukti…</p></section>
@endforeach
</div>
@else
<link rel="stylesheet" href="{{ asset('css/bank-gl-analysis.css') }}?v={{ filemtime(public_path('css/bank-gl-analysis.css')) }}">
<x-ui.card title="Ringkasan Bank-to-GL" icon="layers"><p class="control-caption">Memuat perbandingan saldo pada rekening dan periode terpilih…</p></x-ui.card>
<x-ui.card title="Pasangan mutasi bank dan SAP GL" icon="layers"><p class="control-caption">Memuat pasangan dan rincian jurnal…</p></x-ui.card>
@endif
