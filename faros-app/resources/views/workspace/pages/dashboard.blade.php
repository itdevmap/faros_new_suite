@extends('layouts.dashboard-v3')
@section('title', 'Dashboard Keuangan')
@section('content')
@php
$dashboard=$dashboardPage['metrics'];$input=$dashboardPage['input'];$meta=$dashboardPage['meta'];
$presenter=app(\App\Support\OperationalDashboard::class);
$money=fn($value)=>$presenter->money($value,$input['currency']);
$detailUrl=$meta['details_url'];
$bankCard=$meta['bank_card'];
$bankStatusUrl=!empty($input['company_ids']) && ($dashboard['bank_difference_evidence']['status'] ?? null) !== 'NOT_AUTHORIZED'
    ? route('dashboard', \Illuminate\Support\Arr::only($input, ['company_ids','source_id','environment','currency','period_start','cutoff']) + [
        'bank_difference_status'=>1,'source_revision'=>request()->attributes->get('faros.context')['revision'] ?? '',
    ]) : null;
$workspaceUrl=fn($module)=>route('workspace.show',['module'=>$module,...($detailUrl?['mode'=>'operational','cutoff'=>$input['cutoff'],'currency'=>$input['currency'],'source_id'=>$input['source_id']??null,'environment'=>$input['environment'],'balance_basis'=>in_array($module,['ar','ap'])?'snapshot':null]:[])]);
@endphp
<div data-canonical-page="dashboard" data-page-contract="faros.dashboard.v3.1" data-live-dashboard data-management-reports>
<section class="v3-page-header" data-geometry="header">
    <span class="dashboard-dot" aria-hidden="true"></span>
    <div class="v3-heading-copy"><h1>Dashboard Keuangan <span>FAROS</span></h1><x-ui.workspace-heading-info><p>Ringkasan bank, piutang, utang, dan tindak lanjut rekonsiliasi.</p><span class="v3-simulation-label">{{ $meta['label'] }} <span>· {{ $meta['provenance'] }}</span></span></x-ui.workspace-heading-info></div>
    <button type="button" class="v3-refresh dashboard-refresh" data-refresh-preview aria-label="Muat ulang data FAROS">Muat ulang</button>
</section>
@include('workspace.pages.dashboard-display-status')
@if($error || session('report_error'))<p role="alert" class="live-feedback">{{ $error ?? session('report_error') }}</p>@endif
@if($errors->any())<div role="alert" class="live-feedback live-feedback-error" id="dashboard-filter-errors">@foreach($errors->all() as $message)<p>{{ $message }}</p>@endforeach</div>@endif
@if(session('status'))<p role="status" class="live-feedback">{{ session('status') }}</p>@endif
<section class="v3-kpis" aria-label="KPI keuangan" data-geometry="kpis" data-operational-kpis>
    <a href="{{ $bankCard['detail_url'] }}" data-premium-nav aria-label="Rincian Bank Difference" data-bank-difference-kpi
        @if($bankStatusUrl) data-bank-difference-url="{{ $bankStatusUrl }}" data-bank-difference-pending="{{ (int) $bankCard['pending'] }}" @endif>
        <x-ui.kpi-card title="Bank Difference" :value="$bankCard['value']" :note="$bankCard['note']" :badge="$bankCard['badge']" :dot="true" :amount="true" aria-live="polite"/>
    </a>
    <a href="{{ $workspaceUrl('ar') }}" data-premium-nav aria-label="Rincian Piutang Outstanding"><x-ui.kpi-card title="Piutang Outstanding" :value="$money($dashboard['ar'])" :dot="true" tone="amber" :note="$meta['ar_note']" :badge="$meta['badge']"/></a>
    <a href="{{ $workspaceUrl('ap') }}" data-premium-nav aria-label="Rincian Utang Outstanding"><x-ui.kpi-card title="Utang Outstanding" :value="$money($dashboard['ap'])" :dot="true" tone="amber" :note="$meta['ap_note']" :badge="$meta['badge']"/></a>
