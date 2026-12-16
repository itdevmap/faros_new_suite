<x-ui.card title="Transfer antarbank / antarcompany" icon="sync" id="bank-transfer">
    <p class="ops-note">Hubungkan dua mutasi berlawanan yang sudah matched penuh dan memiliki bukti independen. Transfer antarcompany memerlukan akses ke kedua perusahaan. Transfer FX memerlukan bukti kurs.</p>
    <form method="post" action="{{ route('bank.create') }}" data-pending-form class="control-form">
        @csrf
        <input type="hidden" name="_source_revision" value="{{ request()->attributes->get('faros.context')['revision'] ?? '' }}">
        <input type="hidden" name="kind" value="transfer">
        <input type="hidden" name="bank_account_id" value="{{ $account?->id }}">
        <input type="hidden" name="sap_snapshot_id" value="{{ $snapshot?->id }}">
        <input type="hidden" name="cutoff" value="{{ $cutoff }}">
        <input type="hidden" name="request_key" value="{{ (string) \Illuminate\Support\Str::uuid() }}">
        <label>ID transaksi bank sisi pertama<input name="left" required maxlength="36"></label>
        <label>ID transaksi bank sisi kedua<input name="right" required maxlength="36"></label>
        <button type="submit" class="control-button control-primary" @disabled(!$evidence || !$abilities['create']) data-pending-label="Memeriksa dua sisi…">Buat Draft Transfer</button>
    </form>
</x-ui.card>
