@extends('layouts.app')
@section('title', 'Masuk')
@section('content')
<section class="login-story" aria-labelledby="story-title">
    <a class="brand" href="{{ url('/') }}"><span class="brand-mark" aria-hidden="true">F</span><span>FAROS<small>Finance workspace</small></span></a>
    <div class="story-copy"><span class="eyebrow">CLARITY FOR EVERY DECISION</span><h1 id="story-title">Satu ruang kerja.<br>Keuangan lebih jelas.</h1><p>Satukan perjalanan rekonsiliasi dan perencanaan kas dengan bukti yang dapat ditelusuri.</p><div class="story-line"></div><div class="story-principles"><span>01 <strong>Rekonsiliasi</strong></span><span>02 <strong>Working Capital</strong></span><span>03 <strong>Kontrol & Audit</strong></span></div></div>
    <p class="story-foot">Finance Reconciliation & Working Capital Suite</p>
</section>
<section class="login-panel" aria-labelledby="login-title">
    <div class="login-card"><span class="eyebrow">SELAMAT DATANG</span><h2 id="login-title">Masuk ke FAROS</h2><p class="intro">Gunakan akun yang diberikan administrator Anda.</p>
        @if($errors->any())<div class="alert alert-error" role="alert">{{ $errors->first() }}</div>@endif
        @if($sessionExpired ?? false)<div class="alert" role="status">Sesi login berakhir. Silakan masuk kembali.</div>@endif
        <form method="post" action="{{ route('login.store') }}" data-pending-form>
            @csrf
            <div class="form-field"><label for="nik">NIK</label><input id="nik" name="nik" type="text" autocomplete="username" autocapitalize="none" spellcheck="false" required maxlength="254" autofocus placeholder="Masukkan NIK" aria-describedby="nik-login-help" @if($errors->has('nik') || $errors->has('email')) aria-invalid="true" @endif><small id="nik-login-help">Akun yang belum memiliki NIK dapat menggunakan email sementara.</small></div>
            <div class="form-field"><label for="password">Kata sandi</label><input id="password" name="password" type="password" autocomplete="current-password" required maxlength="1024"></div>
            <button class="button button-primary login-submit" type="submit" data-pending-label="Memeriksa akun…">Masuk ke workspace <span aria-hidden="true">→</span></button>
        </form>
        <div class="login-help"><span aria-hidden="true">ⓘ</span><p>Belum memiliki akun atau tidak dapat masuk?<br>Hubungi administrator FAROS Anda.</p></div>
        <div class="login-phase"><span class="status-dot" aria-hidden="true"></span>Fondasi aplikasi · Tahap 1<span>SAP belum terhubung</span></div>
    </div>
</section>
@endsection
