@extends('layouts.bank-workspace')

@section('bank-content')
@php
    $issueUrl = route('workspace.show', ['module' => 'bank', 'mode' => 'operational', 'tab' => 'Selisih & Issue']
        + array_filter($f) + request()->only('snapshot_id', 'statement_snapshot_id') + ['period_start' => $start, 'period_end' => $end, 'cutoff' => $end]);
@endphp
<section class="bank-monitoring-kpis" aria-label="Ringkasan monitoring rekonsiliasi">
    @foreach([
        ['Rekening Aktif', $metrics['active_accounts'], 'Sesuai sumber dan akses'],
        ['Statement Diterima', $metrics['received_documents'], 'Dokumen dengan bukti tervalidasi'],
        ['Statement Belum Diterima', $metrics['receipt_errors'] ? null : $metrics['accounts_without_documents'], 'Rekening tanpa dokumen tervalidasi'],
        ['Total Transaksi', $metrics['total_transactions'], 'Pada periode terpilih'],
        ['Matched Auto / Manual', $metrics['auto_matched'].' / '.$metrics['manual_matched'], 'Termasuk matched sebelum approval'],
        ['Perlu Tindakan', $metrics['unmatched'] + $metrics['needs_review'] + $metrics['partial_matched'], 'Buka Selisih & Issue'],
    ] as [$label, $value, $note])
        <article class="v2-kpi">
            <a href="{{ $loop->last ? $issueUrl : '#account-monitoring' }}" @if($loop->last) data-premium-nav @endif>
                <small>{{ $label }}</small>
                <strong>{{ $value === null ? 'Belum terverifikasi' : (is_int($value) ? number_format($value, 0, ',', '.') : $value) }}</strong>
                <span>{{ $note }}</span>
            </a>
        </article>
    @endforeach
</section>
<div class="bank-monitoring-period" data-bank-monitoring-period>
    <span>Periode monitoring bank <strong>{{ $start }} — {{ $end }}</strong></span>
    <small>Verifikasi {{ \Carbon\CarbonImmutable::createFromTimestamp($monitoringVerifiedAt)->timezone('Asia/Jakarta')->format('d M Y H:i:s') }} WIB</small>
</div>
@include('workspace.pages.bank-center-filters', ['bankIssues' => false])
@if($metrics['total_transactions'] === 0 && $latestStatement && ($latestStatement->period_start !== $start || $latestStatement->period_end !== $end))
    <p class="control-feedback" role="status">Tidak ada mutasi pada periode ini.
        <a class="control-link" data-premium-nav href="{{ request()->fullUrlWithQuery(['period_start' => $latestStatement->period_start, 'period_end' => $latestStatement->period_end, 'cutoff' => null, 'snapshot_id' => null]) }}">Lihat periode statement {{ $latestStatement->period_start }} — {{ $latestStatement->period_end }}</a>
    </p>
@endif
@if($metrics['unconfigured_accounts'])
    <p class="control-feedback" role="status">Jadwal kewajiban statement belum lengkap untuk {{ $metrics['unconfigured_accounts'] }} rekening.</p>
@endif
@if($metrics['receipt_errors'])
    <p class="control-feedback" role="alert">{{ $metrics['receipt_errors'] }} dokumen memiliki bukti yang belum terverifikasi. <a class="control-link" data-premium-nav href="{{ route('workspace.show', ['module' => 'statements']) }}">Buka Dokumen Bank</a></p>
@endif
<div class="v2-summary">
    <span>Kewajiban <strong>{{ $metrics['expected_statements'] ?? 'Belum diatur' }}</strong></span>
    <span>Terlambat <strong>{{ $metrics['missing_statements'] ?? 'Belum diatur' }}</strong></span>
    <span>Menunggu tenggat <strong>{{ $metrics['pending_statements'] ?? 'Belum diatur' }}</strong></span>
    <span>Invalid <strong>{{ $metrics['invalid_statements'] ?? 'Belum diatur' }}</strong></span>
    <span>Partial <strong>{{ $metrics['partial_matched'] }}</strong></span>
    <span>Menunggu approval <strong>{{ $metrics['pending_approval'] }}</strong></span>
    <span>Finalized <strong>{{ $metrics['finalized'] }}</strong></span>