</section>
@include('workspace.pages.dashboard-document-portfolio',['portfolios'=>$dashboard['document_portfolio']??[],'portfolioInput'=>$input,'portfolioDots'=>true])
<div class="dashboard-overview-grid" data-geometry="overview">
    <x-ui.card title="Progres Rekonsiliasi" :dot="true" class="v3-reconciliation" data-geometry="progress">
        <div class="v3-progress-rows">
            @foreach($dashboard['progress'] as $progress)
                <a class="v3-progress-row" href="{{ $workspaceUrl($progress['module']) }}" data-premium-nav data-progress-module="{{ $progress['module'] }}">
                    @if($progress['total'])
                        <x-ui.progress-ring :done="$progress['done']" :total="$progress['total']" :label="$progress['label']"/>
                    @else
                        <div class="v3-ring" style="--v3-progress:0%" role="img" aria-label="{{ $progress['label'] }} · {{ $progress['total'] === 0 ? '0 invoice' : 'bukti belum tersedia' }}"><b>—</b></div>
                    @endif
                    <span class="v3-progress-copy">
                        <strong>Rekonsiliasi {{ $progress['label'] }}</strong>
                        <span>{{ $progress['total'] === null ? 'Belum tersedia' : $progress['done'].' / '.$progress['total'].' '.$progress['unit'] }}</span>
                        @if($progress['closed_check'] ?? 0)
                            <small>{{ $progress['closed_check'] }} perlu dicek</small>
                        @endif
                    </span>
                </a>
            @endforeach
        </div>
        <p class="v3-progress-note">{{ $meta['progress_note'] }}</p>
    </x-ui.card>
    <x-ui.card title="Alert & Tindak Lanjut" :dot="true" class="v3-alerts" data-geometry="alerts">
        <x-slot:action><a class="v3-text-button" href="{{ $meta['alerts_url'] }}" data-premium-nav>Lihat Semua ({{ $dashboard['alert_count'] }})</a></x-slot:action>
        <ul class="v3-alert-list">@forelse($dashboard['alerts'] as $alert)<li><x-ui.status-badge tone="amber">Perlu bukti</x-ui.status-badge><a href="{{ $workspaceUrl(in_array($alert['module'],['bank','ar','ap'])?$alert['module']:'working-capital') }}" data-premium-nav><strong>{{ $alert['display_reason']??$alert['reason'] }}</strong><span>{{ strtoupper($alert['module']) }} · perusahaan #{{ $alert['company_id'] }}</span></a></li>@empty<li><x-ui.status-badge tone="amber">Informasi</x-ui.status-badge><div><strong>{{ $analysis ? 'Tidak ada temuan dalam scope terpilih' : 'Bukti belum tersedia' }}</strong></div></li>@endforelse</ul>
    </x-ui.card>
    <x-ui.card title="Aktivitas Terbaru" :dot="true" class="v3-activity" data-geometry="activity">
        <x-slot:action><a class="v3-text-button" href="{{ $meta['activity_url'] ?? route('workspace.show',['module'=>'statements','tab'=>'Riwayat']) }}" data-premium-nav>Lihat Semua</a></x-slot:action>
        <ol class="v3-activity-list">@forelse($dashboard['activity'] as $activity)<li><div><strong>{{ $activity['title'] }}</strong><p>{{ $activity['detail'] }}</p><time>{{ $activity['time'] }} WIB</time></div></li>@empty<li><div><strong>Belum ada aktivitas review</strong></div></li>@endforelse</ol>
    </x-ui.card>
</div>
<details class="live-dashboard-details" id="dashboard-period-details"><summary>Filter periode &amp; laporan rinci</summary><p>Periode {{ $input['period_start'] }} — {{ $input['cutoff'] }} · {{ $input['currency'] }}</p>
<form method="get" action="{{ route('dashboard') }}" class="v3-dashboard-period-form" data-dashboard-period-filter>
<fieldset @disabled(!$detailUrl)><legend class="visually-hidden">Periode Dashboard operasional</legend>
<input type="hidden" name="mode" value="operational">
@foreach(($input['company_ids']??[]) as $companyId)<input type="hidden" name="company_ids[]" value="{{ $companyId }}">@endforeach
@foreach(['environment','currency','sla_hours','ar_control','ap_control'] as $field)@if(isset($input[$field]))<input type="hidden" name="{{ $field }}" value="{{ $input[$field] }}">@endif @endforeach
<label>Dari tanggal<input type="date" name="period_start" value="{{ $input['period_start'] }}" required></label>
<label>Cut-off<input type="date" name="cutoff" value="{{ $input['cutoff'] }}" max="{{ now('Asia/Jakarta')->toDateString() }}" required></label>
<button type="submit" class="v3-period-submit">Terapkan Periode</button></fieldset></form>
@if($detailUrl)<a href="{{ $detailUrl }}" data-premium-nav>Buka filter, laporan rinci, simpan snapshot, dan riwayat</a>@else<p>Periode ilustrasi terkunci. Pilih sumber operasional untuk menghitung data sesuai hak akses.</p>@endif
</details>
</div>
@endsection
