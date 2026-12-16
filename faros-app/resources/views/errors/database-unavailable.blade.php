<!doctype html>
<html lang="id"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>FAROS · Koneksi data belum siap</title><link rel="stylesheet" href="{{ asset('css/session-recovery.css') }}"></head>
<body><main class="session-recovery" data-database-recovery><div class="brand">FAROS</div><span class="busy-symbol" aria-hidden="true">↻</span><h1>Koneksi data belum siap</h1>
<p role="status">Layanan penyimpanan data belum dapat dihubungi. Coba lagi setelah beberapa saat. Jika berulang, hubungi administrator untuk memeriksa layanan aplikasi.</p>
@if($retrySafe)<button type="button" data-database-retry>Muat ulang</button><noscript><p>Gunakan tombol muat ulang pada browser untuk mencoba kembali.</p></noscript>
@else<p role="alert">Pengiriman tidak diulang otomatis. Setelah koneksi pulih, periksa hasil terakhir sebelum mengirim ulang.</p><a href="{{ route('login', [], false) }}">Kembali ke FAROS</a>@endif
<small>Sesi dan pilihan sumber tetap dipertahankan.</small></main><script src="{{ asset('js/database-recovery.js') }}" defer></script></body></html>
