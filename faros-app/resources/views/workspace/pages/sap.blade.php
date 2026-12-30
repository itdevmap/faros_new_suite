@extends('layouts.dashboard-v3')
@section('title', 'Koneksi SAP & Sync')
@section('content')
@php
    $appliedSource = app(\App\Services\GlobalSourceContext::class)->current();
    $sapPolicy = app(\App\Services\Sap\SapPolicy::class);
    $environmentEnabled = $selected && $sapPolicy->environmentEnabled($selected->environment);
    $connectionReady = $selected?->last_test_at && $selected->is_active && $environmentEnabled;
    $connectionStatus = match (true) {
        !$selected => 'Belum ada sumber',
        !$environmentEnabled => 'Lingkungan belum diaktifkan',
        !$selected->is_active => 'Sumber nonaktif',
        (bool) $connectionReady => 'Koneksi teruji',
        default => 'Belum diuji',
    };
    $lastTest = $selected?->last_test_at?->timezone('Asia/Jakarta')->format('d M Y H:i \W\I\B');
    $verifyTls = $selected?->credentials['verify_tls'] ?? true;
    $sapTabs = ['Data Source' => 'database', 'Test Koneksi' => 'shield', 'Sync Periode' => 'sync', 'Riwayat' => 'clock'];
@endphp

<div class="sap-workspace" data-canonical-page="sap" data-page-contract="faros.configuration.v3.1">
    <section class="v3-page-header sap-heading">
        <span class="v3-page-symbol" aria-hidden="true"><x-ui.icon name="database" :size="33"/></span>
        <div class="v3-heading-copy">
            <h1>Koneksi SAP &amp; Sync</h1>
            <x-ui.workspace-heading-info>
                <p>SAP Business One diakses melalui Service Layer secara read-only. Hasil uji koneksi menunjukkan keterbacaan metadata. Bukti transaksi mengikuti snapshot sumber dan periode.</p>
            </x-ui.workspace-heading-info>
        </div>
        <button type="button" class="v3-refresh" data-refresh-preview aria-label="Muat ulang konfigurasi SAP"><x-ui.icon name="sync" :size="18"/></button>
    </section>

    <nav class="control-tabs sap-tabs" aria-label="Koneksi SAP">
        @foreach($definition['tabs'] as $name)
            <a href="{{ route('workspace.show', ['module' => 'sap', 'tab' => $name, 'source_id' => $selected?->id]) }}" data-premium-nav data-sap-tab="{{ $name }}" @if($tab === $name) aria-current="page" @endif>
                <x-ui.icon :name="$sapTabs[$name]" :size="18"/>{{ $name }}
            </a>
        @endforeach
    </nav>

    @include('workspace.pages.sap-source-picker')
    @if(session('status'))<p role="status" class="control-feedback">{{ session('status') }}</p>@endif
    @if(session('control_error'))<p role="alert" class="control-feedback error">{{ session('control_error') }}</p>@endif
    @if($errors->any())
        <div role="alert" class="control-feedback error">
            <strong>Periksa kembali isian.</strong>
            <ul>@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul>
        </div>
    @endif

    <div class="sap-layout">
        <div class="sap-main">
            @switch($tab)
                @case('Sync Periode')
                    @include('workspace.pages.sap-sync-period')
                    @break
                @case('Riwayat')
                    @if($canBrowseStored && $storedFilters)
                        <x-ui.card title="Snapshot tersimpan" icon="database" id="sap-stored">
                            @include('workspace.pages.sap-stored-snapshot')
                        </x-ui.card>
                    @endif
                    @break
                @default
                    @include('workspace.pages.sap-connection')
            @endswitch
            @include('workspace.pages.sap-history')
        </div>
        <aside class="sap-rail" aria-label="Status proses SAP">
            @include('workspace.pages.sap-worker')
        </aside>
    </div>

    @if($canControlProcesses)
        <details class="sap-settings sap-runtime">
            <summary><x-ui.icon name="grid" :size="18"/>Kontrol worker dan scheduler</summary>
            @include('workspace.pages.runtime-processes')
        </details>
    @endif
</div>
@endsection
