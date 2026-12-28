@extends('layouts.dashboard-v3')
@section('title','SAP B1 — Setup Koneksi & Sinkronisasi')
@section('content')
@php
$appliedSource = app(\App\Services\GlobalSourceContext::class)->current();
$syncContextMatches = !$appliedSource || $appliedSource['mode'] !== 'operational' || ($selected && $appliedSource['environment'] === $selected->environment && (!$appliedSource['company_id'] || (int)$appliedSource['company_id'] === (int)$selected->company_id) && (!$appliedSource['source_id'] || (int)$appliedSource['source_id'] === (int)$selected->id));
@endphp
<div data-canonical-page="sap" data-page-contract="faros.configuration.v3.1">
<section class="v3-page-header sap-heading"><span class="v3-page-symbol" aria-hidden="true"><x-ui.icon name="database" :size="33"/></span><div class="v3-heading-copy"><h1>SAP B1 — Setup Koneksi & Sinkronisasi</h1><x-ui.workspace-heading-info><p>Integrasi SAP Business One melalui Service Layer read-only, terpisah menurut sumber dan periode.</p></x-ui.workspace-heading-info></div><button type="button" class="v3-refresh" data-refresh-preview aria-label="Muat ulang konfigurasi SAP"><x-ui.icon name="sync" :size="18"/></button></section>
<div class="sap-disclosure"><x-ui.icon name="info" :size="21"/><span><strong>SAP read-only.</strong> Konfigurasi dan riwayat MySQL FAROS aktual.
@if($selected?->environment==='Production' && !app(\App\Services\Sap\SapPolicy::class)->environmentEnabled('Production'))
Konfigurasi Production dapat ditinjau. Koneksi dan sinkronisasi Production belum diaktifkan.
@elseif($selected?->last_test_at && $selected->is_active)
Koneksi sumber terpilih berhasil diuji dan metadata terbaca.
@else
Simpan konfigurasi sumber, lalu jalankan Test Connection.
@endif
Hasil uji koneksi terpisah dari kelengkapan snapshot dan verifikasi keuangan.</span></div>
<nav class="control-tabs sap-tabs" aria-label="Koneksi SAP">@foreach($definition['tabs'] as $name)<a href="{{ route('workspace.show',['module'=>'sap','tab'=>$name,'source_id'=>$selected?->id]) }}" data-premium-nav data-sap-tab="{{ $name }}" @if($tab===$name) aria-current="page" @endif><x-ui.icon :name="['Data Source'=>'database','Test Koneksi'=>'shield','Sync Periode'=>'sync','Riwayat'=>'clock'][$name]" :size="21"/>{{ $name }}</a>@endforeach</nav>
@if(session('status'))<p role="status" class="control-feedback">{{ session('status') }}</p>@endif
@if(session('control_error'))<p role="alert" class="control-feedback error">{{ session('control_error') }}</p>@endif
@if($errors->any())<div role="alert" class="control-feedback error">Data belum disimpan.<ul>@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>@endif

