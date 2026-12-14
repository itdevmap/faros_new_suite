@extends('layouts.dashboard-v3')
@section('title', $definition['tab_labels'][$tab] ?? $definition['label'])
@section('content')
<div data-canonical-page="statements" data-page-contract="faros.statements.v3.1">
<section class="v3-page-header ops-heading">
    <span class="v3-page-symbol" aria-hidden="true"><x-ui.icon name="statement" :size="34"/></span>
    <div class="v3-heading-copy">
        <h1>{{ $definition['label'] }}</h1>
        <x-ui.workspace-heading-info>
            <p>Upload privat, Gmail OAuth, pemeriksaan dokumen dan jejak asal.</p>
            <span class="control-data-label">{{ $statementPage['label'] }} <span>· {{ $statementPage['note'] }}</span></span>
        </x-ui.workspace-heading-info>
    </div>
    <img class="v3-skyline" src="{{ asset('images/v3-skyline.svg') }}" alt="" aria-hidden="true">
    <button type="button" class="v3-refresh" data-refresh-preview aria-label="Muat ulang data operasional"><x-ui.icon name="sync" :size="18"/></button>
</section>
<x-ui.operational-kpis :items="[
 ['title'=>'Email Terhubung','value'=>($activeGmailCount ?? 0).' mailbox','icon'=>'statement','note'=>'Mailbox aktif dalam sumber terpilih'],
 ['title'=>'Berkas Masuk','value'=>$imports->total().' berkas','icon'=>'search','tone'=>'amber','note'=>'Total sesuai filter dan hak akses'],
 ['title'=>'Rekening Bank','value'=>(isset($accountPage)?$accountPage->total():$accounts->count()).' rekening','icon'=>'layers','note'=>'Rekening dalam sumber terpilih'],
 ['title'=>'Persetujuan Dokumen','value'=>isset($selectedWorkflow)?match($selectedWorkflow['state']){'approved'=>'Disetujui','reviewed'=>'Sudah direview','submitted'=>'Menunggu review','changes_requested'=>'Perlu perbaikan',default=>'Belum disetujui'}:(collect($workflowHistory??[])->where('state','approved')->count().' disetujui'),'icon'=>'check','note'=>isset($selectedWorkflow)?'Status dokumen terpilih':'Dokumen pada halaman ini; sesuai filter']
]"/>
@include('workspace.pages.statement-tabs')
@if(session('status'))<p class="control-feedback" role="status">{{ session('status') }}</p>@endif
@if(session('control_error'))<p class="control-feedback error" role="alert">{{ session('control_error') }}</p>@endif
@if($errors->any())<div class="control-feedback error" role="alert">Belum disimpan.<ul>@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>@endif

@if($tab !== 'Upload Manual')
    <p class="ops-note">Dokumen baru masuk karantina sampai scanner malware berhasil. Siap diparsing belum berarti disetujui atau matched dengan SAP.</p>