</div>
<span id="account-monitoring" aria-hidden="true"></span>
<x-ui.card title="Monitoring Rekening" icon="bank">
    <div class="control-scroll">
        <table data-bank-monitoring-table>
            <thead><tr><th>Rekening</th><th>Statement</th><th>Kesiapan SAP</th><th>Total Mutasi</th><th>Matched</th><th>Unmatched</th><th>Progres</th><th>Aksi</th></tr></thead>
            <tbody>
            @forelse($accounts as $item)
                @php
                    $statement = $coverage[$item->id];
                    $counts = ($stateCounts->get($item->id) ?? collect())->pluck('n', 'matching_status');
                    $sap = $snapshots->firstWhere('sap_data_source_id', $item->sap_data_source_id);
                    $total = (int) ($txCounts[$item->id] ?? 0);
                    $matched = (int) ($counts['MATCHED'] ?? 0);
                    $unmatched = max(0, $total - $counts->sum()) + ($counts['UNMATCHED'] ?? 0);
                @endphp
                <tr>
                    <td>{{ $companies->firstWhere('id', $item->company_id)?->company_code }} · {{ $item->bank_code }} •{{ $item->last_four }}<small>{{ $item->currency_code }} · GL {{ $item->gl_account ?: 'Belum dipetakan' }}</small></td>
                    <td><span class="v2-state">{{ $statement['status'] }}</span><small>{{ $receipts[$item->id] ?? 0 }} dokumen tervalidasi · {{ $statement['expected'] === null ? 'Jadwal belum diatur' : $statement['received'].' / '.$statement['expected'].' kewajiban' }}</small></td>
                    <td>{{ $sap ? 'Snapshot mencakup periode' : 'Cakupan SAP belum tersedia' }}</td>
                    <td>{{ $total }}</td>
                    <td>{{ $matched }}<small>{{ $counts['PARTIAL_MATCH'] ?? 0 }} partial</small></td>
                    <td>{{ $unmatched }}</td>
                    <td>
                        @if($total)
                            <div class="bank-monitoring-progress">
                                <progress value="{{ $matched }}" max="{{ $total }}" aria-label="Proporsi mutasi berstatus matched"></progress>
                                <small>{{ number_format(100 * $matched / $total, 1, ',', '.') }}% matched · {{ number_format(100 * ($total - $matched) / $total, 1, ',', '.') }}% belum matched penuh</small>
                            </div>
                        @else
                            <small>Tidak ada mutasi</small>
                        @endif
                    </td>
                    <td><a class="control-link" data-premium-nav href="{{ route('workspace.show', ['module' => 'bank', 'mode' => 'operational', 'tab' => 'Matching', 'account_id' => $item->id, 'snapshot_id' => $sap?->id, 'period_start' => $start, 'cutoff' => $end]) }}">Buka Matching</a></td>
                </tr>
            @empty
                <tr><td colspan="8" class="ops-empty">Tidak ada rekening aktif sesuai filter dan hak akses.</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
    <div class="control-pagination">{{ $accounts->links() }}</div>
</x-ui.card>
<p class="control-caption"><a class="control-link" data-premium-nav href="{{ $issueUrl }}">Lihat {{ $taskTotal }} tugas sesuai filter di Selisih &amp; Issue</a></p>
@include('workspace.pages.v2.trend')
@include('workspace.pages.v2.runs')
<details class="ops-details">
    <summary>Akses modul terkait</summary>
    <div class="control-actions">
        @foreach(['statements'=>'Impor & Inventaris Baris','ar'=>'Rencana AR','ap'=>'Rencana AP','working-capital'=>'Budget Mingguan, Forecast & Funding'] as $menu => $label)
            <a class="control-button" data-premium-nav href="{{ route('workspace.show', ['module' => $menu, 'mode' => 'operational']) }}">{{ $label }}</a>
        @endforeach
    </div>
</details>
@endsection
