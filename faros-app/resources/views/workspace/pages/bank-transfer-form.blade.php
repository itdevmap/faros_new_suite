<p class="ops-note">Gunakan dua mutasi berlawanan yang sudah matched penuh dan punya bukti masing-masing. Transfer antarcompany memerlukan akses ke kedua perusahaan. Transfer FX memerlukan bukti kurs.</p>
@unless($abilities['create'])
    <p class="control-caption">Pembuatan draft memerlukan izin untuk rekening yang dipilih.</p>
@elseif(!$evidence)
    <p class="control-caption">Pilih rekening, snapshot, dan cut-off dengan bukti yang tersedia.</p>
@endunless
<form method="post" action="{{ route('bank.create') }}" data-pending-form class="control-form">
    @csrf
    <input type="hidden" name="_source_revision" value="{{ request()->attributes->get('faros.context')['revision'] ?? '' }}">
    <input type="hidden" name="kind" value="transfer">
    <input type="hidden" name="bank_account_id" value="{{ $account?->id }}">
    <input type="hidden" name="sap_snapshot_id" value="{{ $snapshot?->id }}">
    <input type="hidden" name="cutoff" value="{{ $cutoff }}">
    <input type="hidden" name="request_key" value="{{ (string) \Illuminate\Support\Str::uuid() }}">
    @foreach(['left' => 'ID transaksi bank sisi pertama', 'right' => 'ID transaksi bank sisi kedua'] as $field => $label)
        @php($oldId = old('kind') === 'transfer' ? old($field) : null)
        <label>{{ $label }}<input name="{{ $field }}" required maxlength="36" value="{{ is_string($oldId) ? $oldId : '' }}" @if(old('kind') === 'transfer' && $errors->has($field)) aria-invalid="true" @endif></label>
    @endforeach
    <div class="control-actions">
        <button type="submit" class="control-button control-primary" @disabled(!$evidence || !$abilities['create']) data-pending-label="Memeriksa dua sisi…">Buat Draft Transfer</button>
        <button type="button" class="control-button" data-control-close>Tutup</button>
    </div>
</form>
