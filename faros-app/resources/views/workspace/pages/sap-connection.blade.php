<x-ui.card :title="$tab === 'Test Koneksi' ? 'Uji koneksi ke SAP' : 'Identitas sumber'" :icon="$tab === 'Test Koneksi' ? 'shield' : 'database'">
    @if($selected)
        @if($tab === 'Test Koneksi')
            <div class="sap-test-result">
                <span class="sap-stage-icon"><x-ui.icon :name="$connectionReady ? 'check-circle' : 'shield'" :size="24"/></span>
                <div>
                    <h3>{{ $connectionReady ? 'Koneksi sudah teruji' : 'Koneksi belum siap' }}</h3>
                    <p>Uji koneksi memeriksa metadata sumber dan membaca mata uang lokal.</p>
                </div>
            </div>
        @endif
        <dl class="sap-facts">
            <div><dt>Terakhir berhasil diuji</dt><dd>{{ $lastTest ?? 'Belum pernah berhasil' }}</dd></div>
            <div><dt>Mata uang lokal</dt><dd>{{ $localCurrency ?? 'Belum terverifikasi' }}@if($localCurrency)<small>{{ $currencyVerified ? 'Dibaca dari SAP' : 'Konfigurasi server' }}</small>@endif</dd></div>
            <div><dt>Verifikasi TLS</dt><dd>{{ match ($verifyTls) { true => 'Aktif', false => 'Nonaktif', default => 'Perlu perbaikan' } }}</dd></div>
            <div><dt>Kredensial</dt><dd>{{ $selected->credentials ? 'Tersimpan terenkripsi' : 'Belum dikonfigurasi' }}<small>{{ $selected->credential_reference }}</small></dd></div>
        </dl>
        @if($currencyIssue || !$localCurrency)
            <p class="sap-note" role="status"><x-ui.icon name="info" :size="16"/>{{ $currencyIssue ?? 'Jalankan Test Koneksi untuk membaca mata uang lokal. Analisis AR/AP menunggu mata uang sumber.' }}</p>
        @endif
        @if($manage)
            <div class="control-actions sap-connection-actions">
                <form method="post" action="{{ route('sap.test', $selected->id) }}" data-pending-form>
                    @csrf
                    <button type="submit" class="control-button {{ $tab === 'Test Koneksi' ? 'control-primary' : '' }}" @disabled(!$selected->credentials || !$selected->is_active || !$environmentEnabled) data-pending-label="Menguji…"><x-ui.icon name="shield" :size="16"/>Uji koneksi</button>
                </form>
                <form method="post" action="{{ route('sap.active', $selected->id) }}" data-pending-form>
                    @csrf
                    <input type="hidden" name="is_active" value="{{ $selected->is_active ? 0 : 1 }}">
                    <button type="submit" class="control-button" @disabled(!$selected->is_active && !$environmentEnabled) data-pending-label="Menyimpan…">{{ $selected->is_active ? 'Nonaktifkan sumber' : 'Aktifkan sumber' }}</button>
                </form>
            </div>
            <details class="sap-settings" @if($errors->has('verify_tls')) open @endif>
                <summary><x-ui.icon name="shield" :size="17"/>Pengaturan verifikasi TLS</summary>
                <form method="post" action="{{ route('sap.tls', $selected->id) }}" data-pending-form class="sap-registration" data-sap-tls>
                    @csrf
                    <label>Verifikasi sertifikat TLS
                        <select id="sap-verify-tls" name="verify_tls" required>
                            <option value="1" @selected($verifyTls !== false)>Aktif</option>
                            <option value="0" @selected($verifyTls === false) @disabled(!$sapPolicy->allowsUnverifiedTls($selected->environment))>Nonaktif</option>
                        </select>
                    </label>
                    <p class="control-caption">Mode Nonaktif tetap memakai HTTPS dan melewati pemeriksaan identitas server SAP. Gunakan mode Aktif dengan CA tepercaya untuk memverifikasi sertifikat.</p>
                    @unless($selected->is_active)<p class="control-caption">Aktifkan sumber untuk menjalankan uji koneksi setelah menyimpan pengaturan.</p>@endunless
                    <div class="control-actions"><button type="submit" class="control-button" @disabled(!$selected->credentials) data-pending-label="Menyimpan…">Simpan Pengaturan TLS</button></div>
                </form>
            </details>
        @endif
        @if($tab === 'Test Koneksi' && !$connectionReady && $manage)
            <a class="control-link sap-setup-link" href="{{ route('workspace.show', ['module' => 'sap', 'tab' => 'Data Source', 'source_id' => $selected->id]) }}" data-premium-nav>Buka pengaturan sumber</a>
        @endif
    @else
        <div class="sap-empty-state">
            <x-ui.icon name="database" :size="28"/>
            <div><strong>Belum ada sumber SAP</strong><p>Daftarkan sumber pada perusahaan yang tersedia. <a class="control-link" href="{{ route('workspace.show', ['module' => 'administration', 'tab' => 'Company Access']) }}" data-premium-nav>Kelola perusahaan</a></p></div>
        </div>
    @endif
    @if($manage && $tab === 'Data Source')
        @if($selected)
            <details class="sap-settings" data-sap-credential-settings @if($errors->has('username') || $errors->has('password')) open @endif>
                <summary><x-ui.icon name="shield" :size="17"/>Ubah username &amp; password SAP</summary>
                <form method="post" action="{{ route('sap.credentials', $selected->id) }}" data-pending-form class="sap-registration" data-sap-credentials>
                    @csrf
                    <p class="control-caption">Setelah menyimpan kredensial {{ $selected->company_db }}, uji koneksi kembali.</p>
                    @include('workspace.premium.sap-credential-fields', ['prefix' => 'sap-existing'])
                    <div class="control-actions"><button type="submit" class="control-button control-primary" data-pending-label="Menyimpan…">Simpan Kredensial</button></div>
                </form>
            </details>
        @endif
        <details class="sap-settings" @if(!$selected || $errors->hasAny(['base_url', 'company_db', 'company_id'])) open @endif>
            <summary><x-ui.icon name="database" :size="17"/>Daftarkan sumber baru</summary>
            <form method="post" action="{{ route('sap.create') }}" data-pending-form class="sap-registration" data-sap-register>
                @csrf
                <label>Perusahaan <b>*</b>
                    <select name="company_id" required>
                        <option value="">Pilih perusahaan</option>
                        @foreach($companies as $company)
                            <option value="{{ $company->id }}" @selected((string) old('company_id') === (string) $company->id)>{{ $company->company_code }} — {{ $company->company_name }}</option>
                        @endforeach
                    </select>
                </label>
                <label>CompanyDB <b>*</b><input name="company_db" required maxlength="128" pattern="[A-Za-z0-9_]+" value="{{ old('company_db') }}" autocomplete="off"></label>
                <label>URL Service Layer <b>*</b><input name="base_url" required type="url" maxlength="255" placeholder="https://host-terpercaya:50000/b1s/v2" value="{{ old('base_url') }}" autocomplete="off"></label>
                @include('workspace.premium.sap-credential-fields', ['prefix' => 'sap-new'])
                <div class="control-actions"><button type="submit" class="control-button control-primary" @disabled($companies->isEmpty()) data-pending-label="Mendaftarkan…">Daftarkan sumber</button></div>
            </form>
        </details>
    @endif