@include('workspace.pages.sap-worker')
@if($tab==='Riwayat')@include('workspace.pages.sap-source-picker')@endif
@if($tab!=='Riwayat')
<div class="sap-setup-grid">
<x-ui.card title="Konfigurasi SAP Source" icon="bank"><x-slot:action><span class="control-pill {{ $selected?->last_test_at && $selected->is_active?'yes':'' }}">{{ $selected?->last_test_at && $selected->is_active?'Terhubung · metadata terbaca':'Belum terhubung' }}</span></x-slot:action>
@include('workspace.pages.sap-source-picker')
<p class="control-caption">Identitas source dikunci setelah registrasi. Kredensial disimpan terenkripsi dan tidak ditampilkan kembali.</p>
@if($selected)<dl class="sap-identity"><dt>Perusahaan</dt><dd>{{ $companies->firstWhere('id',$selected->company_id)?->company_code ?? 'Sesuai scope' }}</dd><dt>Lingkungan</dt><dd>{{ $selected->environment }}</dd><dt>CompanyDB</dt><dd>{{ $selected->company_db }}</dd><dt>Mata uang lokal</dt><dd>{{ $localCurrency ?? 'Belum terverifikasi' }}@if($localCurrency) ? {{ $currencyVerified ? 'Dibaca dari SAP' : 'Konfigurasi server' }}@endif</dd><dt>Secret Reference</dt><dd>{{ $selected->credential_reference }} · {{ $selected->credentials?'Tersimpan terenkripsi':'Belum dikonfigurasi' }}</dd><dt>Status / Versi</dt><dd>{{ $selected->is_active?'Aktif':'Nonaktif' }} / v{{ $selected->version }}</dd><dt>Terakhir berhasil diuji</dt><dd>{{ $selected->last_test_at?->timezone('Asia/Jakarta')->format('d M Y H:i') ?? 'Belum berhasil diuji' }}</dd></dl>
@if($currencyIssue || !$localCurrency)
<p class="control-feedback" role="status">{{ $currencyIssue ?? 'Jalankan Test Koneksi untuk membaca mata uang lokal. Analisis AR/AP menunggu mata uang sumber.' }}</p>
@endif
@php($verifyTls = $selected->credentials['verify_tls'] ?? true)
<p class="control-caption">Verifikasi sertifikat TLS: <strong>{{ match ($verifyTls) { true => 'Aktif', false => 'Nonaktif', default => 'Perlu perbaikan konfigurasi' } }}</strong></p>
@if($manage)
<div class="control-actions"><form method="post" action="{{ route('sap.test',$selected->id) }}" data-pending-form>@csrf<button type="submit" class="control-button control-primary" @disabled(!$selected->credentials||!$selected->is_active||!app(\App\Services\Sap\SapPolicy::class)->environmentEnabled($selected->environment)) data-pending-label="Menguji…">Test Connection</button></form><form method="post" action="{{ route('sap.active',$selected->id) }}" data-pending-form>@csrf<input type="hidden" name="is_active" value="{{ $selected->is_active?0:1 }}"><button type="submit" class="control-button" @disabled(!$selected->is_active&&!app(\App\Services\Sap\SapPolicy::class)->environmentEnabled($selected->environment)) data-pending-label="Menyimpan…">{{ $selected->is_active?'Nonaktifkan':'Aktifkan' }} Sumber</button></form></div>
<details class="canonical-settings" @if($errors->has('verify_tls')) open @endif><summary>Pengaturan verifikasi TLS</summary><form method="post" action="{{ route('sap.tls',$selected->id) }}" data-pending-form class="sap-registration" data-sap-tls>
    @csrf
    <label>Verifikasi sertifikat TLS
        <select id="sap-verify-tls" name="verify_tls" required>
            <option value="1" @selected($verifyTls !== false)>Aktif</option>
            <option value="0" @selected($verifyTls === false) @disabled(!app(\App\Services\Sap\SapPolicy::class)->allowsUnverifiedTls($selected->environment))>Nonaktif</option>
        </select>
    </label>
    <p class="control-caption">Mode Nonaktif tetap memakai HTTPS dan melewati pemeriksaan identitas server SAP. Gunakan mode Aktif dengan CA tepercaya untuk memverifikasi sertifikat.</p>
    @unless($selected->is_active)<p class="control-caption">Aktifkan sumber untuk menjalankan Test Connection setelah menyimpan pengaturan.</p>@endunless
    <button type="submit" class="control-button" @disabled(!$selected->credentials) data-pending-label="Menyimpan…">Simpan Pengaturan TLS</button>
</form></details>
@endif
@endif
@if($manage && $tab==='Data Source')
    @if($selected)
    <details class="canonical-settings" data-sap-credential-settings @if($errors->has('username')||$errors->has('password')) open @endif><summary>Ubah username &amp; password SAP</summary><form method="post" action="{{ route('sap.credentials',$selected->id) }}" data-pending-form class="sap-registration" data-sap-credentials>
        @csrf
        <h3>Kredensial sumber terpilih</h3>
        <p class="control-caption">Isi username dan password untuk mengganti kredensial {{ $selected->company_db }}. Setelah disimpan, uji koneksi kembali.</p>
        @include('workspace.premium.sap-credential-fields', ['prefix'=>'sap-existing'])
        <div class="control-actions"><button type="submit" class="control-button control-primary" data-pending-label="Menyimpan…">Simpan Kredensial</button></div>
    </form></details>
    <details><summary>Daftarkan source baru</summary>
    @endif
    <form method="post" action="{{ route('sap.create') }}" data-pending-form class="sap-registration" data-sap-register>
        @csrf
        <label>Perusahaan <b>*</b><select name="company_id" required><option value="">Pilih perusahaan nyata</option>@foreach($companies as $company)<option value="{{ $company->id }}" @selected((string)old('company_id')===(string)$company->id)>{{ $company->company_code }} — {{ $company->company_name }}</option>@endforeach</select></label>

        <label>CompanyDB <b>*</b><input name="company_db" required maxlength="128" pattern="[A-Za-z0-9_]+" value="{{ old('company_db') }}" autocomplete="off"></label>
        <label>Service Layer URL <b>*</b><input name="base_url" required type="url" maxlength="255" placeholder="https://host-terpercaya:50000/b1s/v2" value="{{ old('base_url') }}" autocomplete="off"></label>
        @include('workspace.premium.sap-credential-fields', ['prefix'=>'sap-new'])
        <div class="control-actions"><button type="submit" class="control-button control-primary" @disabled($companies->isEmpty()) data-pending-label="Mendaftarkan…">Daftarkan Source</button><span class="control-caption">Isi URL Service Layer yang dapat dijangkau dari server FAROS.</span></div>
    </form>
    @if($selected)</details>@endif
