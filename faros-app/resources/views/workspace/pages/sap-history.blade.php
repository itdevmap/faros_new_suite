@php
    $statusLabels = ['queued' => 'Dalam antrean', 'running' => 'Sedang diproses', 'completed' => 'Selesai', 'failed' => 'Gagal'];
@endphp
<x-ui.card :title="$tab === 'Riwayat' ? 'Riwayat sinkronisasi' : 'Sinkronisasi terbaru'" icon="clock" class="sap-history-card">
    @if($tab !== 'Riwayat')
        <x-slot:action><a href="{{ route('workspace.show', ['module' => 'sap', 'tab' => 'Riwayat', 'source_id' => $selected?->id]) }}" data-premium-nav class="control-link">Lihat riwayat <span aria-hidden="true">→</span></a></x-slot:action>
    @endif
    @if($runs->isNotEmpty())
        <div class="control-scroll sap-table-shell">
            <table class="sap-history" data-sap-status-labels="{{ json_encode($statusLabels, JSON_THROW_ON_ERROR) }}">
                <thead><tr><th scope="col">Waktu (WIB)</th><th scope="col">Objek / sumber</th><th scope="col">Periode</th><th scope="col">Baris / penyimpanan</th><th scope="col">Status</th></tr></thead>
                <tbody>
                    @foreach($runs as $run)
                        @php
                            $storage = $runStorage[$run->id] ?? null;
                            $pending = in_array($run->status, ['queued', 'running'], true);
                        @endphp
                        <tr @if($pending) data-sap-run="{{ route('sap.status', $run->id) }}" @endif>
                            <td><div class="sap-cell"><strong>{{ $run->created_at->timezone('Asia/Jakarta')->format('d M Y H:i') }}</strong><small>{{ substr($run->id, 0, 8) }}</small></div></td>
                            <td><div class="sap-cell">{{ implode(', ', $run->object_types) }}<small>{{ $run->company_db }} · {{ $run->environment }}</small></div></td>
                            <td><div class="sap-cell sap-date-range"><span>{{ $run->period_start }} <span aria-hidden="true">–</span> {{ $run->period_end }}</span>@if($run->coverage_mode === 'period' && $run->requested_start)<small>Kumulatif · diminta sejak {{ $run->requested_start }}</small>@endif</div></td>
                            <td><div class="sap-cell">
                                <strong data-sap-count>{{ $run->fetched_count }}</strong>
                                <small data-sap-storage-bytes>{{ isset($storage['payload_label']) ? $storage['payload_label'].' payload baru' : ($run->status === 'completed' ? 'Ukuran belum tercatat' : '') }}</small>
                                <small data-sap-storage-versions>{{ $storage['version_label'] ?? '' }}</small>
                            </div></td>
                            <td><div class="sap-cell">
                                <span class="sap-run-status" data-sap-status data-state="{{ $run->status }}">{{ $statusLabels[$run->status] ?? $run->status }}</span>
                                <small data-sap-progress>{{ $run->completed_objects }}/{{ count($run->object_types) }} objek</small>
                                @if($run->has_snapshot && !$run->has_active_snapshot)<small>Snapshot diarsipkan</small>@endif
                                @if($canBrowseStored && $run->source_version === $selected->version && ($run->has_active_snapshot || $pending))
                                    <div data-sap-open-snapshot @if($run->status !== 'completed') hidden @endif><a class="control-link" href="{{ route('workspace.show', ['module' => 'sap', 'tab' => 'Sync Periode', 'source_id' => $selected->id, 'stored' => 'history', 'stored_run' => $run->id]) }}#sap-stored">Buka snapshot</a></div>
                                @endif
                                <small class="sap-run-error" data-sap-error>{{ $run->error_code ? \App\Support\OperationMessage::forCode($run->error_code) : '' }}</small>
                            </div></td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        <div class="sap-history-footer">
            <p class="control-caption">Ukuran menunjukkan payload baru, di luar indeks dan metadata database.</p>
            @if($runs->hasPages())<div class="control-pagination">{{ $runs->links() }}</div>@endif
        </div>
    @else
        <div class="sap-empty-state"><x-ui.icon name="clock" :size="29"/><div><strong>Belum ada sinkronisasi</strong><p>Penarikan dari SAP dan hasilnya akan muncul di sini.</p></div></div>
    @endif
    <p class="sap-poll-note" data-sap-poll-state role="status">{{ $runs->contains(fn ($run) => in_array($run->status, ['queued', 'running'])) ? 'Memantau progres sinkronisasi…' : '' }}</p>
</x-ui.card>
