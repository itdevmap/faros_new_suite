@php
$inboxRows = $selectedEvidence ? array_slice($selectedEvidence['rows'],0,5) : (!$operational ? array_slice($statementPage['example_rows'],0,5) : []);
$inboxQuery = array_filter(['module'=>'statements','tab'=>'Review & Approval','import_id'=>$selectedImport?->id]);
@endphp
<div class="canonical-inbox-grid" data-canonical-workspace="statement-inbox">
<x-ui.card :title="$operational ? 'Dokumen Masuk' : 'Email Inbox & Dokumen Masuk'" icon="statement">
    <p class="control-caption">{{ $statementPage['description'] }}</p>
    <form method="get" class="canonical-inbox-filter" aria-label="Filter dokumen inbox">
        <input type="hidden" name="tab" value="Email Inbox">
        <label>Cari ID dokumen<input type="search" name="q" value="{{ request('q') }}" maxlength="36" placeholder="Awalan ID dokumen" pattern="[A-Za-z0-9-]*"></label>
        <label>Asal<select name="origin"><option value="">Semua asal</option><option value="gmail" @selected(request('origin')==='gmail')>Gmail</option><option value="manual" @selected(request('origin')==='manual')>Upload manual</option></select></label>
        <label>Status<select name="status"><option value="">Semua status</option>@foreach(['quarantined'=>'Karantina','ready'=>'Siap diparsing','rejected'=>'Ditolak'] as $key=>$label)<option value="{{ $key }}" @selected(request('status')===$key)>{{ $label }}</option>@endforeach</select></label>
        <button class="control-button" type="submit">Filter</button>
        <a class="control-link" data-premium-nav href="{{ route('workspace.show',['module'=>'statements','tab'=>'Email Inbox']) }}">Reset</a>
    </form>
    <div class="control-scroll"><table><thead><tr><th>Diterima / Asal</th><th>Dokumen</th><th>Format / Status</th></tr></thead><tbody>@forelse($statementPage['messages'] as $message)<tr @if($selectedImport?->id===$message['id']) class="canonical-selected-row" aria-selected="true" @endif><td>{{ $message['received'] }}<small>{{ $message['sender'] }}</small></td><td><a class="control-link" data-premium-nav href="{{ $message['url'] }}">{{ $message['subject'] }}</a></td><td>{{ $message['format'] }}<small>{{ $message['status'] }}</small></td></tr>@empty<tr><td colspan="3" class="ops-empty">Belum ada email atau dokumen sesuai filter dalam sumber ini.</td></tr>@endforelse</tbody></table></div>
    <div class="control-pagination">{{ $imports->links() }}</div>
</x-ui.card>
<x-ui.card title="Detail Dokumen & Lampiran" icon="layers">
    <p class="ops-note">Pilih dokumen untuk melihat bukti dan sumber aslinya. Dokumen tetap di karantina sampai scanner berhasil.</p>
    @if($selectedImport)
    <dl class="ops-source-facts"><dt>Dokumen</dt><dd>#{{ substr($selectedImport->id,0,8) }} · {{ strtoupper($selectedImport->format) }}</dd><dt>Keamanan</dt><dd>{{ $selectedImport->scan_status }}</dd><dt>Checksum sumber</dt><dd><code>{{ substr($selectedImport->checksum,0,16) }}</code></dd></dl>
    <section class="canonical-attachment"><strong>{{ $selectedImport->original_filename }}</strong><span>{{ number_format($selectedImport->size_bytes/1024,1) }} KB · {{ strtoupper($selectedImport->format) }}</span>@if($selectedImport->scan_status==='clean')<a class="control-link" href="{{ route('intake.download',$selectedImport->id) }}">Download asli privat</a>@endif</section>
    @else<p class="ops-empty">Belum ada dokumen privat terpilih. Data contoh tidak mempunyai file bank operasional.</p>@endif
    <h3>Preview Dokumen</h3>
    @if($selectedImport?->format==='pdf' && $selectedImport->scan_status==='clean')
    <div class="ops-pdf-preview" data-private-preview><p role="status" data-preview-loading>Memuat halaman sumber...</p><img src="{{ route('parsing.preview',['import'=>$selectedImport->id,'page'=>1]) }}" alt="Halaman pertama dokumen terpilih" data-private-pdf-image><p role="alert" data-preview-error hidden>Preview belum tersedia. Gunakan download asli atau buka pemeriksaan dokumen.</p></div>
    @else<div class="canonical-document-empty" role="status">{{ $selectedImport?'Preview halaman tersedia untuk PDF bersih. CSV/XLSX dibuka melalui Mapping.':'Pilih dokumen; preview privat muncul setelah pemeriksaan keamanan.' }}</div>@endif
    <a class="control-button" data-premium-nav href="{{ route('workspace.show',$inboxQuery) }}">Buka Bukti, Parsing &amp; Approval</a>
</x-ui.card>
<x-ui.card title="Hasil Pembacaan & Tindakan" icon="search">
    <p class="control-caption">Hasil hanya berasal dari bukti yang tersedia; confidence yang tidak dihasilkan engine tidak dibuat.</p>
    @if($selectedEvidence)<p class="control-pill">{{ $selectedEvidence['validation']['validated']?'Validasi sumber lulus':'Perlu pemeriksaan' }}</p><p>{{ count($selectedEvidence['rows']) }} baris dari hasil parsing terverifikasi.</p>
    @elseif($statementPage['document'])<p class="control-pill">Contoh ekstraksi · bukan validasi finansial</p><dl class="ops-source-facts"><dt>Bank</dt><dd>{{ $statementPage['document']['bank']??'Belum tersedia' }}</dd><dt>Periode</dt><dd>{{ $statementPage['document']['period']??'Belum tersedia' }}</dd></dl>
    @else<p class="ops-empty">Belum ada hasil pembacaan. Upload/ambil lampiran, tunggu scan bersih, kemudian buka hasil parsing.</p>@endif
    <h3>Preview Hasil Ekstraksi Transaksi</h3>
    <div class="control-scroll"><table data-inbox-extraction><thead><tr><th>Tanggal</th><th>Keterangan</th><th>Kredit</th><th>Debit</th><th>Saldo</th></tr></thead><tbody>@forelse($inboxRows as $row)<tr><td>{{ $row['date']??'Belum tersedia' }}</td><td>{{ $row['description'] }}</td><td>{{ $row['credit']??'Belum tersedia' }}</td><td>{{ $row['debit']??'Belum tersedia' }}</td><td>{{ $row['balance']??'Belum tersedia' }}</td></tr>@empty<tr><td colspan="5" class="ops-empty">Belum ada ekstraksi yang dapat ditampilkan.</td></tr>@endforelse</tbody></table></div>
    @if($parseError)<p class="control-feedback error" role="alert">{{ $parseError }}</p>@endif
    <div class="control-actions">
        @foreach(['PDF OCR Review'=>'Review OCR','Spreadsheet Mapping'=>'CSV / Excel Mapping','Review & Approval'=>'Validasi & Approval'] as $target=>$label)
            @if(in_array($target, $definition['inbox_tools'], true) || in_array($target, $definition['tabs'], true))
                <a class="control-button" data-premium-nav href="{{ route('workspace.show',array_filter(['module'=>'statements','tab'=>$target,'import_id'=>$selectedImport?->id])) }}">{{ $label }}</a>
            @endif
        @endforeach
    </div>
</x-ui.card></div>
