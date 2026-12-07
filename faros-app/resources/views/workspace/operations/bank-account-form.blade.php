<details class="ops-details" data-bank-registration>
    <summary>Daftarkan rekening nyata</summary>
    <form method="post" action="{{ route('intake.account') }}" data-pending-form class="control-form" data-bank-account-form data-gl-url="{{ route('intake.bank-gl') }}">
        @csrf
        <label>Perusahaan<select name="company_id" required><option value="">Pilih perusahaan</option>@foreach($companies as $c)<option value="{{ $c->id }}">{{ $c->company_code }}</option>@endforeach</select></label>
        <label>Environment<select name="environment"><option @selected($environment==='Testing')>Testing</option><option @selected($environment==='Production')>Production</option></select></label>
        <label>Kode bank<input name="bank_code" pattern="[A-Z0-9_-]{2,32}" maxlength="32" required></label>
        <label>Nomor rekening<input name="account_number" type="password" autocomplete="off" maxlength="34" required></label>
        <label>Mata uang<input name="currency_code" pattern="[A-Z]{3}" value="IDR" maxlength="3" required></label>
        <label>Sumber SAP<select name="sap_data_source_id"><option value="">Belum dipetakan</option>@foreach($sources as $source)<option value="{{ $source->id }}" data-company="{{ $source->company_id }}" data-environment="{{ $source->environment }}">{{ $source->company_db }} · {{ $source->environment }}</option>@endforeach</select></label>
        <label>Cari Bank GL<input type="search" data-gl-search placeholder="Kode atau nama akun SAP" disabled></label>
        <label>Bank GL dari SAP<select name="gl_account" data-bank-gl disabled aria-describedby="bank-gl-status"><option value="">Pilih sumber SAP terlebih dahulu</option></select></label>
        <button type="button" class="control-button" data-gl-reload disabled>Ambil Ulang Bank GL</button>
        <p id="bank-gl-status" role="status" aria-live="polite" data-gl-status>Pilih perusahaan, lingkungan, sumber SAP dan mata uang. Rekening tanpa sumber SAP disimpan belum dipetakan.</p>
        <p class="control-caption">Daftar berasal dari COA SAP: akun bank/kas yang dapat diposting, tidak dibekukan, dengan mata uang sesuai atau semua mata uang. Kode GL diperiksa kembali ke SAP saat disimpan. Tidak ada posting SAP.</p>
        <button class="control-button control-primary" type="submit" data-bank-save data-pending-label="Memverifikasi GL & menyimpan…">Simpan Rekening</button>
    </form>
</details>