@endif
@if($tab==='Upload Manual')
@include('workspace.pages.statement-upload-form')
@elseif($tab==='Email Inbox')
@if($operational)
@include('workspace.pages.gmail-inbox-messages')
@include('workspace.pages.gmail-connections')
@endif
@include('workspace.pages.statement-inbox')
<details id="mailbox-settings" class="canonical-settings"><summary>Pengaturan mailbox & riwayat pengambilan</summary>
<div class="ops-grid"><x-ui.card title="Gmail OAuth — Read-only" icon="shield"><p class="ops-note">{{ app(\App\Services\Gmail\GmailOAuth::class)->configured()?'Konfigurasi OAuth tersedia. Hubungkan mailbox melalui consent Google.':'OAuth belum dikonfigurasi. Admin perlu menyiapkan client Google dan redirect URI pada server.' }}</p>@forelse($connections as $c)<section class="ops-mailbox"><h3>Mailbox #{{ substr($c->id,0,8) }} · rekening #{{ $c->bank_account_id }}</h3><span class="control-pill {{ $c->is_active?'yes':'' }}">{{ $c->is_active?'Terhubung readonly':'Belum terhubung' }}</span><p class="control-caption">{{ $c->environment }} · Jadwal {{ $c->schedule_enabled?'aktif':'nonaktif' }} · Terakhir fetch {{ $c->last_fetch_at?->timezone('Asia/Jakarta')->format('d M Y H:i') ?? 'belum ada' }}</p>@if($emailAdmin)<div class="control-actions"><form method="post" action="{{ route('gmail.authorize',$c->id) }}" data-pending-form>@csrf<button type="submit" class="control-button" @disabled(!app(\App\Services\Gmail\GmailOAuth::class)->configured()) data-pending-label="Membuka Google…">Hubungkan / Consent Ulang</button></form><form method="post" action="{{ route('gmail.disconnect',$c->id) }}" data-pending-form>@csrf<button type="submit" class="control-button" @disabled(!$c->is_active) data-pending-label="Memutuskan…">Putuskan Lokal</button></form></div>@endif @if(in_array($c->company_id,$uploadIds,true))<form method="post" action="{{ route('gmail.fetch',$c->id) }}" data-pending-form class="control-form">@csrf<input type="hidden" name="request_key" value="{{ (string)\Illuminate\Support\Str::uuid() }}"><label>Dari<input type="date" name="period_start" required max="{{ now()->toDateString() }}"></label><label>Sampai<input type="date" name="period_end" required max="{{ now()->toDateString() }}"></label><button type="submit" class="control-button control-primary" @disabled(!$c->is_active) data-pending-label="Mengantrekan…">Ambil Lampiran</button></form><form method="post" action="{{ route('gmail.schedule',$c->id) }}" data-pending-form>@csrf<input type="hidden" name="enabled" value="{{ $c->schedule_enabled?0:1 }}"><button type="submit" class="control-button" @disabled(!$c->is_active) data-pending-label="Menyimpan…">{{ $c->schedule_enabled?'Nonaktifkan':'Aktifkan' }} Jadwal Per Jam</button></form>@endif</section>@empty<p class="ops-empty">Belum ada mailbox Gmail terdaftar. Tidak ada email atau lampiran contoh di mode operasional.</p>@endforelse</x-ui.card>
<x-ui.card title="Pengaturan Mailbox" icon="users">@if($emailAdmin)<form method="post" action="{{ route('gmail.create') }}" data-pending-form class="control-form">@csrf<label>Akun bank<select name="bank_account_id" required><option value="">Pilih rekening nyata</option>@foreach($accounts->where('is_active',true) as $a)<option value="{{ $a->id }}">#{{ $a->id }} · {{ $a->bank_code }} · ••••{{ $a->last_six }} · {{ $a->environment }}</option>@endforeach</select></label><label>Alamat mailbox Gmail<input name="mailbox_address" type="email" required autocomplete="off"></label><label class="ops-wide">Pengirim bank yang diizinkan<textarea name="allowed_senders" rows="3" required placeholder="Satu alamat email per baris"></textarea></label><button type="submit" class="control-button control-primary" @disabled($accounts->isEmpty()) data-pending-label="Mendaftarkan…">Daftarkan Mailbox</button></form>@else<p class="ops-empty">Konfigurasi memerlukan permission admin.email.</p>@endif<p class="ops-note">FAROS hanya membaca pesan/lampiran. Pengirim dan autentikasi email diperiksa; isi rekening tetap perlu validasi independen. Tidak ada kirim, hapus, atau tandai-baca email.</p></x-ui.card></div>
</details>
@elseif(in_array($tab,['PDF OCR Review','Spreadsheet Mapping','Review & Approval'],true))
@include('workspace.operations.statement-review')
@else
@include('workspace.operations.import-scan-history')
@endif
@if($fetchRuns->isNotEmpty())<x-ui.card title="Riwayat Pengambilan Gmail" icon="clock"><div class="control-scroll"><table><thead><tr><th>Run</th><th>Periode</th><th>Hasil</th><th>Dokumen Baru</th></tr></thead><tbody>@foreach($fetchRuns as $run)<tr @if(in_array($run->status,['queued','running'])) data-ops-job="{{ route('gmail.status',$run->id) }}" @endif><td>{{ substr($run->id,0,8) }}</td><td>{{ $run->period_start }} — {{ $run->period_end }}</td><td><span data-ops-status>{{ \App\Support\OperationMessage::status($run->status) }}</span><small data-ops-progress>{{ $run->processed_count }} pesan diperiksa</small><small data-ops-error data-error-code="{{ $run->error_code }}">{{ \App\Support\OperationMessage::forCode($run->error_code) }}</small></td><td>{{ $run->imported_count }}</td></tr>@endforeach</tbody></table></div></x-ui.card>@endif
<p role="status" data-ops-poll-state class="control-caption"></p>
</div>
@endsection
