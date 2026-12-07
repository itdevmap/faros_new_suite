<form method="post" action="{{ route('control.company-access') }}" data-pending-form data-company-access-form class="control-form">
    @csrf
    <label>Pengguna<select name="user_id" required><option value="">Pilih pengguna</option>@foreach($choices as $choice)<option value="{{ $choice->id }}" @selected((string)old('user_id')===(string)$choice->id)>#{{ $choice->id }} · {{ $choice->name }}</option>@endforeach</select></label>
    <fieldset class="control-company-choices" aria-describedby="company-access-help">
        <legend>Perusahaan — bisa pilih lebih dari satu</legend>
        <div class="control-company-options">
        @forelse($accessCompanies as $company)
            <label><input type="checkbox" name="company_ids[]" value="{{ $company->id }}" @checked(in_array((string)$company->id,array_map('strval',(array)old('company_ids',[])),true))><span><strong>{{ $company->company_code }}</strong><small>{{ $company->company_name }}</small></span></label>
        @empty
            <p class="control-empty">Belum ada perusahaan aktif. Daftarkan perusahaan terlebih dahulu.</p>
        @endforelse
        </div>
    </fieldset>
    <p id="company-access-help" class="control-caption control-company-help">Pilih satu pengguna dan centang perusahaan yang ingin diatur. Pengaturan berikut berlaku untuk seluruh perusahaan yang dicentang. Akses perusahaan yang tidak dicentang tetap seperti sebelumnya.</p>
    <label>Akses view<select name="can_view"><option value="1" @selected((string)old('can_view','1')==='1')>Ya</option><option value="0" @selected((string)old('can_view','1')==='0')>Tidak / cabut</option></select></label>
    <label>Scope approval<select name="can_approve"><option value="0" @selected((string)old('can_approve','0')==='0')>Tidak</option><option value="1" @selected((string)old('can_approve','0')==='1')>Ya, tetap memerlukan permission approval</option></select></label>
    <button type="submit" class="control-button control-primary" data-pending-label="Menyimpan…" @disabled($accessCompanies->isEmpty())>Simpan Akses Perusahaan Terpilih</button>
</form>