@endif
@unless($selected)<p class="control-caption sap-empty-source">Belum ada SAP source terdaftar. Buat perusahaan melalui <a href="{{ route('workspace.show',['module'=>'administration','tab'=>'Company Access']) }}" data-premium-nav>Otorisasi & Audit → Company Access</a> jika belum tersedia.</p>@endunless
@if($tab==='Test Koneksi')<div class="control-policy-notes">Uji menyimpan mata uang lokal dari CompanyDB bersama verifikasi metadata. Isi username dan password di tab Data Source. Uji sukses bukan verifikasi independen identitas atau kelengkapan keuangan.</div>@endif
</x-ui.card>
<x-ui.card title="Sync Read-only berdasarkan periode" icon="sync"><p class="control-caption">Ambil data SAP ke MySQL FAROS sesuai objek dan periode.</p>
<p class="control-caption" data-sap-period-limit>Maksimal 366 hari untuk sinkronisasi manual. Gunakan periode bertahap untuk riwayat yang lebih panjang.</p>
@if(config('sap.cumulative_period_enabled'))<p class="control-caption">Periode lanjutan yang bersambung dengan data tersimpan otomatis ditarik sebagai cakupan kumulatif. Dokumen lama ikut diperbarui agar saldo dan status tetap sesuai penarikan terbaru.</p>@endif
@if($selected)<form method="post" action="{{ route('sap.sync',$selected->id) }}" data-pending-form class="sap-sync-form">@csrf<input type="hidden" name="request_key" value="{{ (string)\Illuminate\Support\Str::uuid() }}">@else<div class="sap-sync-form" role="group" aria-label="Sinkronisasi memerlukan sumber terdaftar">@endif<fieldset @disabled(!$selected||!$canSync||!$withinContext||!$selected->last_test_at||!$selected->is_active||!app(\App\Services\Sap\SapPolicy::class)->environmentEnabled($selected->environment))><legend>Object Scope</legend><div class="sap-object-options">@foreach(config('sap.groups') as $group=>$objects)<label><input type="checkbox" name="groups[]" value="{{ $group }}" @checked(!in_array($group,['Down Payments','Deposits'],true))>{{ $group }}</label>@endforeach</div><div class="sap-dates"><label>Start Date<input type="date" name="period_start" required max="{{ now()->toDateString() }}"></label><label>End Date<input type="date" name="period_end" required max="{{ now()->toDateString() }}"></label></div><label class="sap-mode"><input type="radio" checked disabled>Manual Periode <small>Snapshot sesuai cakupan yang dipilih.</small></label><label class="sap-mode"><input type="radio" disabled>Incremental <small>Belum tersedia; validasi metadata perubahan historis diperlukan. Gunakan rentang periode eksplisit.</small></label><div class="sap-destination"><x-ui.icon name="database"/>MySQL FAROS — snapshot sumber terpilih</div><button type="submit" class="control-button control-primary" data-pending-label="Mengantrekan…"><x-ui.icon name="sync"/>Jalankan Sync Read-only</button></fieldset>@if($selected)</form>@else</div><p class="control-caption">Daftarkan sumber dan uji koneksi sebelum menjalankan sync.</p>@endif
@if($selected && !$withinContext)<p class="control-caption" data-sap-global-mismatch>Pilih sumber terdaftar ini di Sumber Global untuk menjalankan sinkronisasi.</p>@elseif(!$canSync)<p class="control-caption">Sinkronisasi memerlukan operator dengan hak akses perusahaan.</p>@endif
</x-ui.card>
</div>
@endif
@if($tab==='Data Source' && $canReadPartner)
<x-ui.card title="Master Pelanggan dan Vendor SAP" icon="users">
    <form method="post" action="{{ route('sap.partner') }}" class="control-filter" data-pending-form>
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
        <dl class="sap-identity"><dt>Kode</dt><dd>{{ $partner['code'] }}</dd><dt>Nama</dt><dd>{{ $partner['name'] }}</dd><dt>Jenis</dt><dd>{{ $partner['type'] }}</dd></dl>
    @endif
