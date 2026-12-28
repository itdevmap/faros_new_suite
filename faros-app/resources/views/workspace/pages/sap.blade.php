@extends('layouts.dashboard-v3')
@section('title','SAP B1 — Setup Koneksi & Sinkronisasi')
@section('content')
@php
$appliedSource = app(\App\Services\GlobalSourceContext::class)->current();
$syncContextMatches = !$appliedSource || $appliedSource['mode'] !== 'operational' || ($selected && $appliedSource['environment'] === $selected->environment && (!$appliedSource['company_id'] || (int)$appliedSource['company_id'] === (int)$selected->company_id) && (!$appliedSource['source_id'] || (int)$appliedSource['source_id'] === (int)$selected->id));
@endphp
<div data-canonical-page="sap" data-page-contract="faros.configuration.v3.1">
<section class="v3-page-header sap-heading"><button type="button" class="v3-page-symbol" data-v3-sidebar-toggle aria-label="Ciutkan navigasi" aria-expanded="true"><x-ui.icon name="database" :size="33"/></button><div><h1>SAP B1 — Setup Koneksi & Sinkronisasi</h1><p>Integrasi SAP Business One melalui Service Layer read-only, terpisah menurut sumber dan periode.</p></div><img class="v3-skyline" src="{{ asset('images/v3-skyline.svg') }}" alt="" aria-hidden="true"><button type="button" class="v3-refresh" data-refresh-preview aria-label="Muat ulang konfigurasi SAP"><x-ui.icon name="sync" :size="18"/></button></section>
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

@if($canControlProcesses)
@include('workspace.pages.runtime-processes')
@endif
@include('workspace.pages.sap-worker')
@if($tab==='Riwayat')@include('workspace.pages.sap-source-picker')@endif
@if($tab!=='Riwayat')
<div class="sap-setup-grid">
<x-ui.card title="Konfigurasi SAP Source" icon="bank"><x-slot:action><span class="control-pill {{ $selected?->last_test_at && $selected->is_active?'yes':'' }}">{{ $selected?->last_test_at && $selected->is_active?'Terhubung · metadata terbaca':'Belum terhubung' }}</span></x-slot:action>
@include('workspace.pages.sap-source-picker')
<p class="control-caption">Identitas source dikunci setelah registrasi. Kredensial disimpan terenkripsi dan tidak ditampilkan kembali.</p>
@if($selected)<dl class="sap-identity"><dt>Perusahaan</dt><dd>{{ $companies->firstWhere('id',$selected->company_id)?->company_code ?? 'Sesuai scope' }}</dd><dt>Environment</dt><dd>{{ $selected->environment }}</dd><dt>CompanyDB</dt><dd>{{ $selected->company_db }}</dd><dt>Secret Reference</dt><dd>{{ $selected->credential_reference }} · {{ $selected->credentials?'Tersimpan terenkripsi':'Belum dikonfigurasi' }}</dd><dt>Status / Versi</dt><dd>{{ $selected->is_active?'Aktif':'Nonaktif' }} / v{{ $selected->version }}</dd><dt>Terakhir berhasil diuji</dt><dd>{{ $selected->last_test_at?->timezone('Asia/Jakarta')->format('d M Y H:i') ?? 'Belum berhasil diuji' }}</dd></dl>
<p class="control-caption">Verifikasi sertifikat TLS: <strong>{{ ($selected->credentials['verify_tls'] ?? true) ? 'Aktif' : ($selected->environment === 'Testing' ? 'Nonaktif · khusus Testing' : 'Nonaktif · sesuai pengaturan sumber') }}</strong></p>
@if($manage)
<div class="control-actions"><form method="post" action="{{ route('sap.test',$selected->id) }}" data-pending-form>@csrf<button type="submit" class="control-button control-primary" @disabled(!$selected->credentials||!$selected->is_active||!app(\App\Services\Sap\SapPolicy::class)->environmentEnabled($selected->environment)) data-pending-label="Menguji…">Test Connection</button></form><form method="post" action="{{ route('sap.active',$selected->id) }}" data-pending-form>@csrf<input type="hidden" name="is_active" value="{{ $selected->is_active?0:1 }}"><button type="submit" class="control-button" @disabled(!$selected->is_active&&!app(\App\Services\Sap\SapPolicy::class)->environmentEnabled($selected->environment)) data-pending-label="Menyimpan…">{{ $selected->is_active?'Nonaktifkan':'Aktifkan' }} Sumber</button></form></div>
<details class="canonical-settings" @if($errors->has('verify_tls')) open @endif><summary>Pengaturan verifikasi TLS</summary><form method="post" action="{{ route('sap.tls',$selected->id) }}" data-pending-form class="sap-registration" data-sap-tls>
    @csrf
    <label for="sap-verify-tls">Verifikasi sertifikat TLS<select id="sap-verify-tls" name="verify_tls" required><option value="1" @selected($selected->credentials['verify_tls'] ?? true)>Aktif</option><option value="0" @selected(!($selected->credentials['verify_tls'] ?? true)) @disabled(!app(\App\Services\Sap\SapPolicy::class)->allowsUnverifiedTls($selected->environment))>{{ $selected->environment === 'Testing' ? 'Nonaktif · khusus Testing' : 'Nonaktif · sesuai pengaturan sumber' }}</option></select></label>
    <p class="control-caption">Verifikasi sertifikat aktif secara default. Jika opsi nonaktif tersedia, perubahan berlaku hanya untuk sumber ini dan tercatat di audit. Kredensial tidak perlu diisi ulang; uji koneksi kembali setelah mengubah pengaturan.</p>
    <button type="submit" class="control-button" @disabled(!$selected->credentials) data-pending-label="Menyimpan…">Simpan Pengaturan TLS</button>
