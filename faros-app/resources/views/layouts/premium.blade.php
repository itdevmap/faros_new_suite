<!doctype html>
<html lang="id"><head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><meta name="csrf-token" content="{{ csrf_token() }}">
<title>@yield('title') · FAROS</title>
<link rel="stylesheet" href="{{ asset('css/faros.css') }}"><link rel="stylesheet" href="{{ asset('css/premium.css') }}">
<script src="{{ asset('js/faros.js') }}" defer></script><script src="{{ asset('js/premium.js') }}" defer></script>
</head><body class="premium-page">
<a class="skip-link" href="#main-content">Lewati ke konten</a>
<div id="premium-shell">
<aside class="premium-sidebar" aria-label="Navigasi utama">
    <a class="premium-brand" href="{{ route('dashboard') }}" data-premium-nav><span class="premium-brand-mark">F</span><span>FAROS<small>Finance Reconciliation &<br>Working Capital Suite</small></span></a>
    <nav>
        <a class="premium-nav {{ request()->routeIs('dashboard') ? 'active' : '' }}" href="{{ route('dashboard') }}" data-premium-nav @if(request()->routeIs('dashboard')) aria-current="page" @endif><x-premium-icon name="dashboard"/>Dashboard</a>
        @foreach(config('faros.modules') as $key=>$item)
            @if($key === 'sap')<div class="premium-nav-caption">INTEGRASI & ADMINISTRASI</div>@endif
            <a class="premium-nav {{ request()->route('module') === $key ? 'active' : '' }}" href="{{ route('workspace.show', $key) }}" @if($key === 'bank') data-premium-nav @endif @if(request()->route('module') === $key) aria-current="page" @endif><x-premium-icon :name="['statements'=>'statement','bank'=>'bank','ar'=>'ar','ap'=>'ap','working-capital'=>'layers','sap'=>'sync','administration'=>'users'][$key]"/>{{ $item['label'] }}<x-premium-icon name="chevron" :size="14" class="nav-chevron"/></a>
            @if($key === 'bank' && request()->route('module') === 'bank')<div class="premium-subnav">@foreach($item['tabs'] as $label)<a href="{{ route('workspace.show', ['module'=>'bank','tab'=>$label]) }}" data-premium-nav class="{{ $tab === $label ? 'active' : '' }}">{{ $label === 'Matching' ? 'Matching Transaksi' : $label }}</a>@endforeach</div>@endif
        @endforeach
    </nav>
    <div class="premium-source"><span class="source-symbol"><x-premium-icon name="info"/></span><div><strong>SIMULASI LOKAL</strong><span>SAP belum terhubung</span><small>Data contoh · tanpa posting ERP</small></div></div>
</aside>
<div class="premium-workspace">
<header class="premium-topbar">
    <div class="premium-context"><span class="context-chip"><x-premium-icon name="bank"/><strong>PMO</strong><span class="context-demo">contoh</span></span><span class="context-chip source-chip"><x-premium-icon name="layers"/>Sumber sintetis</span><span class="context-period"><x-premium-icon name="calendar"/><span>Snapshot contoh<strong>16 November 2026</strong></span></span></div>
    <div class="premium-top-actions"><form data-preview-search role="search"><label class="visually-hidden" for="premium-search">Cari mutasi atau dokumen contoh</label><x-premium-icon name="search" :size="17"/><input id="premium-search" name="q" placeholder="Cari mutasi, referensi, dokumen…" autocomplete="off"><kbd>↵</kbd></form><button class="premium-icon-button" type="button" data-alerts-toggle aria-label="Lihat catatan simulasi" aria-expanded="false"><x-premium-icon name="bell"/></button><span class="premium-avatar" aria-hidden="true">{{ mb_strtoupper(mb_substr(auth()->user()->name,0,1)) }}</span><span class="premium-user">{{ auth()->user()->name }}</span><form method="post" action="{{ route('logout') }}" data-pending-form>@csrf<button class="premium-logout" type="submit" data-pending-label="Keluar…">Keluar</button></form></div>
</header>
<div class="preview-disclosure"><span class="preview-label">SIMULASI LOKAL</span><span>Angka dan dokumen contoh. Tidak berasal dari SAP live; tidak mengubah data bisnis.</span><button type="button" data-refresh-preview><x-premium-icon name="sync" :size="14"/>Muat ulang</button></div>
<div class="premium-notice" data-preview-notice hidden><x-premium-icon name="info"/><p>Workspace ini memakai fixture sintetis lokal. Alokasi dan draft hanya untuk evaluasi tampilan. Review/approval finansial belum tersedia.</p></div>
<div class="premium-request-state" role="status" aria-live="polite" data-request-status hidden></div>
<main id="main-content" class="premium-main" tabindex="-1">@yield('content')</main>
<footer class="premium-footer"><span>FAROS · Finance Reconciliation & Working Capital Suite</span><span>Data sintetis · Asia/Jakarta</span></footer>
</div>
<script id="premium-preview-data" type="application/json">{!! json_encode($preview, JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_HEX_QUOT) !!}</script>
</div>
<div class="premium-toast" role="status" aria-live="polite" data-preview-toast hidden></div>
</body></html>