</x-ui.card>

@if($tab === 'Data Source' && $canReadPartner)
<x-ui.card title="Cari pelanggan atau vendor" icon="users">
    <form method="post" action="{{ route('sap.partner') }}" class="control-filter sap-partner-filter" data-pending-form>
        @csrf
        <input type="hidden" name="source_id" value="{{ $selected->id }}">
        <label>Kode pelanggan atau vendor<input name="partner_code" required maxlength="128" autocomplete="off"></label>
        <button type="submit" class="control-button" data-pending-label="Membaca SAP…">Cari di {{ $selected->company_db }}</button>
    </form>
    @error('partner_code', 'sapPartner')
        <p role="alert" class="control-feedback error">{{ $message }}</p>
    @enderror
    @if($partnerLookup === 'FAILED')
        <p role="alert" class="control-feedback error">Master pelanggan atau vendor gagal dibaca dari SAP.</p>
    @elseif($partnerLookup === 'EMPTY')
        <p role="status" class="control-caption">Kode pelanggan atau vendor tidak tersedia pada sumber ini.</p>
    @elseif($partner)
        <dl class="sap-facts"><div><dt>Kode</dt><dd>{{ $partner['code'] }}</dd></div><div><dt>Nama</dt><dd>{{ $partner['name'] }}</dd></div><div><dt>Jenis</dt><dd>{{ $partner['type'] }}</dd></div></dl>
    @endif
</x-ui.card>
@endif
