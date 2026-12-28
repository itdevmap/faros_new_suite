@php
$globalState = request()->attributes->get('faros.context');
$layoutModule = request()->route('module') ?? (($v2Workspace ?? false) && !($dashboardWorkspace ?? false) ? ($module ?? null) : null);
$isReportCenter = $reportCenterWorkspace ?? false;
$isClosing = $layoutModule === 'closing';
$reportTabs = app(\App\Services\Reporting\ReportRegistry::class)->available(auth()->user());
$isStatements = $layoutModule === 'statements';
$isBank = $layoutModule === 'bank';
$isAr = $layoutModule === 'ar';
$isAp = $layoutModule === 'ap';
$isWc = $layoutModule === 'working-capital';
$isControl = $layoutModule === 'administration';
$isSap = $layoutModule === 'sap';
$isOperational = $operational ?? false;
$isFinanceDashboard = $dashboardWorkspace ?? false;
$isV2Dashboard = $isFinanceDashboard && ($v2Workspace ?? false);
$isCanonicalStatements = isset($statementPage) || isset($financialPage);
$isManagement = $managementWorkspace ?? false;
$isReal = $isControl || $isSap || $isOperational;
$opsAllowed = app(\App\Services\AccessControl::class)->allows(auth()->user(),'admin.companies') || app(\App\Services\AccessControl::class)->allows(auth()->user(),'admin.email') || app(\App\Services\AccessControl::class)->companyIds(auth()->user(),'bank.statement.view');
$controlTabs = app(\App\Http\Controllers\AdministrationController::class)->allowedTabs(auth()->user());
@endphp
<!doctype html>
<html lang="id"><head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><meta name="csrf-token" content="{{ csrf_token() }}">
<title>@yield('title') · FAROS</title>
<link rel="stylesheet" href="{{ asset('css/faros.css') }}"><link rel="stylesheet" href="{{ asset('css/premium.css') }}">
<script src="{{ asset('js/faros.js') }}" defer></script><script src="{{ asset('js/premium.js') }}" defer></script>
</head><body class="premium-page">
<a class="skip-link" href="#main-content">Lewati ke konten</a>
<div id="premium-shell" data-ui-style="shared-v3" class="v3-dashboard{{ ($dashboard2??false)?' v3-bank-consolidation':'' }}{{ $isFinanceDashboard ? ' v3-finance-dashboard' : ' v3-control v3-operations' }}{{ $isV2Dashboard ? ' v3-control v3-operations' : '' }}{{ $isSap ? ' v3-sap' : '' }}" @if($arEnhanced??false) data-ar-premium @endif data-control-v3 data-operations-v3 data-control-module="{{ asset('js/control-v3.js') }}?v={{ hash_file('sha256', public_path('js/control-v3.js')) }}" @if($isSap) data-sap-v3 @endif>
<link rel="stylesheet" href="{{ asset('css/dashboard-v3.css') }}">
@if($isStatements)<link rel="stylesheet" href="{{ asset('css/statements-v3.css') }}">@endif
@if($isBank)<link rel="stylesheet" href="{{ asset('css/bank-v3.css') }}">@endif
@if($isAr && !($arEnhanced??false))<link rel="stylesheet" href="{{ asset('css/ar-v3.css') }}">@endif
@if($isAp && !($apEnhanced??false))<link rel="stylesheet" href="{{ asset('css/ap-v3.css') }}">@endif
@if($isWc)<link rel="stylesheet" href="{{ asset('css/wc-v3.css') }}">@endif
@if(!$isFinanceDashboard || $isV2Dashboard)<link rel="stylesheet" href="{{ asset('css/control-v3.css') }}">@endif
@if($isSap)<link rel="stylesheet" href="{{ asset('css/sap-v3.css') }}?v={{ hash_file('sha256', public_path('css/sap-v3.css')) }}">@endif
@if($isWc)<link rel="stylesheet" href="{{ asset('css/wc-operations.css') }}">@endif
@if(!$isFinanceDashboard || $isV2Dashboard)<link rel="stylesheet" href="{{ asset('css/operations-v3.css') }}">@endif
@if(($isManagement || request()->routeIs('management.show')) && !$isFinanceDashboard)<link rel="stylesheet" href="{{ asset('css/management-reports.css') }}">@endif
@if(!$isFinanceDashboard)<link rel="stylesheet" href="{{ asset('css/workspace-parity.css') }}">@endif
@if($isFinanceDashboard)<link rel="stylesheet" href="{{ asset('css/premium-dashboard.css') }}">@endif
<link rel="stylesheet" href="{{ asset('css/canonical-pages.css') }}">
@if(($v2Workspace ?? false) || (config('v2.batch_actions') && $isOperational && ($isBank || $isAr || $isAp)))<link rel="stylesheet" href="{{ asset('css/reconciliation-v2.css') }}?v={{ filemtime(public_path('css/reconciliation-v2.css')) }}">@endif
<style>.v3-dashboard-subnav{padding:2px 8px 7px 38px;display:grid;gap:4px}.v3-dashboard-subnav a{color:#d5f5e4;font-size:10px;text-decoration:none;line-height:1.4}.v3-dashboard-subnav a[aria-current]{color:#fff;font-weight:700}</style>
<aside id="v3-sidebar" class="v3-sidebar" aria-label="Navigasi utama" data-geometry="sidebar">
    <a class="v3-brand" href="{{ route('dashboard',$isOperational?['mode'=>'operational']:[]) }}" data-premium-nav aria-label="FAROS Dashboard"><svg class="v3-brand-symbol" viewBox="0 0 52 72" aria-hidden="true"><path d="m20 19-9 47 29-7-7-40Z" fill="#a4ebbd"/><path d="m16 42 20-16 2 10-24 18Z" fill="#09663f"/><path d="M16 13h20v9H16z" fill="#d8f4c4"/><path d="m12 13 14-10 14 10Z" fill="#7cca93"/><path d="M26 3V0M7 69l40-11" stroke="#d1f5d6" stroke-width="2"/></svg><span><strong>FAROS<sup>®</sup></strong><small>Finance Reconciliation &amp;<br>Working Capital Suite</small></span></a>
    <nav id="v3-primary-nav"><a class="v3-nav{{ $isStatements || $isBank || $isAr || $isAp || $isWc || $isControl || $isSap || $isReportCenter || $isClosing ? '' : ' active' }}" href="{{ route('dashboard',$isOperational?['mode'=>'operational']:[]) }}" data-premium-nav @unless($isStatements || $isBank || $isAr || $isAp || $isWc || $isControl || $isSap || $isReportCenter || $isClosing) aria-current="page" @endunless title="Dashboard"><x-ui.icon name="home" :size="27"/><span>Dashboard</span></a>
        @if(app(\App\Services\Reporting\BankBalanceConsolidation::class)->allowed(auth()->user()))
        <div class="v3-dashboard-subnav"><a href="{{ route('dashboard',['mode'=>'operational']) }}" data-premium-nav>Dashboard 1 · Keuangan</a><a href="{{ route('dashboard.bank-consolidation') }}" data-premium-nav @if(request()->routeIs('dashboard.bank-consolidation')) aria-current="page" @endif>Dashboard 2 · Konsolidasi Saldo Bank</a></div>
        @endif
        @foreach(config('faros.modules') as $key=>$item)
@if($key==='sap' && app(\App\Services\Closing\ClosingAccess::class)->companies(auth()->user()))<a class="v3-nav{{ $isClosing?' active':'' }}" href="{{ route('closing.index') }}" @if($isClosing) aria-current="page" @endif title="Closing"><x-ui.icon name="calendar" :size="27"/><span>Closing</span></a>@endif
@if($key==='sap' && $reportTabs)<a class="v3-nav{{ $isReportCenter?' active':'' }}" href="{{ route('reports.index') }}" data-premium-nav @if($isReportCenter) aria-current="page" @endif title="Laporan"><x-ui.icon name="chart" :size="27"/><span>Laporan</span></a>@endif
@if($key!=='administration'||$controlTabs)<a class="v3-nav{{ ($isStatements && $key==='statements') || ($isBank && $key==='bank') || ($isAr && $key==='ar') || ($isAp && $key==='ap') || ($isWc && $key==='working-capital') || ($isControl && $key==='administration') || ($isSap && $key==='sap') ? ' active' : '' }}" href="{{ route('workspace.show',$isOperational&&in_array($key,['statements','bank','ar','ap','working-capital'],true)?['module'=>$key,'mode'=>'operational']:$key) }}" @if(in_array($key,['bank','statements','ar','ap','working-capital','administration','sap'])) data-premium-nav @endif @if(($isStatements && $key==='statements') || ($isBank && $key==='bank') || ($isAr && $key==='ar') || ($isAp && $key==='ap') || ($isWc && $key==='working-capital') || ($isControl && $key==='administration') || ($isSap && $key==='sap')) aria-current="page" @endif title="{{ $item['label'] }}"><x-ui.icon :name="['statements'=>'statement','bank'=>'bank','ar'=>'users','ap'=>'coins','working-capital'=>'chart','sap'=>'sync','administration'=>'shield'][$key]" :size="27"/><span>{{ ['working-capital'=>'Working Capital & Budget Mingguan','administration'=>'Otorisasi & Audit'][$key] ?? $item['label'] }}</span></a>@endif @endforeach
        <a class="v3-nav v3-reference-link" href="#v3-reference-info" data-v3-reference-toggle title="Gambar Referensi"><x-ui.icon name="picture" :size="27"/><span>Gambar Referensi</span></a>
    </nav><img class="v3-lighthouse" src="{{ asset('images/v3-lighthouse.svg') }}" alt="" aria-hidden="true">
</aside>
<button class="v3-sidebar-scrim" type="button" data-v3-sidebar-scrim aria-label="Tutup navigasi" tabindex="-1" hidden></button>
<div class="v3-workspace">
    <header class="v3-topbar" data-geometry="topbar"><div class="v3-context">
        @include('workspace.global-source-picker')
        @if($dashboard2??false)<form method="get" action="{{ route('dashboard.bank-consolidation') }}" class="d2-header-period"><label>Cut-off <input aria-label="Cut-off Dashboard 2" type="date" name="cutoff" value="{{ $input['cutoff'] }}" max="{{ now('Asia/Jakarta')->toDateString() }}"></label><input type="hidden" name="currency" value="{{ $currency }}"><input type="hidden" name="environment" value="{{ $input['environment'] }}">@if($input['source_id'])<input type="hidden" name="source_id" value="{{ $input['source_id'] }}">@endif @if(count($input['company_ids'])===1)<input type="hidden" name="company_id" value="{{ $input['company_ids'][0] }}">@endif<button type="submit" class="v3-global-apply">Terapkan</button></form>@endif
@if($arEnhanced??false)<a href="#ar-period-tools" class="ar-period-trigger" data-page-period><x-ui.icon name="calendar" :size="18"/><span>Periode <strong>{{ \Carbon\CarbonImmutable::parse($cutoff)->locale('id')->translatedFormat('F Y') }}</strong></span><x-ui.icon name="down" :size="14"/></a>@endif
        @if($isFinanceDashboard && isset($dashboardPage))<button type="button" class="v3-dashboard-period-trigger" data-dashboard-period-open aria-controls="dashboard-period-details" aria-label="Buka filter periode Dashboard"><x-ui.icon name="calendar" :size="17"/><span>Periode <strong>{{ \Carbon\CarbonImmutable::parse($dashboardPage['input']['cutoff'])->format('M Y') }}</strong></span></button>@endif
    </div><div class="v3-top-actions">@if($dashboard2??false)<span class="d2-last-sync">Terakhir sinkronisasi: {{ !empty($model['last_sync'])?\Carbon\CarbonImmutable::parse($model['last_sync'],'UTC')->setTimezone('Asia/Jakarta')->format('d M Y H:i').' WIB':'Belum tersedia' }}</span>@endif<span class="v3-sap-state"><x-ui.icon name="info" :size="17"/>{{ ($arEnhanced??false) ? 'SAP B1 · Read Only' : ($globalState ? ($globalState['mode']==='preview' ? 'Simulasi lokal' : ($globalState['source_id'] ? 'SAP · global' : 'FAROS · global')) : ($isOperational && $isStatements ? 'SAP · pilih sumber' : ($isSap && isset($selected) && $selected?->last_test_at && $selected->is_active ? 'SAP · metadata terbaca' : 'SAP belum terhubung'))) }}</span><button class="v3-icon-button" type="button" data-alerts-toggle aria-expanded="false" aria-label="Keterangan sumber dan simulasi"><x-ui.icon name="bell" :size="23"/></button><div class="v3-profile"><button type="button" class="v3-profile-button" data-v3-profile-toggle aria-expanded="false" aria-controls="v3-profile-menu" aria-label="Profil {{ auth()->user()->name }}"><span class="v3-avatar">{{ mb_strtoupper(mb_substr(auth()->user()->name,0,1)) }}</span><x-ui.icon name="down" :size="14"/></button><div id="v3-profile-menu" class="v3-popover" hidden><strong>{{ auth()->user()->name }}</strong><p>Akun FAROS · sesi aktif</p>@if(app(\App\Services\AccessControl::class)->companyIds(auth()->user(),'reports.view'))<a href="{{ route('dashboard',['mode'=>'operational']) }}">Laporan Management Operasional</a>@endif
@if($isOperational&&app(\App\Services\AccessControl::class)->companyIds(auth()->user(),'bank.match.view'))<a href="{{ route('workspace.show',['module'=>'bank','mode'=>'operational']) }}">Bank Operasional</a>@endif
@if($opsAllowed)<a href="{{ route('workspace.show',['module'=>'statements','mode'=>'operational']) }}">Rekening Koran Operasional</a>@endif<form method="post" action="{{ route('logout') }}" data-pending-form>@csrf<button type="submit" data-pending-label="Keluar…">Keluar dari FAROS</button></form></div></div></div></header>
    <div class="premium-notice v3-notice" data-preview-notice hidden><p><strong>{{ $isReal ? ($isOperational ? 'DATA OPERASIONAL FAROS.' : 'DATA AKSES FAROS · Bukan data SAP.') : 'SIMULASI LOKAL · SAP belum terhubung.' }}</strong> @unless($isReal)Perusahaan berasal dari fixture, bukan scope akses riil. @endunless @if($isOperational)Dokumen dan proses berasal dari MySQL FAROS sesuai hak akses. Status scan/parse/approval terpisah dan tidak berarti SAP matched.@elseif($isStatements)Inbox, dokumen, skor dan hasil baca adalah contoh sintetis; tidak ada email fetch, OCR, import atau approval riil.@elseif($isBank)Mutasi, kandidat dan skor merupakan fixture; draft hanya di browser. Review/approval, duplikasi dan bukti SAP belum tersedia.@elseif($isAr)Invoice/payment adalah contoh sintetis. Aging memakai metadata due date contoh; draft browser bukan pelunasan atau approval SAP.@elseif($isAp)Tagihan/payment adalah fixture; due date sintetis, draft browser saja. Bukti SAP, duplikasi, diskon dan clearing Holding belum diverifikasi.@elseif($isWc)Budget, saldo dan rencana adalah fixture. Actual mendatang belum tersedia; status Approved/VERIFIED bukan bukti operasional. Funding Draft dikecualikan.@elseif($isSap)Konfigurasi SAP aktual. Status metadata mengikuti hasil uji sumber terpilih. Production nonaktif.@elseif($isControl)Role, permission, company access dan audit berasal dari MySQL FAROS. Admin konfigurasi tidak otomatis berhak menyetujui transaksi keuangan.@else KPI Bank/AR/AP contoh Oktober; kas dan budget W46–W50. Tidak ada posting SAP atau perubahan finansial.@endif</p></div>
    <div class="premium-request-state v3-request-state" role="status" aria-live="polite" data-request-status hidden></div>
    <main id="main-content" class="v3-main" tabindex="-1">
    @if(!empty($documentDisplay['refreshing']))<section data-document-display="PREPARING" data-document-retained="1" class="v3-flash" role="status" aria-live="polite"><span data-document-display-message>Menampilkan hasil pemeriksaan terakhir {{ \Carbon\CarbonImmutable::createFromTimestamp($documentDisplay['at'],'Asia/Jakarta')->format('d M Y H:i:s') }} WIB. {{ !empty($documentDisplay['refresh_error'])?'Pembaruan belum berhasil; hasil terakhir tetap tersedia.':'Pembaruan sedang berlangsung.' }}</span><a href="{{ request()->fullUrlWithoutQuery(['display_status']) }}">Coba lagi</a></section>@endif
    @yield('content')@include('workspace.pages.toolbar')</main>
    <div id="v3-reference-info" class="v3-reference-info" hidden><strong>{{ $isStatements ? 'UI-03' : ($isBank ? 'UI-02' : ($isAr ? 'UI-04' : ($isAp ? 'UI-05' : ($isWc ? 'UI-06' : ($isControl ? 'UI-08' : ($isSap ? 'UI-07' : 'UI-01')))))) }} · Referensi V3</strong><p>docs/ui-reference/{{ $isStatements ? '03-bank-statement-ocr-premium.png' : ($isBank ? '02-bank-reconciliation-premium.png' : ($isAr ? '04-ar-reconciliation-premium.png' : ($isAp ? '05-ap-reconciliation-premium.png' : ($isWc ? '06-working-capital-premium.png' : ($isControl ? '08-authorization-premium.png' : ($isSap ? '07-sap-sync-premium.png' : '01-dashboard-premium.png')))))) }} · implementasi lokal berbasis Blade/CSS/SVG. Angka, status koneksi, actual dan approval mengikuti sumber yang tersedia, bukan isi ilustratif gambar.</p><button type="button" data-v3-reference-toggle>Tutup keterangan</button></div>
</div><script id="premium-preview-data" type="application/json">{!! json_encode($preview,JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_HEX_QUOT) !!}</script>@yield('extra-data')
</div><div class="premium-toast" role="status" aria-live="polite" data-preview-toast hidden></div>
</body></html>
