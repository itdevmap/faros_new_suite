@extends('layouts.dashboard-v3')
@section('title', 'Dashboard Keuangan')
@section('content')
@php
$dashboard=$dashboardPage['metrics'];$input=$dashboardPage['input'];$meta=$dashboardPage['meta'];
$presenter=app(\App\Support\OperationalDashboard::class);
$money=fn($value)=>$presenter->money($value,$input['currency']);
$first=$dashboard['weeks'][0]??null;
$detailUrl=$meta['details_url'];
$workspaceUrl=fn($module)=>route('workspace.show',['module'=>$module,...($detailUrl?['mode'=>'operational','cutoff'=>$input['cutoff'],'currency'=>$input['currency'],'source_id'=>$input['source_id']??null,'environment'=>$input['environment'],'balance_basis'=>in_array($module,['ar','ap'])?'snapshot':null]:[])]);
@endphp
<div data-canonical-page="dashboard" data-page-contract="faros.dashboard.v3.1" data-live-dashboard data-management-reports>
<section class="v3-page-header" data-geometry="header">
    <button type="button" class="v3-page-symbol" data-v3-sidebar-toggle aria-controls="v3-primary-nav" aria-expanded="true" aria-label="Ciutkan navigasi"><x-ui.icon name="chart" :size="36"/></button>
    <div><h1>Dashboard Keuangan <span>FAROS</span></h1><p>Ringkasan Bank, AR, AP, Working Capital, dan status tutup buku.</p><span class="v3-simulation-label">{{ $meta['label'] }} <span>· {{ $meta['provenance'] }}</span></span></div>
    <img class="v3-skyline" src="{{ asset('images/v3-skyline.svg') }}" alt="" aria-hidden="true">
    <button type="button" class="v3-refresh" data-refresh-preview aria-label="Muat ulang data FAROS" title="Muat ulang; bukan sinkronisasi SAP"><x-ui.icon name="sync" :size="18"/></button>
</section>
@include('workspace.pages.dashboard-display-status')
@if($error || session('report_error'))<p role="alert" class="live-feedback">{{ $error ?? session('report_error') }}</p>@endif
@if($errors->any())<div role="alert" class="live-feedback live-feedback-error" id="dashboard-filter-errors">@foreach($errors->all() as $message)<p>{{ $message }}</p>@endforeach</div>@endif
@if(session('status'))<p role="status" class="live-feedback">{{ session('status') }}</p>@endif
<section class="v3-kpis" aria-label="KPI keuangan" data-geometry="kpis" data-operational-kpis>
    <a href="{{ $dashboard['bank_difference_evidence']['detail_url'] ?? $workspaceUrl('bank') }}" data-premium-nav aria-label="Rincian Bank Difference" data-bank-difference-kpi><x-ui.kpi-card title="Bank Difference" :value="$money($dashboard['bank_difference'])" icon="bank" :note="$meta['bank_note']" :badge="($dashboard['bank_difference_evidence']['partial'] ?? false) ? 'Parsial' : $meta['badge']"/></a>
    <a href="{{ $workspaceUrl('ar') }}" data-premium-nav aria-label="Rincian Piutang Outstanding"><x-ui.kpi-card title="Piutang Outstanding" :value="$money($dashboard['ar'])" icon="users" tone="amber" :note="$meta['ar_note']" :badge="$meta['badge']"/></a>
    <a href="{{ $workspaceUrl('ap') }}" data-premium-nav aria-label="Rincian Utang Outstanding"><x-ui.kpi-card title="Utang Outstanding" :value="$money($dashboard['ap'])" icon="coins" tone="amber" :note="$meta['ap_note']" :badge="$meta['badge']"/></a>
    <a href="{{ $workspaceUrl('working-capital') }}" data-premium-nav aria-label="Rincian Projected Cash"><x-ui.kpi-card title="Projected Cash" :value="$money($dashboard['projected'])" icon="trend" :note="$dashboard['projected']===null ? 'Forecast memerlukan bukti cut-off dan rencana kas/budget disetujui' : 'Forecast mingguan; funding draft dikecualikan'" badge="Proyeksi"/></a>