</x-ui.card>
@endif
<div class="sap-lower-grid"><x-ui.card title="Riwayat Sinkronisasi" icon="statement"><x-slot:action><a href="{{ route('workspace.show',['module'=>'sap','tab'=>'Riwayat','source_id'=>$selected?->id]) }}" data-premium-nav class="control-link">Lihat semua →</a></x-slot:action>
    <div class="control-scroll">
        <table class="sap-history">
            <thead><tr><th>Waktu (WIB)</th><th>Objek / Sumber</th><th>Periode</th><th>Records / Penyimpanan</th><th>Hasil / Progress</th></tr></thead>
            <tbody>
            @forelse($runs as $run)
                @php($storage = $runStorage[$run->id] ?? null)
                <tr @if(in_array($run->status, ['queued','running'])) data-sap-run="{{ route('sap.status', $run->id) }}" @endif>
                    <td>{{ $run->created_at->timezone('Asia/Jakarta')->format('d M Y H:i') }}<small>{{ substr($run->id, 0, 8) }}</small></td>
                    <td>{{ implode(', ', $run->object_types) }}<small>{{ $run->company_db }} · {{ $run->environment }}</small></td>
                    <td>{{ $run->period_start }}<small>{{ $run->period_end }}</small>@if($run->coverage_mode === 'period' && $run->requested_start)<small>Kumulatif · diminta sejak {{ $run->requested_start }}</small>@endif</td>
                    <td>
                        <span data-sap-count>{{ $run->fetched_count }}</span>
                        <small data-sap-storage-bytes>{{ isset($storage['payload_label']) ? $storage['payload_label'].' payload baru' : ($run->status === 'completed' ? 'Ukuran belum tercatat' : '') }}</small>
                        <small data-sap-storage-versions>{{ $storage['version_label'] ?? '' }}</small>
                    </td>
                    <td>
                        <span class="control-pill {{ $run->status === 'completed' ? 'yes' : ($run->status === 'failed' ? 'no' : '') }}" data-sap-status>{{ $run->status }}</span>
                        <small data-sap-progress>{{ $run->completed_objects }}/{{ count($run->object_types) }} objek</small>
                        @if($run->has_snapshot && !$run->has_active_snapshot)<small>Snapshot diarsipkan</small>@endif
                        <small data-sap-error>{{ $run->error_code ? \App\Support\OperationMessage::forCode($run->error_code) : '' }}</small>
                    </td>
                </tr>
            @empty
                <tr><td colspan="5" class="sap-empty">Belum ada sinkronisasi data bisnis. Uji koneksi tidak membuat snapshot.</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
    <div class="control-pagination">{{ $runs->links() }}</div>
    <p class="control-caption">Ukuran mencakup payload baru yang disimpan saat sync, di luar indeks dan metadata database.</p>
    <p class="control-caption" data-sap-poll-state role="status">{{ $runs->contains(fn ($run) => in_array($run->status, ['queued','running'])) ? 'Memantau progres aktual…' : '' }}</p>
</x-ui.card>
<aside class="sap-policy-panels"><section><x-ui.icon name="shield"/><div><h2>Kebijakan Read-only</h2><p>Objek bisnis hanya GET. POST digunakan untuk Login, Logout, dan pembacaan mata uang lokal. Nested path, batch, SQL dan redirect ditolak.</p></div></section><section><x-ui.icon name="layers"/><div><h2>Aturan Identitas Source</h2><p>Perusahaan, source, environment dan CompanyDB terpisah. Resync mempertahankan snapshot lama; cakupan rekonsiliasi internal harus dibuktikan.</p></div></section></aside></div>
</div>
@endsection
