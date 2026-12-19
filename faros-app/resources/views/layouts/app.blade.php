<!doctype html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <meta name="description" content="FAROS — Finance Reconciliation & Working Capital Suite">
    <title>@yield('title', 'Workspace') · FAROS</title>
    <link rel="icon" href="{{ asset('favicon.ico') }}?v={{ filemtime(public_path('favicon.ico')) }}" type="image/x-icon">
    <link rel="stylesheet" href="{{ asset('css/faros.css') }}?v={{ filemtime(public_path('css/faros.css')) }}">
    <script src="{{ asset('js/faros.js') }}" defer></script>
</head>
<body class="@guest auth-page @endguest">
<a class="skip-link" href="#main-content">Lewati ke konten</a>
@auth
    <aside class="sidebar" aria-label="Navigasi utama">
        <a class="brand" href="{{ route('dashboard') }}"><span class="brand-mark" aria-hidden="true">F</span><span>FAROS<small>Finance workspace</small></span></a>
        <div class="nav-label">WORKSPACE</div>
        <nav>
            <a class="nav-link {{ request()->routeIs('dashboard') ? 'active' : '' }}" @if(request()->routeIs('dashboard')) aria-current="page" @endif href="{{ route('dashboard') }}"><span aria-hidden="true">▦</span>Dashboard</a>
            @foreach(config('faros.modules') as $key => $item)
            @continue($key === 'master-data')
                @if($key !== 'administration' || app(\App\Http\Controllers\AdministrationController::class)->allowedTabs(auth()->user()))
                @if($key === 'sap') <div class="nav-label settings-label">PENGATURAN</div> @endif
                <a class="nav-link {{ request()->route('module') === $key ? 'active' : '' }}" @if(request()->route('module') === $key) aria-current="page" @endif href="{{ route('workspace.show', $key) }}"><span aria-hidden="true">{{ ['statements'=>'▤','bank'=>'⇄','ar'=>'↙','ap'=>'↗','working-capital'=>'▥','sap'=>'↻','administration'=>'⚙'][$key] }}</span>{{ $item['label'] }}</a>
                @endif
            @endforeach
        </nav>
        <div class="sidebar-bottom"><span class="status-dot" aria-hidden="true"></span>Fondasi aplikasi · Tahap 1<small>SAP belum terhubung</small></div>
    </aside>
    <div class="workspace">
        <header class="topbar">
            <div class="scope-label"><span class="scope-icon" aria-hidden="true">▧</span><span>Lingkup perusahaan<strong>Belum ditetapkan</strong></span></div>
            <div class="topbar-right"><span class="connection-state">SAP belum terhubung</span><span class="user-name">{{ auth()->user()->name }}</span><form method="post" action="{{ route('logout') }}" data-pending-form>@csrf<button class="button button-quiet" type="submit" data-pending-label="Keluar…">Keluar</button></form></div>
        </header>
        <main id="main-content" class="workspace-main" tabindex="-1">@yield('content')</main>
        <footer class="workspace-footer"><span>FAROS · Finance Reconciliation & Working Capital Suite</span><span>Asia/Jakarta</span></footer>
    </div>
@else
    <main id="main-content" class="auth-layout">@yield('content')</main>
@endauth
<div id="navigation-status" class="visually-hidden" role="status" aria-live="polite"></div>
</body>
</html>
