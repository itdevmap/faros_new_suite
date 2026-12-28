@extends('layouts.dashboard-v3')

@section('title', 'Rekonsiliasi Bank')

@section('content')
<link rel="stylesheet" href="{{ asset('css/bank-workspace.css') }}?v={{ filemtime(public_path('css/bank-workspace.css')) }}">
@php
    $contextPeriodEnd = $end ?? $cutoff ?? null;
    $contextPeriodStart = $start ?? request()->query('period_start') ?? ($snapshot ?? null)?->period_start;
    $contextSnapshot = ($snapshot ?? null)?->id ?? request()->query('snapshot_id');
    $contextStatement = request()->query('statement_snapshot_id');
    $contextCompany = $f['company_id'] ?? request()->query('company_id');
    $contextBank = $f['bank'] ?? request()->query('bank');
    $bankWorkspaceContext = array_filter([
        'account_id' => ($account ?? null)?->id ?? ($f['account_id'] ?? null),
        'snapshot_id' => is_string($contextSnapshot) && \Illuminate\Support\Str::isUuid($contextSnapshot) ? $contextSnapshot : null,
        'statement_snapshot_id' => is_string($contextStatement) && \Illuminate\Support\Str::isUuid($contextStatement) ? $contextStatement : null,
        'cutoff' => $contextPeriodEnd,
        'period_start' => is_string($contextPeriodStart) ? $contextPeriodStart : null,
        'period_end' => $contextPeriodEnd,
        'company_id' => is_scalar($contextCompany) && ctype_digit((string) $contextCompany) ? $contextCompany : null,
        'bank' => is_string($contextBank) ? $contextBank : null,
        'environment' => $environment ?? config('faros.data_partition'),
    ]);
    $bankTabs = ['Matching' => 'search',
        'Selisih & Issue' => 'alert', 'Bank-to-GL' => 'coins', 'Laporan' => 'report'];
@endphp
<div class="bank-workspace" data-canonical-page="bank" data-page-contract="faros.financial.v3.1" data-bank-workspace
    data-bank-source-revision="{{ request()->attributes->get('faros.context')['revision'] ?? '' }}"
    @if($bankDeferred ?? false) data-bank-page-deferred data-bank-load-url="{{ $bankLoadUrl }}" aria-busy="true" @endif>
    <section class="v3-page-header ops-heading">
        <span class="v3-page-symbol" aria-hidden="true"><x-ui.icon name="bank" :size="34"/></span>
        <div class="v3-heading-copy">
            <h1>Rekonsiliasi Bank</h1>
            <x-ui.workspace-heading-info>
                <p>Pencocokan mutasi, monitoring, investigasi, dan laporan berdasarkan bukti FAROS dan SAP.</p>
                <span class="control-data-label">{{ $financialPage['label'] ?? 'Data FAROS' }} ? {{ $environment ?? config('faros.data_partition') }}@if($contextPeriodEnd) ? Cut-off {{ $contextPeriodEnd }}@endif</span>
            </x-ui.workspace-heading-info>
        </div>
        <button type="button" class="v3-refresh" data-refresh-preview aria-label="Muat ulang"><x-ui.icon name="sync" :size="18"/></button>
    </section>

    <nav class="control-tabs ops-tabs bank-workspace-tabs" aria-label="Rekonsiliasi Bank" data-bank-workspace-tabs>
        @foreach($definition['tabs'] as $name)
            @php
                $tabContext = $name === 'Matching' && ($tab === 'Selisih & Issue' || request()->boolean('issue_evidence'))
                    ? (\App\Http\BankMatchingPeriod::previous(request()) ?: array_intersect_key($bankWorkspaceContext, array_flip(['account_id', 'environment'])))
                    : $bankWorkspaceContext;
            @endphp
            <a data-premium-nav href="{{ route('workspace.show', ['module' => 'bank', 'mode' => 'operational', 'tab' => $name] + $tabContext) }}" @if($tab === $name) aria-current="page" @endif>
                <x-ui.icon :name="$bankTabs[$name]" :size="19"/><span>{{ $definition['tab_labels'][$name] ?? $name }}</span>
            </a>
        @endforeach
    </nav>

    <div class="bank-workspace-content" data-bank-tab-content="{{ $tab }}">
        @if(session('status'))<p class="control-feedback" role="status" data-page-notice>{{ session('status') }}</p>@endif
        @if(session('control_error') || ($tab !== 'Bank-to-GL' && !empty($error)))<p class="control-feedback error" role="alert" data-page-notice>{{ session('control_error') ?? $error }}</p>@endif
        @if($errors->any())
            <div class="control-feedback error" role="alert" data-page-notice>
                Belum disimpan.
                <ul>@foreach($errors->all() as $message)<li>{{ $message }}</li>@endforeach</ul>
            </div>
        @endif
        @yield('bank-content')
    </div>
</div>
@endsection
