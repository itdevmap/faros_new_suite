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
    $canOpenBank = $isOperational && $access->companyIds($user, 'bank.match.view');
    $workspacePeriod = isset($tab) ? request()->attributes->get('faros.workspace_period') : null;
    $findingsInput = $dashboardPage['input'] ?? (($isManagement ?? false) ? ($input ?? []) : []);
    $findingsInput += array_filter([
        'company_ids' => !empty($globalState['company_id']) ? [(int) $globalState['company_id']] : null,
        'source_id' => $globalState['source_id'] ?? null,
        'environment' => config('faros.data_partition'),
        'period_start' => $workspacePeriod['from'] ?? request('period_start', request('date_from')),
        'cutoff' => $workspacePeriod['to'] ?? request('period_end', request('date_to', request('cutoff'))),
    ], fn ($value) => $value !== null && $value !== '');
@endphp
<header @class(['v3-topbar', 'v3-topbar-pinned' => $workspacePeriod['pinned'] ?? false]) data-geometry="topbar">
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

        @if($workspacePeriod !== null)
            @include('layouts.workspace-period-picker')
        @elseif($isOperational && request()->route('module') === 'bank' && isset($documentIssues['account']))
            @include('layouts.bank-findings-period-picker')
        @endif
        @if($isFinanceDashboard && isset($dashboardPage))
            @php
                $dashboardInput = $dashboardPage['input'];
                $dashboardFrom = \Carbon\CarbonImmutable::parse($dashboardInput['period_start'])->locale('id');
                $dashboardUntil = \Carbon\CarbonImmutable::parse($dashboardInput['cutoff'])->locale('id');
                $dashboardPeriodLabel = $dashboardFrom->translatedFormat('j M Y')
                    .($dashboardInput['period_start'] !== $dashboardInput['cutoff'] ? ' – '.$dashboardUntil->translatedFormat('j M Y') : '');
            @endphp
            <details class="v3-workspace-period" data-dashboard-period-control>
            <summary class="v3-dashboard-period-trigger v3-period-trigger" data-dashboard-period-open aria-label="Ubah periode Dashboard: {{ $dashboardPeriodLabel }}" title="{{ $dashboardPeriodLabel }}">
                <x-ui.period-trigger-content :label="$dashboardPeriodLabel" />
            </summary>
            <form method="get" action="{{ route('dashboard') }}" class="v3-period-popover" data-dashboard-period-filter>
                @foreach($dashboardInput['company_ids'] ?? [] as $companyId)
                    <input type="hidden" name="company_ids[]" value="{{ $companyId }}">
                @endforeach
                @foreach(\Illuminate\Support\Arr::only($dashboardInput, ['environment', 'source_id', 'currency', 'sla_hours', 'ar_control', 'ap_control']) as $field => $value)
                    @if($value !== null)<input type="hidden" name="{{ $field }}" value="{{ $value }}">@endif
                @endforeach
                <div class="v3-period-range">
                    <label>Dari<input type="date" name="period_start" value="{{ old('period_start', $dashboardInput['period_start']) }}" required></label>
                    <label>Sampai<input type="date" name="cutoff" value="{{ old('cutoff', $dashboardInput['cutoff']) }}" max="{{ now('Asia/Jakarta')->toDateString() }}" required></label>
                </div>
                <div class="control-actions"><button type="submit" class="v3-period-submit">Terapkan</button></div>
                @if($dashboardPage['meta']['details_url'] && array_intersect((array) $canOpenBank, $dashboardInput['company_ids'] ?? []))<a href="{{ $dashboardPage['meta']['details_url'] }}" data-premium-nav>Laporan rinci</a>@endif
            </form>
            </details>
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