</form></details>
@endif
@endif
@if($manage && $tab==='Data Source')
    @if($selected)
    <details class="canonical-settings" data-sap-credential-settings @if($errors->has('username')||$errors->has('password')) open @endif><summary>Ubah username &amp; password SAP</summary><form method="post" action="{{ route('sap.credentials',$selected->id) }}" data-pending-form class="sap-registration" data-sap-credentials>
        @csrf
        <h3>Kredensial sumber terpilih</h3>
        <p class="control-caption">Isi username dan password untuk mengganti kredensial {{ $selected->company_db }} · {{ $selected->environment }}. Setelah disimpan, uji koneksi kembali.</p>
        @include('workspace.premium.sap-credential-fields', ['prefix'=>'sap-existing'])
        <div class="control-actions"><button type="submit" class="control-button control-primary" data-pending-label="Menyimpan…">Simpan Kredensial</button></div>
    </form></details>
    <details><summary>Daftarkan source baru</summary>
    @endif
    <form method="post" action="{{ route('sap.create') }}" data-pending-form class="sap-registration" data-sap-register>
        @csrf
        <label>Perusahaan <b>*</b><select name="company_id" required><option value="">Pilih perusahaan nyata</option>@foreach($companies as $company)<option value="{{ $company->id }}" @selected((string)old('company_id')===(string)$company->id)>{{ $company->company_code }} — {{ $company->company_name }}</option>@endforeach</select></label>
        <label>Environment <b>*</b><select name="environment"><option @selected(old('environment','Testing')==='Testing')>Testing</option><option @selected(old('environment')==='Production')>Production</option></select></label>
        <label>CompanyDB <b>*</b><input name="company_db" required maxlength="128" pattern="[A-Za-z0-9_]+" value="{{ old('company_db') }}" autocomplete="off"></label>
        <label>Service Layer URL <b>*</b><input name="base_url" required type="url" maxlength="255" placeholder="https://host-terpercaya:50000/b1s/v2" value="{{ old('base_url') }}" autocomplete="off"></label>
        @include('workspace.premium.sap-credential-fields', ['prefix'=>'sap-new'])
        <div class="control-actions"><button type="submit" class="control-button control-primary" @disabled($companies->isEmpty()) data-pending-label="Mendaftarkan…">Daftarkan Source</button><span class="control-caption">Isi URL Service Layer yang dapat dijangkau dari server FAROS.</span></div>
    </form>
    @if($selected)</details>@endif