</section>
@include('workspace.pages.dashboard-document-portfolio',['portfolios'=>$dashboard['document_portfolio']??[],'portfolioInput'=>$input])
<div class="v3-middle-grid" data-geometry="middle">
    <x-ui.card title="Tren Arus Kas (Cash Flow)" icon="trend" class="v3-cash-card" data-geometry="chart">
        <x-slot:action><div class="v3-chart-controls"><div class="v3-segmented" aria-label="Tampilan grafik"><button type="button" data-live-chart-mode="cash" aria-pressed="true">Aktual &amp; Proyeksi</button><button type="button" data-live-chart-mode="ar" aria-pressed="false">Arus Kas Masuk</button><button type="button" data-live-chart-mode="ap" aria-pressed="false">Arus Kas Keluar</button></div><label class="visually-hidden" for="live-chart-window">Rentang minggu pada grafik</label><select id="live-chart-window" data-live-chart-window><option value="5">5 Minggu</option><option value="3">3 Minggu Awal</option></select></div></x-slot:action>
        <div class="v3-chart-body"><div class="v3-chart-column"><div class="v3-chart" data-live-chart><svg viewBox="0 0 680 218" role="img" aria-label="Arus kas sesuai bukti dalam scope"><g data-live-chart-content></g></svg></div><div class="v3-chart-legend"><span><i></i><span data-live-actual-label>Saldo Kas Actual</span></span><span><i class="forecast"></i><span data-live-plan-label>Proyeksi Saldo Kas</span></span></div></div><aside class="v3-cash-summary"><div><x-ui.icon name="coins" :size="26"/><section><span>Saldo Kas Actual · {{ $input['cutoff'] }}</span><strong>{{ $money($dashboard['cash_balance']) }}</strong><small>{{ $meta['cash_note'] }}</small></section></div><div><x-ui.icon name="calendar" :size="25"/><section><span>Rata-rata Arus Kas Bersih / Minggu</span><strong>{{ $money($meta['average']) }}</strong><small>{{ $meta['average_note'] }}</small></section></div></aside></div>
        <div class="v3-chart-foot"><span>{{ $dashboard['cash_status'] }}</span><button type="button" class="v3-text-button" data-live-toggle="live-chart-data" aria-controls="live-chart-data" aria-expanded="false">Lihat angka</button></div>
        <div id="live-chart-data" class="v3-expanded-data" hidden><div class="premium-table-scroll"><table><caption>Data operasional · nilai tanpa bukti tetap belum tersedia</caption><thead><tr><th>Minggu</th><th>Forecast akhir</th><th>Actual AR</th><th>Actual AP</th></tr></thead><tbody>@forelse($dashboard['weeks'] as $week)<tr><td>{{ $week['label'] }}</td><td>{{ $money($week['forecast']) }}</td><td>{{ $money($week['actual_ar']) }}</td><td>{{ $money($week['actual_ap']) }}</td></tr>@empty<tr><td colspan="4">Belum tersedia; periksa hak akses dan bukti Working Capital.</td></tr>@endforelse</tbody></table></div></div>
    </x-ui.card>
    <x-ui.card title="Progress Rekonsiliasi" icon="target" class="v3-reconciliation" data-geometry="progress">
        <x-slot:action><a class="v3-text-button" href="{{ $workspaceUrl('bank') }}" data-premium-nav>Lihat Detail <x-ui.icon name="arrow" :size="15"/></a></x-slot:action>
        <div class="v3-progress-rows">@foreach($dashboard['progress'] as $progress)<a class="v3-progress-row" href="{{ $workspaceUrl($progress['module']) }}" data-premium-nav><span class="v3-progress-symbol"><x-ui.icon :name="$progress['icon']" :size="28"/></span>@if($progress['total'])<x-ui.progress-ring :done="$progress['done']" :total="$progress['total']" :label="$progress['label']"/>@else<div class="v3-ring" style="--v3-progress:0%" role="img" aria-label="{{ $progress['label'] }}: bukti belum tersedia"><b>—</b></div>@endif<span class="v3-progress-copy"><strong>Rekonsiliasi {{ $progress['label'] }}</strong><span>{{ $progress['total'] ? $progress['done'].' / '.$progress['total'].' '.$progress['unit'] : 'Belum tersedia' }}</span></span><x-ui.status-badge tone="green">{{ $meta['badge'] }}</x-ui.status-badge></a>@endforeach</div>
        <p class="v3-progress-note">{{ $meta['progress_note'] }}</p>
    </x-ui.card>
