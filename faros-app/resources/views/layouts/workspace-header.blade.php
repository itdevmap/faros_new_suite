@php
    $sourceStatus = match (true) {
        $arEnhanced ?? false => 'SAP B1 · Read Only',
        (bool) $globalState => $globalState['source_id'] ? 'SAP · global' : 'FAROS · global',
        $isOperational && $isStatements => 'SAP · pilih sumber',
        $isSap && isset($selected) && $selected?->last_test_at && $selected->is_active => 'SAP · metadata terbaca',
        default => 'SAP belum terhubung',
    };
    $user = auth()->user();
    $access = app(\App\Services\AccessControl::class);
    $initial = mb_strtoupper(mb_substr($user->name, 0, 1));
    $canOpenDashboard = $access->companyIds($user, 'reports.view');
    $canOpenBank = $isOperational ? $access->companyIds($user, 'bank.match.view') : [];
    $workspacePeriod = isset($tab) ? request()->attributes->get('faros.workspace_period') : null;
    $globalPeriod = \App\Http\WorkspacePeriod::global(request());
    $periodRoute = request()->route()?->getName();
    $periodTab = $tab ?? request()->query('tab');
    $findingsInput = $dashboardPage['input'] ?? (($isManagement ?? false) ? ($input ?? []) : []);
    $findingsInput += array_filter([
        'company_ids' => !empty($globalState['company_id']) ? [(int) $globalState['company_id']] : null,
        'source_id' => $globalState['source_id'] ?? null,
        'environment' => config('faros.data_partition'),
        'period_start' => $globalPeriod['from'] ?? $workspacePeriod['from'] ?? request('period_start', request('date_from')),
        'cutoff' => $globalPeriod['to'] ?? $workspacePeriod['to'] ?? request('period_end', request('date_to', request('cutoff'))),
    ], fn ($value) => $value !== null && $value !== '');
@endphp
<header @class(['v3-topbar', 'v3-topbar-pinned' => $globalPeriod !== null || ($workspacePeriod['pinned'] ?? false)]) data-geometry="topbar">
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

        @if(in_array($periodRoute, \App\Http\WorkspacePeriod::GLOBAL_ROUTES, true) && $layoutModule !== 'closing' && $periodTab !== 'Closing Readiness' && ($kind ?? null) !== 'audit_closing')
            @include('layouts.workspace-period-picker')
        @endif
    </div>

    <div class="v3-top-actions">
        <span class="v3-sap-state">
            <x-ui.icon name="info" :size="17"/>
            <span>{{ $sourceStatus }}</span>
        </span>
        @if($canOpenDashboard)
            <a class="v3-icon-button" href="{{ route('management.findings', \App\Support\ManagementPage::query($findingsInput)) }}" data-premium-nav
                aria-label="Buka Temuan dan Tindak Lanjut" title="Temuan & Tindak Lanjut"><x-ui.icon name="bell" :size="23"/></a>
        @endif
        <div class="v3-profile">
            <button type="button" class="v3-profile-button" data-v3-profile-toggle aria-expanded="false" aria-controls="v3-profile-menu" aria-label="Profil {{ $user->name }}">
                <span class="v3-avatar" aria-hidden="true">{{ $initial }}</span>
                <x-ui.icon name="down" :size="14"/>
            </button>
            <div id="v3-profile-menu" class="v3-popover v3-profile-menu" hidden>
                <div class="v3-profile-identity">
                    <span class="v3-avatar" aria-hidden="true">{{ $initial }}</span>
                    <div>
                        <strong>{{ $user->name }}</strong>
                        <span class="v3-profile-session">Sesi aktif</span>
                    </div>
                </div>
                @if($canOpenDashboard || $canOpenBank || $opsAllowed)
                    <nav class="v3-profile-links" aria-label="Pintasan profil">
                        @if($canOpenDashboard)
                            <a href="{{ route('dashboard', ['mode' => 'operational']) }}"><x-ui.icon name="chart" :size="17"/>Dashboard Keuangan</a>
                        @endif
                        @if($canOpenBank)
                            <a href="{{ route('workspace.show', ['module' => 'bank', 'mode' => 'operational']) }}"><x-ui.icon name="bank" :size="17"/>Rekonsiliasi Bank</a>
                        @endif
                        @if($opsAllowed)
                            <a href="{{ route('workspace.show', ['module' => 'statements', 'mode' => 'operational']) }}"><x-ui.icon name="statement" :size="17"/>Dokumen Bank</a>
                        @endif
                    </nav>
                @endif
                <form class="v3-profile-logout" method="post" action="{{ route('logout') }}" data-pending-form>
                    @csrf
                    <button type="submit" data-pending-label="Keluar…"><x-ui.icon name="logout" :size="17"/>Keluar dari FAROS</button>
                </form>
            </div>
        </div>
    </div>
</header>
