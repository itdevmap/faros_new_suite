@php
$globalState = request()->attributes->get('faros.context');
$layoutModule = request()->route('module') ?? (($v2Workspace ?? false) && !($dashboardWorkspace ?? false) ? ($module ?? null) : ($workspaceModule ?? null));
$isReportCenter = $reportCenterWorkspace ?? false;
$isStatements = $layoutModule === 'statements';
$isBank = $layoutModule === 'bank';
$isAr = $layoutModule === 'ar';
$isAp = $layoutModule === 'ap';
$isWc = $layoutModule === 'working-capital';
$isMasterData = $layoutModule === 'master-data';
$isControl = $layoutModule === 'administration';
$isSap = $layoutModule === 'sap';
$isOperational = $operational ?? false;
$isFinanceDashboard = $dashboardWorkspace ?? false;
$isV2Dashboard = $isFinanceDashboard && ($v2Workspace ?? false);
$isCanonicalStatements = isset($statementPage) || isset($financialPage);
$isManagement = $managementWorkspace ?? false;
$navigationGroups = app(\App\Support\WorkspaceNavigation::class)->groups(request(), $layoutModule, $isOperational, $isReportCenter);

$opsAllowed = app(\App\Services\AccessControl::class)->allows(auth()->user(),'admin.companies') || app(\App\Services\AccessControl::class)->allows(auth()->user(),'admin.email') || app(\App\Services\AccessControl::class)->companyIds(auth()->user(),'bank.statement.view');
@endphp
<!doctype html>
<html lang="id"><head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><meta name="csrf-token" content="{{ csrf_token() }}">
<meta name="faros-login-url" content="{{ route('login', ['expired' => 1], absolute: false) }}">
<meta name="faros-view-budget-ms" content="{{ \App\Support\ViewLoadBudget::MILLISECONDS }}">
<title>@yield('title') · FAROS</title>
<link rel="icon" href="{{ asset('favicon.ico') }}?v={{ filemtime(public_path('favicon.ico')) }}" type="image/x-icon">
<link rel="stylesheet" href="{{ \App\Support\FrontendAsset::url('css/faros.css') }}"><link rel="stylesheet" href="{{ \App\Support\FrontendAsset::url('css/premium.css') }}">
<link rel="stylesheet" href="{{ \App\Support\FrontendAsset::url('css/responsive-workspace.css') }}">
<link rel="stylesheet" href="{{ \App\Support\FrontendAsset::url('css/dashboard-v3.css') }}">
<link rel="stylesheet" href="{{ \App\Support\FrontendAsset::url('css/workspace-geometry.css') }}">
<link rel="stylesheet" href="{{ \App\Support\FrontendAsset::url('css/workspace-spacing.css') }}">
<script src="{{ asset('js/faros.js') }}" defer></script><script src="{{ asset('js/premium.js') }}?v={{ filemtime(public_path('js/premium.js')) }}" defer></script>
<script src="{{ asset('js/responsive-tables.js') }}?v={{ filemtime(public_path('js/responsive-tables.js')) }}" defer></script>
</head><body class="premium-page">
<a class="skip-link" href="#main-content">Lewati ke konten</a>
<div id="premium-shell" data-ui-style="shared-v3" class="v3-dashboard{{ $isFinanceDashboard ? ' v3-finance-dashboard' : ' v3-control v3-operations' }}{{ $isV2Dashboard ? ' v3-control v3-operations' : '' }}{{ $isSap ? ' v3-sap' : '' }}" @if($arEnhanced??false) data-ar-premium @endif data-control-v3 data-operations-v3 data-control-module="{{ asset('js/control-v3.js') }}?v={{ filemtime(public_path('js/control-v3.js')) }}" @if($isSap) data-sap-v3 @endif>
@include('layouts.workspace-sidebar-state')
@if($isStatements)<link rel="stylesheet" href="{{ \App\Support\FrontendAsset::url('css/statements-v3.css') }}">@endif
@if($isBank)<link rel="stylesheet" href="{{ \App\Support\FrontendAsset::url('css/bank-v3.css') }}">@endif
@if($isAr && !($arEnhanced??false))<link rel="stylesheet" href="{{ \App\Support\FrontendAsset::url('css/ar-v3.css') }}">@endif
@if($isAp && !($apEnhanced??false))<link rel="stylesheet" href="{{ \App\Support\FrontendAsset::url('css/ap-v3.css') }}">@endif
@if($isWc)<link rel="stylesheet" href="{{ \App\Support\FrontendAsset::url('css/wc-v3.css') }}">@endif
@if(!$isFinanceDashboard || $isV2Dashboard)<link rel="stylesheet" href="{{ \App\Support\FrontendAsset::url('css/control-v3.css') }}">@endif
@if($isSap)<link rel="stylesheet" href="{{ \App\Support\FrontendAsset::url('css/sap-v3.css') }}">@endif
@if($isWc)<link rel="stylesheet" href="{{ \App\Support\FrontendAsset::url('css/wc-operations.css') }}">@endif
@if(!$isFinanceDashboard || $isV2Dashboard)<link rel="stylesheet" href="{{ \App\Support\FrontendAsset::url('css/operations-v3.css') }}">@endif
@if(($isManagement || request()->routeIs('management.show')) && !$isFinanceDashboard && $layoutModule !== 'closing')<link rel="stylesheet" href="{{ \App\Support\FrontendAsset::url('css/management-reports.css') }}">@endif
@if($layoutModule === 'closing')<link rel="stylesheet" href="{{ \App\Support\FrontendAsset::url('css/closing-workspace.css') }}">@endif
@if($layoutModule === 'ar-ap-bank')<link rel="stylesheet" href="{{ \App\Support\FrontendAsset::url('css/invoice-bank.css') }}">@endif
@if(!$isFinanceDashboard)<link rel="stylesheet" href="{{ \App\Support\FrontendAsset::url('css/workspace-parity.css') }}">@endif
@if($isFinanceDashboard)<link rel="stylesheet" href="{{ \App\Support\FrontendAsset::url('css/premium-dashboard.css') }}">@endif
<link rel="stylesheet" href="{{ \App\Support\FrontendAsset::url('css/canonical-pages.css') }}">
<link rel="stylesheet" href="{{ \App\Support\FrontendAsset::url('css/workspace-shell.css') }}">
@if(($v2Workspace ?? false) || (config('v2.batch_actions') && $isOperational && ($isBank || $isAr || $isAp)))<link rel="stylesheet" href="{{ \App\Support\FrontendAsset::url('css/reconciliation-v2.css') }}">@endif
@include('layouts.workspace-sidebar')
<button class="v3-sidebar-scrim" type="button" data-v3-sidebar-scrim aria-label="Tutup navigasi" tabindex="-1" hidden></button>
<div class="v3-workspace">
    @include('layouts.workspace-header')
    <div class="premium-notice v3-notice" data-preview-notice hidden><p>Data dan dokumen mengikuti perusahaan, sumber, dan izin pengguna.</p></div>
    <div class="premium-request-state v3-request-state" role="status" aria-live="polite" data-request-status hidden></div>
    <main id="main-content" class="v3-main" tabindex="-1">
    @if(!empty($documentDisplay['refreshing']))<section data-document-display="PREPARING" data-document-retained="1" class="v3-flash" role="status" aria-live="polite"><span data-document-display-message>Menampilkan hasil pemeriksaan terakhir {{ \Carbon\CarbonImmutable::createFromTimestamp($documentDisplay['at'],'Asia/Jakarta')->format('d M Y H:i:s') }} WIB. {{ !empty($documentDisplay['refresh_error'])?'Pembaruan belum berhasil; hasil terakhir tetap tersedia.':'Pembaruan sedang berlangsung.' }}</span><a href="{{ request()->fullUrlWithoutQuery(['display_status']) }}">Coba lagi</a></section>@endif
    @yield('content')@include('workspace.pages.toolbar')</main>
    <div id="v3-reference-info" class="v3-reference-info" hidden><strong>{{ $isStatements ? 'UI-03' : ($isBank ? 'UI-02' : ($isAr ? 'UI-04' : ($isAp ? 'UI-05' : ($isWc ? 'UI-06' : ($isControl ? 'UI-08' : ($isSap ? 'UI-07' : 'UI-01')))))) }} · Referensi V3</strong><p>docs/ui-reference/{{ $isStatements ? '03-bank-statement-ocr-premium.png' : ($isBank ? '02-bank-reconciliation-premium.png' : ($isAr ? '04-ar-reconciliation-premium.png' : ($isAp ? '05-ap-reconciliation-premium.png' : ($isWc ? '06-working-capital-premium.png' : ($isControl ? '08-authorization-premium.png' : ($isSap ? '07-sap-sync-premium.png' : '01-dashboard-premium.png')))))) }} · implementasi lokal berbasis Blade/CSS/SVG. Angka, status koneksi, actual dan approval mengikuti sumber yang tersedia, bukan isi ilustratif gambar.</p><button type="button" data-v3-reference-toggle>Tutup keterangan</button></div>
</div>@yield('extra-data')
@include('layouts.workspace-date-filter-template')
</div><div class="premium-toast" role="status" aria-live="polite" data-preview-toast hidden></div>
</body></html>
