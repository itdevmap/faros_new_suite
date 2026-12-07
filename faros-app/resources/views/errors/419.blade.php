@if(auth()->check())
@include('errors.premium',['statusCode'=>419,'operational'=>true,'preview'=>['company'=>'Sesuai hak akses','as_of'=>now('Asia/Jakarta')->toDateString()]])
@else
<!doctype html><html lang="id"><head><meta name="viewport" content="width=device-width, initial-scale=1"><title>Status permintaan · FAROS</title><link rel="stylesheet" href="{{ asset('css/faros.css') }}"></head><body><main class="auth-card"><h1>Permintaan belum dapat diselesaikan</h1><p>Status 419. Periksa sesi dan alamat halaman.</p><a href="{{ route('login') }}">Kembali ke FAROS</a></main></body></html>
@endif