</div>
<div class="v3-bottom-grid" data-geometry="bottom">
    <div class="v3-planning-stack">
        <x-ui.card title="Weekly Budget" icon="calendar" class="v3-budget" data-geometry="budget">
            <x-slot:action><a class="v3-text-button" href="{{ $workspaceUrl('working-capital') }}" data-premium-nav>Lihat Rinci <x-ui.icon name="arrow" :size="15"/></a></x-slot:action>
            <div class="v3-budget-stats"><div><span>Budget Mingguan</span><strong data-live-budget>{{ $money($first['budget']??null) }}</strong></div><div><span>Realisasi</span><strong data-live-spent>{{ $money($first['spent']??null) }}</strong></div><div><span>Serapan</span><strong data-live-absorption>{{ isset($first['absorption']) ? $first['absorption'].'%' : '—' }}</strong></div></div>
            <div class="v3-budget-progress" data-live-budget-progress role="progressbar" aria-label="Serapan total budget AR dan AP" aria-valuemin="0" aria-valuemax="100" @if(!isset($first['absorption'])) hidden @else aria-valuenow="{{ min(100,(float)$first['absorption']) }}" @endif><span></span></div>
            <div class="v3-budget-footer"><span><x-ui.icon name="chart" :size="17"/><b data-live-remaining>Sisa Budget: {{ $money($first['remaining']??null) }}</b></span><label class="visually-hidden" for="live-budget-week">Pilih minggu budget</label><select id="live-budget-week" data-live-budget-week @disabled(!$dashboard['weeks'])>@forelse($dashboard['weeks'] as $index=>$week)<option value="{{ $index }}">{{ $week['label'] }}</option>@empty<option>Belum ada</option>@endforelse</select></div>
        </x-ui.card>
        <x-ui.card title="Closing Readiness" icon="clipboard" class="v3-closing" data-geometry="closing">
            <x-slot:action><x-ui.status-badge>{{ $dashboard['companies'] ? $dashboard['ready'].' / '.$dashboard['companies'].' scope siap' : 'Belum diverifikasi' }}</x-ui.status-badge></x-slot:action>
            <span class="visually-hidden">Kesiapan Tutup Buku</span><div class="v3-closing-progress" aria-label="Kesiapan dalam scope bukan otorisasi closing"><span></span></div>
            <ul class="v3-closing-checklist">@foreach(['Rekonsiliasi Bank selesai & bukti valid','Rekonsiliasi AR selesai & bukti valid','Rekonsiliasi AP selesai & bukti valid','Review selisih & adjustment','Finalisasi jurnal penyesuaian di SAP','Otorisasi tutup buku'] as $item)<li><input type="checkbox" disabled aria-label="{{ $item }} belum diverifikasi independen"><span>{{ $item }}</span></li>@endforeach</ul><p class="v3-closing-note">Readiness dalam scope tidak menggantikan otorisasi atau verifikasi independen.</p>
            <svg class="v3-closing-art" viewBox="0 0 145 120" aria-hidden="true"><rect x="33" y="23" width="69" height="88" rx="9" fill="#effbf4" stroke="#9cd9b9" stroke-width="4"/><path d="M52 17h32v15H52z M46 49h43M46 62h43M46 75h30" fill="none" stroke="#a6dfbd" stroke-width="5"/></svg>
        </x-ui.card>
    </div>
    <x-ui.card title="Alert & Tindak Lanjut" icon="bell" class="v3-alerts" data-geometry="alerts">
        <x-slot:action><a class="v3-text-button" href="{{ $meta['alerts_url'] }}" data-premium-nav>Lihat Semua ({{ $dashboard['alert_count'] }})</a></x-slot:action>
        <ul class="v3-alert-list">@forelse($dashboard['alerts'] as $alert)<li><x-ui.status-badge tone="amber">Perlu bukti</x-ui.status-badge><a href="{{ $workspaceUrl(in_array($alert['module'],['bank','ar','ap'])?$alert['module']:'working-capital') }}" data-premium-nav><strong>{{ $alert['display_reason']??$alert['reason'] }}</strong><span>{{ strtoupper($alert['module']) }} · perusahaan #{{ $alert['company_id'] }}</span></a><x-ui.icon name="chevron" :size="16"/></li>@empty<li><x-ui.status-badge tone="amber">Informasi</x-ui.status-badge><div><strong>{{ $analysis ? 'Tidak ada temuan dalam scope terpilih' : 'Bukti belum tersedia' }}</strong><span>Daftar kosong bukan bukti bahwa seluruh perusahaan sudah siap closing.</span></div></li>@endforelse</ul>
    </x-ui.card>
    <x-ui.card title="Recent Activity" icon="clock" class="v3-activity" data-geometry="activity">
        <x-slot:action><a class="v3-text-button" href="{{ $meta['activity_url'] ?? route('workspace.show',['module'=>'statements','tab'=>'Riwayat']) }}" data-premium-nav>Lihat Semua <x-ui.icon name="arrow" :size="15"/></a></x-slot:action>
        <span class="visually-hidden">Aktivitas Terbaru</span><ol class="v3-activity-list">@forelse($dashboard['activity'] as $activity)<li><span class="v3-activity-symbol"><x-ui.icon name="check" :size="25"/></span><div><strong>{{ $activity['title'] }}</strong><p>{{ $activity['detail'] }}</p><time>{{ $activity['time'] }} WIB</time></div></li>@empty<li><span class="v3-activity-symbol"><x-ui.icon name="clock" :size="25"/></span><div><strong>Belum ada aktivitas review dalam scope</strong><p>Aktivitas ditampilkan dari jejak workflow yang sudah diperiksa integritasnya.</p></div></li>@endforelse</ol><p class="v3-activity-note">{{ $meta['activity_note'] }}</p>
    </x-ui.card>
