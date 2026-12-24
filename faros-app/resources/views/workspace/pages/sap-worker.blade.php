@if($canControlProcesses ?? false)@include('workspace.pages.runtime-processes')@endif
<section class="sap-worker-panel" data-sap-worker data-status-url="{{ route('sap.worker.status') }}" aria-labelledby="sap-worker-title">
    <div class="sap-worker-icon"><x-ui.icon name="sync" :size="24"/></div>
    <div class="sap-worker-copy">
        <div class="sap-worker-heading"><h2 id="sap-worker-title">Worker Sinkronisasi SAP</h2><span class="control-pill {{ $sapWorker['running'] ? 'yes' : '' }}" data-worker-badge>{{ $sapWorker['label'] }}</span></div>
        <p data-worker-message role="status" aria-live="polite">{{ $sapWorker['message'] }}</p>
        <small>Satu worker melayani seluruh sumber SAP pada instalasi FAROS ini.</small>
        <small data-worker-checked>Terakhir diperiksa: {{ $sapWorker['checked_at'] }}</small>
        @if($manage && isset($sapWorker['monitoring']))
        @php($monitor = $sapWorker['monitoring'])
        <details data-worker-monitoring>
            <summary>Kinerja &amp; Antrean</summary>
            <p>Penjaga SAP: <strong data-monitor-supervisor>{{ $monitor['supervisor']['running'] ? 'Aktif' : (($monitor['supervisor']['state'] ?? '') === 'unresponsive' ? 'Perlu pemeriksaan' : 'Tidak aktif') }}</strong> · Rekonsiliasi: <strong data-monitor-reconciliation>{{ $monitor['reconciliation']['running'] ? 'Aktif' : 'Tidak aktif' }}</strong></p>
            <p>Job menunggu/berjalan: <strong data-monitor-pending>{{ array_sum(array_column($monitor['queues'], 'pending')) }}</strong> · Job gagal: <strong data-monitor-failed>{{ $monitor['failed_jobs'] }}</strong></p>
            <p>Rata-rata proses (sampel terbaru): <strong data-monitor-average>{{ $monitor['average_job_ms'] === null ? 'Belum ada sampel' : number_format($monitor['average_job_ms'] / 1000, 2).' detik' }}</strong> · Request ≥3 detik: <strong data-monitor-slow>{{ $monitor['slow_requests'] }}</strong></p>
            <p>Proses berhasil terakhir: <span data-monitor-last>{{ $monitor['last_processing_at'] ? \Carbon\CarbonImmutable::parse($monitor['last_processing_at'])->timezone('Asia/Jakarta')->format('d/m/Y H:i:s').' WIB' : 'Belum ada sampel' }}</span></p>
            <p>Sync SAP berhasil terakhir: <span data-monitor-sync>{{ $monitor['last_sync_at'] ? \Carbon\CarbonImmutable::parse($monitor['last_sync_at'], 'UTC')->timezone('Asia/Jakarta')->format('d/m/Y H:i:s').' WIB' : 'Belum ada sync berhasil' }}</span></p>
            <small>Ringkasan infrastruktur. Job selesai berbeda dari approval finansial. Sampel maksimal 200 event terakhir; bukan seluruh histori.</small>
        </details>
        @endif
        <p data-worker-feedback role="alert" hidden></p>
    </div>
    <div class="sap-worker-actions">
        @if($manage && !($canControlProcesses ?? false))
        <form method="post" action="{{ route('sap.worker.start') }}" data-sap-worker-start data-pending-form>
            @csrf
            <input type="hidden" name="return_tab" value="{{ $tab }}">
            <input type="hidden" name="return_source_id" value="{{ $selected?->id }}">
            <button type="submit" class="control-button control-primary" data-worker-start @disabled(!$sapWorker['can_start']) data-pending-label="Mengaktifkan…">Aktifkan Worker</button>
        </form>
        @elseif(!$manage)
        <small>Aktivasi oleh administrator konfigurasi SAP.</small>
        @endif
        <button type="button" class="control-button" data-worker-refresh>Periksa Status</button>
    </div>
</section>
