@php
    $sourceStatus = match (true) {
        $arEnhanced ?? false => 'SAP B1 ? Read Only',
        (bool) $globalState => $globalState['source_id'] ? 'SAP ? global' : 'FAROS ? global',
        $isOperational && $isStatements => 'SAP ? pilih sumber',
        $isSap && isset($selected) && $selected?->last_test_at && $selected->is_active => 'SAP ? metadata terbaca',
        default => 'SAP belum terhubung',
    };
    $user = auth()->user();
    $access = app(\App\Services\AccessControl::class);
@endphp
<header class="v3-topbar" data-geometry="topbar">
    <button class="v3-icon-button v3-sidebar-toggle" type="button" data-v3-sidebar-toggle aria-controls="v3-sidebar" aria-expanded="true" aria-label="Ciutkan navigasi" title="Ciutkan navigasi">
        <x-ui.icon name="menu" :size="20"/>
    </button>

    <div class="v3-context">
        <button class="v3-icon-button v3-context-trigger" type="button" data-v3-context-toggle aria-expanded="false" aria-controls="v3-context-panel" title="Perusahaan dan sumber" aria-label="Perusahaan dan sumber">
            <x-ui.icon name="database" :size="19"/>
            <span>Sumber</span>
        </button>
        <div class="v3-context-panel" id="v3-context-panel">
            @include('workspace.global-source-picker')
            @if(config('faros.e2e_uat'))
                <span class="control-pill" title="{{ config('faros.e2e_batch_code') }}" aria-label="Lingkup pengujian {{ config('faros.e2e_batch_code') }}">TEST DATA</span>
            @endif
        </div>

        @if($arEnhanced ?? false)
            <a href="#ar-period-tools" class="ar-period-trigger" data-page-period title="Buka filter periode AR" aria-label="Buka filter periode AR">
                <x-ui.icon name="calendar" :size="18"/>
                <span>Periode <strong>{{ \Carbon\CarbonImmutable::parse($cutoff)->locale('id')->translatedFormat('F Y') }}</strong></span>
                <x-ui.icon name="down" :size="14"/>
            </a>
        @endif
        @if($isFinanceDashboard && isset($dashboardPage))
            <button type="button" class="v3-dashboard-period-trigger" data-dashboard-period-open aria-controls="dashboard-period-details" aria-label="Buka filter periode Dashboard">
                <x-ui.icon name="calendar" :size="17"/>
                <span>Periode <strong>{{ \Carbon\CarbonImmutable::parse($dashboardPage['input']['cutoff'])->format('M Y') }}</strong></span>
            </button>
        @endif
    </div>

    <div class="v3-top-actions">
        <span class="v3-sap-state">
            <x-ui.icon name="info" :size="17"/>
            <span>{{ $sourceStatus }}</span>
        </span>
        <button class="v3-icon-button" type="button" data-alerts-toggle aria-expanded="false" aria-label="Keterangan sumber" title="Keterangan sumber">
            <x-ui.icon name="bell" :size="23"/>
        </button>
        <div class="v3-profile">
            <button type="button" class="v3-profile-button" data-v3-profile-toggle aria-expanded="false" aria-controls="v3-profile-menu" aria-label="Profil {{ $user->name }}">
                <span class="v3-avatar">{{ mb_strtoupper(mb_substr($user->name, 0, 1)) }}</span>
                <x-ui.icon name="down" :size="14"/>
            </button>
            <div id="v3-profile-menu" class="v3-popover" hidden>
                <strong>{{ $user->name }}</strong>
                <p>Akun FAROS ? sesi aktif</p>
                @if($access->companyIds($user, 'reports.view'))
                    <a href="{{ route('dashboard', ['mode' => 'operational']) }}">Laporan Management Operasional</a>
                @endif
                @if($isOperational && $access->companyIds($user, 'bank.match.view'))
                    <a href="{{ route('workspace.show', ['module' => 'bank', 'mode' => 'operational']) }}">Bank Operasional</a>
                @endif
                @if($opsAllowed)
                    <a href="{{ route('workspace.show', ['module' => 'statements', 'mode' => 'operational']) }}">Rekening Koran Operasional</a>
                @endif
                <form method="post" action="{{ route('logout') }}" data-pending-form>
                    @csrf
                    <button type="submit" data-pending-label="Keluar?">Keluar dari FAROS</button>
                </form>
            </div>
        </div>
    </div>
</header>
