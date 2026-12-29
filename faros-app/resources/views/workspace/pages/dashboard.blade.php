@extends('layouts.dashboard-v3')
@section('title', 'Dashboard Keuangan FAROS')
@section('content')
@php
    $input = $dashboardPage['input'];
    $bankMatchCompanies = app(\App\Services\AccessControl::class)->companyIds(auth()->user(), 'bank.match.view');
    $movements = $dashboardPage['metrics']['bank_movements'];
    $dashboardDeferred = $dashboardDeferred ?? false;
    $money = fn ($value, $currency) => app(\App\Support\OperationalDashboard::class)->money($value, $currency);
    $totals = $movements['totals'] ?? [];
    $placeholder = !$totals;
    if ($placeholder) $totals = [['currency' => $input['currency'] ?? 'IDR', 'in' => null, 'out' => null, 'net' => null, 'count' => null, 'accounts' => 0, 'available' => 0, 'complete' => 0]];
    $detailUrl = fn ($account) => route('workspace.show', ['module' => 'bank', 'tab' => 'Matching', 'account_id' => $account['id'],
        'period_start' => $input['period_start'], 'period_end' => $input['cutoff'], 'source_id' => $input['source_id'] ?? null, 'environment' => $input['environment']]);
@endphp
<div data-canonical-page="dashboard" data-bank-dashboard data-live-dashboard data-page-contract="faros.dashboard.bank-movements.v1"
    data-dashboard-source-revision="{{ request()->attributes->get('faros.context')['revision'] ?? '' }}"
    @if($dashboardDeferred) data-dashboard-deferred data-dashboard-load-url="{{ $dashboardLoadUrl }}" aria-busy="true" @endif>
    <section class="v3-page-header" data-geometry="header">
        <div class="v3-heading-copy"><h1><x-ui.icon name="chart"/> Dashboard Keuangan FAROS</h1><x-ui.workspace-heading-info><p>Uang masuk dan keluar dari dokumen bank yang disetujui, temuan yang memerlukan tindakan dan aktivitas pemeriksaan pada sumber terpilih.</p></x-ui.workspace-heading-info></div>
        <button type="button" class="v3-refresh dashboard-refresh" data-refresh-preview aria-label="Muat ulang Dashboard Bank">Muat ulang</button>
    </section>
    @if($dashboardDeferred)
        <div class="live-feedback" role="status" data-dashboard-hydration-status><span data-dashboard-hydration-message>Memuat mutasi bank...</span> <button type="button" class="v3-text-button" data-dashboard-hydration-retry hidden>Coba lagi</button></div>
        <noscript><p><a href="{{ $dashboardLoadUrl }}">Tampilkan data Dashboard</a></p></noscript>
    @endif
    @if($error ?? null)<p role="alert" class="live-feedback live-feedback-error" data-page-notice>{{ $error }}</p>@endif
    @if($errors->any())<div role="alert" class="live-feedback live-feedback-error" data-page-notice>@foreach($errors->all() as $message)<p>{{ $message }}</p>@endforeach</div>@endif
    @if(session('status'))<p role="status" class="live-feedback" data-page-notice>{{ session('status') }}</p>@endif
    @foreach($totals as $total)
        @php
            $partial = $total['complete'] < $total['accounts'];
            $note = $dashboardDeferred ? 'Menunggu data bank.' : (($placeholder || !$total['available']) ? 'Belum ada dokumen bank untuk filter ini.' : $total['available'].' / '.$total['accounts'].' rekening tersedia / '.$total['count'].' mutasi');
            $badge = $dashboardDeferred ? 'Memuat' : (($placeholder || !$total['available']) ? 'Belum tersedia' : ($partial ? 'Sebagian data' : $total['currency']));
        @endphp
        <section class="bank-dashboard-total" aria-label="Total seluruh bank {{ $total['currency'] }}">
            <div class="bank-dashboard-section-label"><h2>Total seluruh bank - {{ $total['currency'] }}</h2>@if(!$dashboardDeferred && !$placeholder && $partial && $total['available'])<span>Subtotal dokumen yang tersedia</span>@endif</div>
            <div class="v3-kpis" data-operational-kpis>
                <x-ui.kpi-card title="Uang Masuk" :value="$dashboardDeferred ? 'Memuat...' : $money($total['in'], $total['currency'])" :note="$note" :badge="$badge" :amount="true"/>
                <x-ui.kpi-card title="Uang Keluar" :value="$dashboardDeferred ? 'Memuat...' : $money($total['out'], $total['currency'])" :note="$note" :badge="$badge" tone="amber" :amount="true"/>
                <x-ui.kpi-card title="Selisih Masuk - Keluar" :value="$dashboardDeferred ? 'Memuat...' : $money($total['net'], $total['currency'])" note="Uang masuk dikurangi uang keluar pada periode terpilih." :badge="$badge" :amount="true"/>
            </div>
        </section>
    @endforeach
    <x-ui.card title="Ringkasan per Bank" icon="bank" data-bank-movement-summary>
        <div class="bank-dashboard-scroll" tabindex="0" role="region" aria-label="Uang masuk dan keluar per bank">
            <table class="bank-dashboard-table">
                <thead><tr><th scope="col">Bank</th><th scope="col">Mata Uang</th><th scope="col">Rekening</th><th scope="col">Mutasi</th><th scope="col" class="bank-dashboard-number">Uang Masuk</th><th scope="col" class="bank-dashboard-number">Uang Keluar</th><th scope="col" class="bank-dashboard-number">Selisih</th></tr></thead>
                <tbody>@forelse($movements['banks'] ?? [] as $bank)
                    <tr><th scope="row">{{ $bank['bank'] }}</th><td>{{ $bank['currency'] }}</td><td>{{ $bank['available'] }} / {{ $bank['accounts'] }}<small>{{ !$bank['available'] ? 'Belum tersedia' : ($bank['complete'] === $bank['accounts'] ? 'Lengkap' : 'Sebagian data') }}</small></td><td>{{ $bank['in'] === null ? '-' : $bank['count'] }}</td><td class="bank-dashboard-number">{{ $money($bank['in'], $bank['currency']) }}</td><td class="bank-dashboard-number">{{ $money($bank['out'], $bank['currency']) }}</td><td class="bank-dashboard-number">{{ $money($bank['net'], $bank['currency']) }}</td></tr>
                @empty<tr><td colspan="7" class="bank-dashboard-empty">{{ $dashboardDeferred ? 'Memuat ringkasan bank...' : 'Belum ada rekening bank yang dapat ditampilkan pada filter ini.' }}</td></tr>@endforelse</tbody>
            </table>
        </div>
    </x-ui.card>
    @include('workspace.pages.dashboard-activity')
    <x-ui.card title="Rincian Rekening" icon="database" data-bank-movement-accounts>
        <div class="bank-dashboard-scroll" tabindex="0" role="region" aria-label="Mutasi per rekening bank">
            <table class="bank-dashboard-table">
                <thead><tr><th scope="col">Rekening</th><th scope="col">Perusahaan</th><th scope="col">Mutasi</th><th scope="col" class="bank-dashboard-number">Uang Masuk</th><th scope="col" class="bank-dashboard-number">Uang Keluar</th><th scope="col" class="bank-dashboard-number">Selisih</th><th scope="col">Cakupan Dokumen</th></tr></thead>
                <tbody>@forelse($movements['accounts'] ?? [] as $account)
                    <tr><th scope="row">@if(in_array($account['company_id'], $bankMatchCompanies, true))<a href="{{ $detailUrl($account) }}" data-premium-nav>{{ $account['bank'] }} - xxxx{{ $account['last_four'] }}</a>@else<span>{{ $account['bank'] }} - xxxx{{ $account['last_four'] }}</span>@endif<small>{{ $account['currency'] }}</small></th><td>{{ $account['company'] }}</td><td>{{ $account['count'] ?? '-' }}</td><td class="bank-dashboard-number">{{ $money($account['in'], $account['currency']) }}</td><td class="bank-dashboard-number">{{ $money($account['out'], $account['currency']) }}</td><td class="bank-dashboard-number">{{ $money($account['net'], $account['currency']) }}</td><td><span>{{ ['COMPLETE' => 'Lengkap', 'PARTIAL' => 'Sebagian', 'MISSING' => 'Belum tersedia', 'UNVERIFIED' => 'Perlu diperiksa'][$account['status']] }}</span><small>{{ $account['note'] }}</small></td></tr>
                @empty<tr><td colspan="7" class="bank-dashboard-empty">{{ $dashboardDeferred ? 'Memuat rekening...' : 'Rekening mengikuti perusahaan, sumber, dan izin akses Anda.' }}</td></tr>@endforelse</tbody>
            </table>
        </div>
    </x-ui.card>
    <p class="bank-dashboard-note">Transfer antar rekening tetap tercatat pada uang masuk dan keluar masing-masing rekening. Total dipisahkan per mata uang.</p>
</div>
@endsection
