<section class="sap-worker-panel" data-sap-worker data-status-url="{{ route('sap.worker.status') }}" aria-labelledby="sap-worker-title">
    <div class="sap-worker-icon"><x-ui.icon name="sync" :size="24"/></div>
    <div class="sap-worker-copy">
        <div class="sap-worker-heading"><h2 id="sap-worker-title">Worker Sinkronisasi SAP</h2><span class="control-pill {{ $sapWorker['running'] ? 'yes' : '' }}" data-worker-badge>{{ $sapWorker['label'] }}</span></div>
        <p data-worker-message role="status" aria-live="polite">{{ $sapWorker['message'] }}</p>
        <small>Satu worker melayani seluruh sumber SAP pada instalasi FAROS ini.</small>
        <small data-worker-checked>Terakhir diperiksa: {{ $sapWorker['checked_at'] }}</small>
        <p data-worker-feedback role="alert" hidden></p>
    </div>
    <div class="sap-worker-actions">
        @if($manage)
        <form method="post" action="{{ route('sap.worker.start') }}" data-sap-worker-start data-pending-form>
            @csrf
            <input type="hidden" name="return_tab" value="{{ $tab }}">
            <input type="hidden" name="return_source_id" value="{{ $selected?->id }}">
            <button type="submit" class="control-button control-primary" data-worker-start @disabled(!$sapWorker['can_start']) data-pending-label="Mengaktifkan…">Aktifkan Worker</button>
        </form>
        @else
        <small>Aktivasi oleh administrator konfigurasi SAP.</small>
        @endif
        <button type="button" class="control-button" data-worker-refresh>Periksa Status</button>
    </div>
</section>
