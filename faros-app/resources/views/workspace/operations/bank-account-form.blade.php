@unless(isset($activeBanks))
    <details class="ops-details" data-bank-registration>
        <summary>Daftarkan rekening nyata</summary>
@endunless
    @php($candidate = $discoveryCandidate ?? null)
    <form method="post" action="{{ route('intake.account') }}" data-pending-form class="control-form" data-bank-account-form data-gl-url="{{ route('intake.bank-gl') }}">
        @csrf
        @if(isset($activeBanks))<input type="hidden" name="from_master_data" value="1">@endif
        <input type="hidden" name="_source_revision" value="{{ request()->attributes->get('faros.context')['revision'] ?? '' }}">
        <label>Perusahaan<select name="company_id" required><option value="">Pilih perusahaan</option>@foreach($companies as $c)<option value="{{ $c->id }}" @selected(old('company_id', $candidate['company_id'] ?? request()->attributes->get('faros.context')['company_id'] ?? null) == $c->id)>{{ $c->company_code }}</option>@endforeach</select></label>
        <input type="hidden" name="environment" value="{{ config('faros.data_partition') }}">
        @if(isset($activeBanks))
        <label>Bank<select name="bank_id" required><option value="">Pilih bank aktif</option>@foreach($activeBanks as $bank)<option value="{{ $bank->id }}" @selected(old('bank_id', $candidate['bank_id'] ?? null) == $bank->id)>{{ $bank->code }} · {{ $bank->name }}</option>@endforeach</select></label>
        @else
        <label>Kode bank<input name="bank_code" pattern="[A-Z0-9_-]{2,32}" maxlength="32" required></label>
        @endif
        <label>Nomor rekening<input name="account_number" type="password" autocomplete="off" maxlength="34" required></label>
        <label>Mata uang<input name="currency_code" pattern="[A-Z]{3}" value="{{ old('currency_code', $candidate ? $candidate['currency'] : 'IDR') }}" maxlength="3" required></label>
        <label>Sumber SAP<select name="sap_data_source_id"><option value="">Belum dipetakan</option>@foreach($sources as $source)<option value="{{ $source->id }}" data-company="{{ $source->company_id }}" data-environment="{{ $source->environment }}" @selected(old('sap_data_source_id', $candidate['source_id'] ?? request()->attributes->get('faros.context')['source_id'] ?? null) == $source->id)>{{ $source->company_db }} · {{ $source->environment }}</option>@endforeach</select></label>
        <label>Cari Bank GL<input type="search" data-gl-search placeholder="Kode atau nama akun SAP" disabled></label>
        <label>Bank GL dari SAP<select name="gl_account" data-bank-gl disabled aria-describedby="bank-gl-status"><option value="">Pilih sumber SAP terlebih dahulu</option>@if($candidate['coa_code'] ?? null)<option selected value="{{ $candidate['coa_code'] }}">{{ app(\App\Support\GlAccountLabel::class)->label(auth()->user(), $candidate['coa_code'], $candidate['source_id'] ?? null) }}</option>@endif</select></label>
        <button type="button" class="control-button" data-gl-reload disabled>Ambil Ulang Bank GL</button>
        <p id="bank-gl-status" role="status" aria-live="polite" data-gl-status>Pilih perusahaan, lingkungan, sumber SAP dan mata uang. Rekening tanpa sumber SAP disimpan belum dipetakan.</p>
        <p class="control-caption">Daftar berasal dari COA SAP: akun bank/kas yang dapat diposting, tidak dibekukan, dengan mata uang sesuai atau semua mata uang. Kode GL diperiksa kembali ke SAP saat disimpan. Tidak ada posting SAP.</p>
        <button class="control-button control-primary" type="submit" data-bank-save data-pending-label="Memverifikasi GL & menyimpan…">Simpan Rekening</button>
    </form>
@unless(isset($activeBanks))
    </details>
@endunless
