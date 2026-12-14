<label class="ops-field">Akun bank
    <select name="bank_account_id" required aria-describedby="upload-account-help" @disabled($uploadAccounts->isEmpty())>
        <option value="">{{ $uploadAccounts->isEmpty() ? 'Belum ada rekening yang dapat dipilih' : 'Pilih rekening bank' }}</option>
        @foreach($uploadAccounts as $a)
            <option value="{{ $a->id }}">{{ $companies->firstWhere('id',$a->company_id)?->company_code }} · {{ $a->bank_code }} · ••••{{ $a->last_six }} · {{ $a->currency_code }} · {{ $a->environment }}</option>
        @endforeach
    </select>
</label>
@php
    $uploadReason = $operational ? ($uploadAvailability ?? 'no_accounts') : 'preview';
    $uploadCompany = $companies->firstWhere('id', (int) ($filters['company_id'] ?? 0));
    $uploadCompanyLabel = $uploadCompany?->company_code ?? 'perusahaan terpilih';
@endphp
<div id="upload-account-help" class="{{ $uploadAccounts->isEmpty() ? 'control-feedback' : 'ops-note' }}" role="status" data-upload-account-state="{{ $uploadReason }}">
    @switch($uploadReason)
        @case('company_access_missing')
            <strong>Akses upload untuk {{ $uploadCompanyLabel }} belum tersedia.</strong>
            <p>Role Anda memiliki izin upload, tetapi akses lihat perusahaan ini belum diberikan. Administrator lain perlu menetapkan Company Access untuk akun pengguna ini pada perusahaan yang dipilih.</p>
            @break
        @case('permission_missing')
            <strong>Role Anda belum memiliki izin upload rekening koran.</strong>
            <p>Administrator perlu memeriksa izin bank.statement.upload dan akses lihat perusahaan. Admin konfigurasi tidak otomatis memiliki hak upload.</p>
            @break
        @case('inactive_accounts')
            <strong>Rekening pada sumber ini sedang nonaktif.</strong>
            <p>Periksa status rekening di Akun Bank &amp; Identitas. Hanya rekening aktif yang dapat menerima upload baru.</p>
            @break
        @case('no_accounts')
            <strong>Belum ada rekening pada sumber terpilih.</strong>
            <p>Periksa perusahaan, sumber SAP, dan lingkungan {{ $environment }} di bagian atas. Jika sudah sesuai, administrator dapat mendaftarkan rekening nyata di Akun Bank &amp; Identitas.</p>
            @break
        @case('preview')
            <strong>Pilih sumber operasional untuk mengunggah rekening koran.</strong>
            <p>Gunakan Sumber Global di bagian atas, lalu terapkan perusahaan dan lingkungan yang sesuai.</p>
            @break
        @default
            {{ $uploadAccounts->count() }} rekening aktif tersedia pada sumber {{ $environment }} terpilih. Nomor rekening ditampilkan sebagian untuk menjaga kerahasiaan.
    @endswitch
    @if($uploadAccounts->isEmpty() && $operational && in_array('Company Access', app(\App\Http\Controllers\AdministrationController::class)->allowedTabs(auth()->user()), true))
        <a class="control-button" href="{{ route('workspace.show',['module'=>'administration','tab'=>'Company Access','user_id'=>auth()->id()]) }}">Periksa Company Access</a>
    @endif
</div>