</div>
<details class="live-dashboard-details" id="dashboard-period-details"><summary>Filter periode &amp; laporan rinci</summary><p>Periode {{ $input['period_start'] }} — {{ $input['cutoff'] }} · {{ $input['currency'] }}. Perusahaan dan sumber mengikuti pilihan global di atas.</p>
<form method="get" action="{{ route('dashboard') }}" class="v3-dashboard-period-form" data-dashboard-period-filter>
<fieldset @disabled(!$detailUrl)><legend class="visually-hidden">Periode Dashboard operasional</legend>
<input type="hidden" name="mode" value="operational">
<input type="hidden" name="monitoring" value="0">
@foreach(($input['company_ids']??[]) as $companyId)<input type="hidden" name="company_ids[]" value="{{ $companyId }}">@endforeach
@foreach(['environment','currency','sla_hours','ar_control','ap_control'] as $field)@if(isset($input[$field]))<input type="hidden" name="{{ $field }}" value="{{ $input[$field] }}">@endif @endforeach
<label>Dari tanggal<input type="date" name="period_start" value="{{ $input['period_start'] }}" required></label>
<label>Cut-off<input type="date" name="cutoff" value="{{ $input['cutoff'] }}" max="{{ now('Asia/Jakarta')->toDateString() }}" required></label>
<button type="submit" class="v3-period-submit">Terapkan Periode</button></fieldset></form>
@if($detailUrl)<a href="{{ $detailUrl }}" data-premium-nav>Buka filter, laporan rinci, simpan snapshot, dan riwayat</a>@else<p>Periode ilustrasi terkunci. Pilih sumber operasional untuk menghitung data sesuai hak akses.</p>@endif
</details>
<script type="application/json" id="live-dashboard-data">{!! json_encode(['weeks'=>$dashboard['weeks'],'currency'=>$input['currency']],JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_HEX_QUOT) !!}</script>
</div>
@endsection
