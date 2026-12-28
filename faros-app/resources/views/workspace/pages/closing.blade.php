@extends('layouts.dashboard-v3')
@section('title', 'Closing')
@section('content')
@php
    $page = $closing ? app(\App\Support\MonthlyClosingPage::class)->present($closing) : null;
    $dateLabel = fn ($date) => \Carbon\CarbonImmutable::parse($date)->locale('id')->translatedFormat('j M Y');
    $fmt = app(\App\Support\MonthlyClosingPage::class)->money(...);
    $companyNames = $companies->pluck('company_code', 'id');
    $selection = \App\Support\ManagementPage::query($input, 'Closing Readiness');
    $liveUrl = route('workspace.show', ['module' => 'closing'] + $selection);
    $canDownload = $closing && ($report ? $canExport : !empty($closing['can_export']));
    $exportUrl = fn ($format, $section = 'all') => $report
        ? route('management.export', ['report' => $report, 'format' => $format, 'section' => $section])
        : route('management.closing.export', ($closing['parameters'] ?? $input) + ['format' => $format, 'section' => $section, 'fingerprint' => $closing['fingerprint'] ?? '']);
@endphp
<div class="closing-workspace" data-monthly-closing-page data-canonical-page="closing" data-page-contract="faros.closing.v3.1">
    <section class="v3-page-header ops-heading">
        <span class="v3-page-symbol" aria-hidden="true"><x-ui.icon name="check-circle" :size="28"/></span>
        <h1>Closing</h1>
        <x-ui.workspace-heading-info>Pemeriksaan penutupan bulanan per BU dan mata uang. Saldo invoice Open yang diketahui boleh dibawa ke bulan berikutnya. Matching dan approval kas diperiksa terpisah. Catatan ini berlaku internal FAROS.</x-ui.workspace-heading-info>
        <div class="closing-page-actions">
            @if($canDownload)
                <a class="control-button" href="{{ $exportUrl('print') }}" target="_blank" rel="noopener" aria-label="Lihat laporan closing" title="Lihat laporan closing"><x-ui.icon name="statement" :size="16"/><span class="closing-action-label">Lihat Laporan</span></a>
                <details class="closing-export-menu">
                    <summary class="control-button control-primary" aria-label="Unduh laporan closing" title="Unduh laporan closing"><x-ui.icon name="download" :size="16"/><span class="closing-action-label">Unduh Laporan</span><span aria-hidden="true">⌄</span></summary>
                    <div class="closing-export-options">
                        <a href="{{ $exportUrl('pdf') }}">PDF · laporan siap dibagikan</a>
                        <a href="{{ $exportUrl('xlsx') }}">Excel · rincian per lembar</a>
                        <a href="{{ $exportUrl('csv') }}">CSV · seluruh data</a>
                    </div>
                </details>
            @endif
            @if($report)<a class="control-button" href="{{ $liveUrl }}" data-premium-nav>Periksa Data Terkini</a>@endif
        </div>
    </section>
    @if(session('status'))<p class="control-feedback" role="status">{{ session('status') }}</p>@endif
    @if($error || session('report_error'))<p class="control-feedback control-error" role="alert">{{ $error ?? session('report_error') }}</p>@endif
    @if($errors->any())<div class="control-feedback control-error" role="alert">@foreach($errors->all() as $message)<p>{{ $message }}</p>@endforeach</div>@endif
    @if(!$report)
        <form method="get" action="{{ route('workspace.show', ['module' => 'closing']) }}" class="v3-card closing-filter" data-pending-form data-closing-filter>
            <input type="hidden" name="tab" value="Closing Readiness"><input type="hidden" name="environment" value="{{ $input['environment'] }}"><input type="hidden" name="sla_hours" value="{{ $input['sla_hours'] }}">
            <label>Perusahaan / BU<select name="company_ids[]" required>
                @foreach($companies as $company)<option value="{{ $company->id }}" @selected($company->id === (int) ($input['company_ids'][0] ?? 0))>{{ $company->company_code }}</option>@endforeach
            </select></label>
            <label class="closing-currency">Mata uang<input name="currency" value="{{ $input['currency'] }}" pattern="[A-Z]{3}" maxlength="3" required></label>
            <label>Dari<input type="date" name="period_start" value="{{ $input['period_start'] }}" required></label>
            <label>Sampai<input type="date" name="cutoff" value="{{ $input['cutoff'] }}" max="{{ now('Asia/Jakarta')->toDateString() }}" required></label>
            <button type="submit" class="control-button control-primary" data-pending-label="Memeriksa...">Periksa Closing</button>
            <span class="closing-filter-scope">{{ $input['environment'] }} · seluruh sumber BU</span>
        </form>
    @elseif($page)
        <div class="closing-snapshot-bar"><x-ui.icon name="shield" :size="18"/><span>Catatan tersimpan · {{ $page['reference'] }} · {{ $page['company'] }} · {{ $page['month'] }}</span><span>{{ $page['scope'] }}</span></div>
    @endif
    @if($closing)
        @include('workspace.pages.monthly-closing')
    @else
        <x-ui.card title="Pemeriksaan belum tersedia" icon="clipboard"><p class="closing-empty">Pilih satu BU dan periode pada filter, lalu tekan Periksa Closing. Hasil akan menampilkan kelengkapan rekening bank serta bukti piutang dan utang pada akhir bulan.</p></x-ui.card>
    @endif
</div>
@endsection
