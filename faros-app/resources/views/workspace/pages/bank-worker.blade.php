<section class="wb-card bank-worker-panel" data-bank-worker data-state="{{ $bankWorker['state'] }}" data-status-url="{{ route('bank.worker.status', ['account_id' => $account->id]) }}" data-source-revision="{{ request()->attributes->get('faros.context')['revision'] ?? '' }}" aria-labelledby="bank-worker-title">
    <div class="bank-worker-copy">
        <div class="bank-worker-heading"><h2 id="bank-worker-title"><x-ui.icon name="sync" :size="20"/>Status Proses Rekonsiliasi</h2><span class="control-pill {{ $bankWorker['running'] ? 'yes' : '' }}" data-bank-worker-badge>{{ $bankWorker['label'] }}</span></div>
        <p data-bank-worker-message role="status" aria-live="polite">{{ $bankWorker['message'] }}</p>
        <small data-bank-worker-checked>Terakhir diperiksa: {{ $bankWorker['checked_at'] }}</small>
        <details><summary>Tentang pemulihan proses</summary><p>Aktivasi melanjutkan antrean FAROS yang sudah tersimpan melalui proses asli. Pencocokan dan approval tetap mengikuti bukti serta hak akses masing-masing pekerjaan. Satu proses rekonsiliasi melayani instalasi ini.</p></details>
        <p data-bank-worker-feedback role="alert" hidden></p>
    </div>
    <div class="bank-worker-actions">
        @if($bankWorker['can_manage'])
        <form method="post" action="{{ route('bank.worker.start') }}" data-bank-worker-start>
            @include('workspace.pages.v2.source-fields')
            <input type="hidden" name="account_id" value="{{ $account->id }}">
            <input type="hidden" name="snapshot_id" value="{{ $snapshot->id }}">
            <input type="hidden" name="cutoff" value="{{ $cutoff }}">
            <button type="submit" class="control-button control-primary" data-bank-worker-start-button @disabled(!$bankWorker['can_start'])>{{ $bankWorker['state'] === 'unmanaged' ? 'Aktifkan Penjaga' : 'Jalankan Proses' }}</button>
        </form>
        @else
        <small>Aktivasi memerlukan hak menjalankan pencocokan pada perusahaan ini.</small>
        @endif
        <button type="button" class="control-button" data-bank-worker-refresh>Periksa Status</button>
    </div>
</section>