@endif
@unless($selected)<p class="control-caption sap-empty-source">Belum ada SAP source terdaftar. Buat perusahaan melalui <a href="{{ route('workspace.show',['module'=>'administration','tab'=>'Company Access']) }}" data-premium-nav>Otorisasi & Audit → Company Access</a> jika belum tersedia.</p>@endunless
@if($tab==='Test Koneksi')<div class="control-policy-notes">Uji membaca metadata dengan session dari CompanyDB yang dikonfigurasi. Isi username dan password di tab Data Source. Uji sukses bukan verifikasi independen identitas atau kelengkapan keuangan.</div>@endif
</x-ui.card>
<x-ui.card title="Sync Read-only berdasarkan periode" icon="sync"><p class="control-caption">Ambil data SAP ke MySQL FAROS sesuai objek dan periode.</p>
@if($selected && !$syncContextMatches)<p class="control-caption" data-sap-global-mismatch>Untuk sinkronisasi, pilih sumber ini pada toolbar atas lalu klik Terapkan Global.</p>@endif
<p class="control-caption" data-sap-period-limit>Maksimal 366 hari antara tanggal awal dan akhir per permintaan. Untuk riwayat lebih panjang, sinkronkan bertahap per bulan atau tahun.</p>
@if($selected)<form method="post" action="{{ route('sap.sync',$selected->id) }}" data-pending-form class="sap-sync-form">@csrf<input type="hidden" name="request_key" value="{{ (string)\Illuminate\Support\Str::uuid() }}">@else<div class="sap-sync-form" role="group" aria-label="Sinkronisasi memerlukan sumber terdaftar">@endif<fieldset @disabled(!$syncContextMatches||!$selected||!$canSync||!$selected->last_test_at||!$selected->is_active||!app(\App\Services\Sap\SapPolicy::class)->environmentEnabled($selected->environment))><legend>Object Scope</legend><div class="sap-object-options">@foreach(config('sap.groups') as $group=>$objects)<label><input type="checkbox" name="groups[]" value="{{ $group }}" @checked(!in_array($group,['Down Payments','Deposits'],true))>{{ $group }}</label>@endforeach</div><div class="sap-dates"><label>Start Date<input type="date" name="period_start" required max="{{ now()->toDateString() }}"></label><label>End Date<input type="date" name="period_end" required max="{{ now()->toDateString() }}"></label></div><label class="sap-mode"><input type="radio" checked disabled>Manual Periode <small>Snapshot sesuai cakupan yang dipilih.</small></label><label class="sap-mode"><input type="radio" disabled>Incremental <small>Belum tersedia; validasi metadata perubahan historis diperlukan. Gunakan rentang periode eksplisit.</small></label><div class="sap-destination"><x-ui.icon name="database"/>MySQL FAROS — snapshot sumber terpilih</div><button type="submit" class="control-button control-primary" data-pending-label="Mengantrekan…"><x-ui.icon name="sync"/>Jalankan Sync Read-only</button></fieldset>@if($selected)</form>@else</div><p class="control-caption">Daftarkan sumber dan uji koneksi sebelum menjalankan sync.</p>@endif
@unless($canSync)<p class="control-caption">Sinkronisasi memerlukan operator dengan hak akses perusahaan.</p>@endunless
</x-ui.card>
</div>
@endif
<div class="sap-lower-grid"><x-ui.card title="Riwayat Sinkronisasi" icon="statement"><x-slot:action><a href="{{ route('workspace.show',['module'=>'sap','tab'=>'Riwayat','source_id'=>$selected?->id]) }}" data-premium-nav class="control-link">Lihat semua →</a></x-slot:action>
<div class="control-scroll"><table class="sap-history"><thead><tr><th>Waktu (WIB)</th><th>Objek / Sumber</th><th>Periode</th><th>Records</th><th>Hasil / Progress</th></tr></thead><tbody>@forelse($runs as $run)<tr @if(in_array($run->status,['queued','running'])) data-sap-run="{{ route('sap.status',$run->id) }}" @endif><td>{{ $run->created_at->timezone('Asia/Jakarta')->format('d M Y H:i') }}<small>{{ substr($run->id,0,8) }}</small></td><td>{{ implode(', ',$run->object_types) }}<small>{{ $run->company_db }} · {{ $run->environment }}</small></td><td>{{ $run->period_start }}<small>{{ $run->period_end }}</small></td><td data-sap-count>{{ $run->fetched_count }}</td><td><span class="control-pill {{ $run->status==='completed'?'yes':($run->status==='failed'?'no':'') }}" data-sap-status>{{ $run->status }}</span><small data-sap-progress>{{ $run->completed_objects }}/{{ count($run->object_types) }} objek</small><small data-sap-error>{{ $run->error_code ? \App\Support\OperationMessage::forCode($run->error_code) : '' }}</small></td></tr>@empty<tr><td colspan="5" class="sap-empty">Belum ada sinkronisasi data bisnis. Uji koneksi tidak membuat snapshot.</td></tr>@endforelse</tbody></table></div><div class="control-pagination">{{ $runs->links() }}</div><p class="control-caption" data-sap-poll-state role="status">{{ $runs->contains(fn($r)=>in_array($r->status,['queued','running']))?'Memantau progres aktual…':'Riwayat sesuai database FAROS.' }}</p></x-ui.card>
<aside class="sap-policy-panels"><section><x-ui.icon name="shield"/><div><h2>Kebijakan Read-only</h2><p>Objek bisnis hanya GET. POST diizinkan tepat pada Login/Logout. Nested path, batch, SQL dan redirect ditolak.</p></div></section><section><x-ui.icon name="layers"/><div><h2>Aturan Identitas Source</h2><p>Perusahaan, source, environment dan CompanyDB terpisah. Resync mempertahankan snapshot lama; cakupan rekonsiliasi internal harus dibuktikan.</p></div></section><section><x-ui.icon name="info"/><div><h2>Testing & Production Terpisah</h2><p>Pengaturan dan hasil uji koneksi mengikuti sumber terpilih. @if(app(\App\Services\Sap\SapPolicy::class)->environmentEnabled('Production'))Production diizinkan secara read-only. Aktifkan sumber, uji koneksi, lalu sinkronkan periode yang dipilih. @if(app(\App\Services\Sap\SapPolicy::class)->allowsUnverifiedTls('Production'))Pengaturan verifikasi sertifikat mengikuti sumber terpilih dan tercatat di audit.@else Verifikasi sertifikat TLS wajib aktif.@endif
@else
Production belum diaktifkan pada konfigurasi server.
@endif</p></div></section></aside></div>
</div>
@endsection
