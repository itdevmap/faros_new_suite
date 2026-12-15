@if($selectedEvidence['result']['metadata']['synthetic']??false)<p class="control-feedback" role="note"><strong>SKENARIO SINTETIS TESTING</strong> · Hasil untuk uji lokal, bukan bukti bank live. Review tidak boleh menganggap hasil test sebagai data produksi.</p>@endif
<div class="ops-parse-context">
    <form method="get" class="control-filter">
        <input type="hidden" name="mode" value="operational"><input type="hidden" name="tab" value="{{ $tab }}"><input type="hidden" name="environment" value="{{ $environment }}">
        <label>Dokumen sumber<select name="import_id"><option value="">Pilih dokumen dalam scope</option>@foreach($parseDocuments as $document)<option value="{{ $document->id }}" @selected($selectedImport?->id===$document->id)>#{{ substr($document->id,0,8) }} · {{ strtoupper($document->format) }} · rekening #{{ $document->bank_account_id }} · {{ $document->scan_status }}</option>@endforeach</select></label>
        <button class="control-button" type="submit">Buka Dokumen</button>
    </form>
</div>
@if($parseError)<p class="control-feedback error" role="alert">{{ $parseError }}</p>@endif
@include('workspace.operations.workflow-status',['workflow'=>$selectedWorkflow??null,'compact'=>false])
<div class="ops-parser-grid">
<x-ui.card :title="$tab==='Spreadsheet Mapping'?'Mapping & Parsing':'Dokumen Sumber & OCR'" icon="statement">
    @if($selectedImport)
    <p class="ops-note">Dokumen #{{ substr($selectedImport->id,0,8) }} · {{ strtoupper($selectedImport->format) }} · {{ $selectedImport->environment }} · SHA {{ substr($selectedImport->checksum,0,16) }}…</p>
    @if($selectedImport->scan_status==='clean')<a class="control-link" href="{{ route('intake.download',$selectedImport->id) }}">Download dokumen asli privat</a>@else<p class="control-feedback error">Dokumen masih dikarantina/ditolak. Parsing dan preview memerlukan scanner yang berhasil.</p>@endif
    @if($selectedImport->format==='pdf'&&$selectedImport->scan_status==='clean')
    <div class="ops-pdf-preview" data-private-preview>
        <p role="status" data-preview-loading>Memuat gambar halaman dari dokumen asli…</p>
        <img src="{{ route('parsing.preview',['import'=>$selectedImport->id,'page'=>$pdfPage]) }}" alt="Halaman {{ $pdfPage }} dari dokumen sumber terpilih" data-private-pdf-image>
        <p role="alert" data-preview-error hidden>Gambar belum dapat dimuat. Periksa source atau gunakan download dokumen asli.</p>
    </div>
    <form method="get" class="control-filter"><input type="hidden" name="mode" value="operational"><input type="hidden" name="environment" value="{{ $environment }}"><input type="hidden" name="tab" value="{{ $tab }}"><input type="hidden" name="import_id" value="{{ $selectedImport->id }}"><label>Halaman<input type="number" name="pdf_page" min="1" max="{{ $selectedEvidence['result']['pages']??50 }}" value="{{ $pdfPage }}"></label><button class="control-button" type="submit">Lihat Halaman</button></form>
    @endif
    @if($parseRuns->first())<div data-progress-only @if(in_array($parseRuns->first()->status,['queued','running'])) data-ops-job="{{ route('parsing.status',$parseRuns->first()->id) }}" @endif>@include('workspace.operations.parse-progress',['progressRun'=>$parseRuns->first()])</div>@endif
    @if(in_array($selectedImport->format,['csv','xlsx','xls'],true))
    <p class="ops-note">Sistem mengenali kolom, pemisah, format tanggal/angka dan DB/CR dari dokumen. Periksa preview sebelum review; Jika parsing dan seluruh pemeriksaan wajib mencapai 100%, sistem mengajukan review otomatis. Approval keuangan tetap terpisah.</p>
    <form method="post" action="{{ route('parsing.request',$selectedImport->id) }}" data-pending-form class="control-form">@csrf
        <input type="hidden" name="request_key" value="{{ (string)\Illuminate\Support\Str::uuid() }}"><input type="hidden" name="mapping[mode]" value="auto">
        @if(isset($parseRuns->first()?->mapping['layout']))
        <input type="hidden" name="mapping[layout]" value="{{ $parseRuns->first()->mapping['layout'] }}"><input type="hidden" name="mapping[layout_confirmed]" value="1">
        <p class="control-caption">Mapping MAYBANK tanpa header yang sudah dikonfirmasi digunakan kembali untuk dokumen ini dan dicatat pada attempt baru.</p>
        @endif
        @if(isset($parseRuns->first()?->mapping['period']))
        @foreach(['start','end'] as $periodField)<input type="hidden" name="mapping[period][{{ $periodField }}]" value="{{ $parseRuns->first()->mapping['period'][$periodField] }}">@endforeach
        <input type="hidden" name="mapping[period][confirmed]" value="1">
        <p class="control-caption">Periode unduhan yang sudah dikonfirmasi digunakan kembali dan dicatat pada attempt baru.</p>
        @endif
        @if(in_array($selectedImport->format,['xlsx','xls'],true))<label>Worksheet Excel (nomor tab)<input type="number" name="mapping[sheet]" min="1" max="20" value="{{ $parseRuns->first()?->mapping['sheet']??1 }}" required></label>@endif
        <label>Urutan tanggal {{ strtoupper($selectedImport->format) }}<select name="mapping[date_order]"><option value="auto" @selected(($parseRuns->first()?->mapping['date_order']??config('parsing.default_date_order','auto'))==='auto')>Otomatis jika tidak ambigu</option><option value="dmy" @selected(($parseRuns->first()?->mapping['date_order']??config('parsing.default_date_order','auto'))==='dmy')>Hari / Bulan / Tahun (DD/MM/YYYY)</option><option value="mdy" @selected(($parseRuns->first()?->mapping['date_order']??config('parsing.default_date_order','auto'))==='mdy')>Bulan / Hari / Tahun (MM/DD/YYYY)</option><option value="ymd" @selected(($parseRuns->first()?->mapping['date_order']??config('parsing.default_date_order','auto'))==='ymd')>Tahun / Bulan / Hari (YYYY-MM-DD)</option></select></label>
        <p class="control-caption">Pilih urutan yang dikonfirmasi dari sumber jika tanggal ambigu. Pilihan dicatat pada riwayat parsing; nilai rekening, periode dan saldo tetap diperiksa.</p>
        <button type="submit" class="control-button control-primary" data-pending-label="Mengenali dokumen..." @disabled(!$canParse||$selectedImport->scan_status!=='clean'||$selectedStatement?->status==='approved')>Baca {{ in_array($selectedImport->format,['xlsx','xls'],true)?'Excel':'CSV' }} Otomatis & Tampilkan Preview</button>
    </form>
    @if($selectedImport->format==='csv' && ($accounts??collect())->firstWhere('id',$selectedImport->bank_account_id)?->bank_code==='MAYBANK' && !isset($parseRuns->first()?->mapping['layout']))
    <details class="ops-details" @if($parseRuns->first()?->error_code==='PARSER_MAPPING_REQUIRED') open @endif data-maybank-layout>
        <summary>CSV MAYBANK tanpa judul kolom</summary>
        <p class="ops-note">Format 23 kolom memerlukan konfirmasi arti kolom dari rekening koran atau tampilan M2E. Mapping tidak ditetapkan dari nominal saja. Dokumen asli tetap tersimpan; sistem tetap memeriksa rekening, periode, mata uang dan seluruh persamaan saldo.</p>
        <form method="post" action="{{ route('parsing.request',$selectedImport->id) }}" data-pending-form class="control-form">@csrf
            <input type="hidden" name="request_key" value="{{ (string)\Illuminate\Support\Str::uuid() }}"><input type="hidden" name="mapping[mode]" value="auto"><input type="hidden" name="mapping[layout]" value="maybank_23_v1">
            <p class="control-caption">Urutan kolom (dihitung dari 1): rekening 1, mata uang 4, periode 5–6, saldo awal/akhir 9–10, tanggal transaksi 13, uraian 15, debit/kredit 17–18, saldo berjalan 23.</p>
            <label><input type="checkbox" name="mapping[layout_confirmed]" value="1" required> Saya memastikan arti kolom ini sesuai dokumen MAYBANK saya.</label>
            <button type="submit" class="control-button control-primary" data-pending-label="Memeriksa layout MAYBANK..." @disabled(!$canParse||$selectedImport->scan_status!=='clean'||$selectedStatement?->status==='approved')>Konfirmasi Mapping &amp; Proses MAYBANK</button>
        </form>
    </details>
    @endif
    @if(in_array($selectedImport->format,['csv','xlsx','xls'],true) && $selectedStatement && $selectedEvidence && ($selectedEvidence['result']['metadata']['period_start']===null || isset($selectedEvidence['result']['period_confirmation'])))
    <details class="ops-details" id="csv-period-confirmation" @if($selectedStatement->period_start===null) open @endif>
        <summary>Konfirmasi periode unduhan bank</summary>
        <p class="ops-note">Dokumen ini tidak mencantumkan rentang periode laporan lengkap. Isi tanggal awal dan akhir yang dipilih saat mengunduh dari bank. Sistem memeriksa seluruh tanggal transaksi dan saldo terhadap periode ini; tanggal tidak diisi dari transaksi pertama/terakhir.</p>
        <form method="post" action="{{ route('parsing.request',$selectedImport->id) }}" class="control-form" data-pending-form data-csv-period-confirmation>@csrf
            <input type="hidden" name="request_key" value="{{ (string)\Illuminate\Support\Str::uuid() }}">
            <input type="hidden" name="mapping[mode]" value="auto">
            <input type="hidden" name="mapping[date_order]" value="{{ $parseRuns->first()?->mapping['date_order']??config('parsing.default_date_order','auto') }}">
            <label>Tanggal awal unduhan<input type="date" name="mapping[period][start]" value="{{ old('mapping.period.start',$selectedEvidence['result']['period_confirmation']['start']??'') }}" max="{{ now('Asia/Jakarta')->toDateString() }}" required></label>
            <label>Tanggal akhir unduhan<input type="date" name="mapping[period][end]" value="{{ old('mapping.period.end',$selectedEvidence['result']['period_confirmation']['end']??'') }}" max="{{ now('Asia/Jakarta')->toDateString() }}" required></label>
            <label class="ops-period-consent"><input type="checkbox" name="mapping[period][confirmed]" value="1" required> Saya memastikan periode ini sesuai pilihan unduhan bank.</label>
            <button type="submit" class="control-button control-primary" data-pending-label="Memvalidasi ulang..." @disabled(!$canParse||$selectedImport->scan_status!=='clean'||$selectedStatement->status==='approved')>Simpan Periode & Validasi Ulang</button>
        </form>
        <p class="control-caption">Konfirmasi tercatat sebagai bukti tambahan beserta pengguna dan waktu. Dokumen asli tetap utuh; review dan approval tetap terpisah.</p>
    </details>
    @endif
    @if($selectedEvidence['result']['auto_mapping']??null)<p class="control-feedback" role="status">Kolom {{ in_array($selectedImport->format,['xlsx','xls'],true)?'Excel':'CSV' }} berhasil dikenali otomatis. {{ count($selectedEvidence['rows']) }} baris terbaca. Periksa preview dan hasil validasi di bawah sebelum melanjutkan.</p>
    <p class="ops-note">Pemisah: {{ ['comma'=>'koma','semicolon'=>'titik koma','tab'=>'tab','worksheet'=>'worksheet Excel'][$selectedEvidence['result']['auto_mapping']['delimiter']] }}. @if($selectedEvidence['result']['auto_mapping']['combined_amount'])Nominal DB dibaca sebagai debit dan CR sebagai kredit.@endif @if($selectedEvidence['result']['auto_mapping']['year_from_source_period'])Tahun tanggal diambil dari periode pada dokumen sumber.@endif</p>@endif
    @endif
    <details class="ops-details" @if(!$selectedStatement&&!in_array($selectedImport->format,['csv','xlsx','xls'],true)) open @endif><summary>Pengaturan lanjutan: mapping manual (jika diperlukan)</summary>
    <form method="post" action="{{ route('parsing.request',$selectedImport->id) }}" data-pending-form class="control-form">@csrf
        <input type="hidden" name="request_key" value="{{ (string)\Illuminate\Support\Str::uuid() }}"><input type="hidden" name="mapping[mode]" value="manual">
        <label>Delimiter CSV<select name="mapping[delimiter]"><option value="comma">Koma</option><option value="semicolon">Titik koma</option><option value="tab">Tab</option></select></label>
        <label>Format tanggal<select name="mapping[date_format]"><option value="Y-m-d">YYYY-MM-DD</option><option value="d/m/Y">DD/MM/YYYY</option><option value="m/d/Y">MM/DD/YYYY</option><option value="d-m-Y">DD-MM-YYYY</option><option value="excel">Excel serial date</option></select></label>
        <label>Format angka<select name="mapping[amount_locale]"><option value="plain">1234.56 (tanpa ribuan)</option><option value="id">1.234,56 (Indonesia)</option><option value="international">1,234.56 (internasional)</option></select></label>
        <label>Urutan sumber<select name="mapping[order]"><option value="ascending">Terlama → terbaru</option><option value="descending">Terbaru → terlama</option></select></label>
        <label>Sheet Excel<input type="number" name="mapping[sheet]" min="1" max="20" value="1"></label>
        <label>Mode PDF<select name="mapping[pdf_mode]"><option value="auto">Text layer, OCR jika diperlukan</option><option value="ocr">OCR seluruh halaman</option></select></label>
        @foreach(['date'=>'Tanggal','reference'=>'Referensi','description'=>'Deskripsi','debit'=>'Debit','credit'=>'Kredit','balance'=>'Saldo','native_id'=>'ID transaksi bank (opsional)'] as $key=>$label)<label>Header {{ $label }}<input name="mapping[columns][{{ $key }}]" maxlength="80" placeholder="Otomatis dari header sumber"></label>@endforeach
        <button type="submit" class="control-button control-primary" @disabled(!$canParse||$selectedImport->scan_status!=='clean'||$selectedStatement?->status==='approved') data-pending-label="Mengantrekan…">Jalankan Parsing</button>
    </form><p class="control-caption">Mapping membaca source, tidak menetapkan bukti verified. Header rekening, mata uang, saldo awal/akhir harus ada dalam dokumen. Untuk CSV atau Excel tanpa periode, gunakan konfirmasi periode unduhan yang tercatat di atas. Layout PDF yang belum dikenali tetap perlu perbaikan, bukan dianggap lengkap.</p></details>
    @else<p class="ops-empty">Belum ada dokumen dalam scope. Upload dokumen dan selesaikan pemeriksaan malware untuk memulai parsing.</p>@endif
</x-ui.card>
<x-ui.card title="Validasi Sumber & Pemisahan Tugas" icon="shield">
    @if($selectedStatement&&$selectedEvidence)
    @php($uploadPeriod=$selectedEvidence['result']['upload_period']??null)
    @if($uploadPeriod)
    <p class="control-feedback {{ $uploadPeriod['conflict']?'error':'' }}" data-upload-period-summary><strong>Periode upload: {{ $uploadPeriod['start'] }} &mdash; {{ $uploadPeriod['end'] }}</strong><br>Periode pilihan pengguna &middot; versi {{ $uploadPeriod['version'] }} &middot; tersimpan di audit.</p>
    <p class="ops-note" data-source-file-period>Periode asli file: {{ $uploadPeriod['source_period']['start']??'Tidak tercantum lengkap' }} &mdash; {{ $uploadPeriod['source_period']['end']??'Tidak tercantum lengkap' }}.</p>
    @if($uploadPeriod['conflict'])<p class="control-feedback error" role="alert" data-upload-period-conflict>Periode upload berbeda dari cakupan file. Validasi periode ditahan; dokumen asli dan periode sumber tetap disimpan. Periksa pilihan unduhan sebelum melanjutkan.</p>@endif
    @endif
    <p><span class="control-pill {{ $selectedEvidence['validation']['validated']?'yes':'' }}">{{ $selectedEvidence['validation']['validated']?'Validasi struktur & saldo lulus':'Bukti sumber belum lengkap' }}</span> <span class="control-pill">{{ \App\Support\OperationMessage::status($selectedStatement->status) }}</span></p>
    <dl class="ops-source-facts"><dt>Bank</dt><dd data-statement-review-bank>{{ $selectedEvidence['account']->bank_code }}</dd><dt>Rekening</dt><dd data-statement-review-account>••••{{ $selectedEvidence['account']->last_six }} · {{ $selectedEvidence['account']->currency_code }}</dd><dt>{{ $uploadPeriod?'Periode validasi':'Periode' }}</dt><dd>{{ $selectedStatement->period_start??'Belum tersedia' }} — {{ $selectedStatement->period_end??'Belum tersedia' }}</dd><dt>Saldo awal / akhir</dt><dd>{{ $selectedStatement->opening_balance??'Belum tersedia' }} / {{ $selectedStatement->closing_balance??'Belum tersedia' }}</dd><dt>Mesin</dt><dd>{{ $selectedEvidence['result']['engine'] }}</dd><dt>Confidence OCR</dt><dd>Tidak tersedia · review independen wajib</dd><dt>Versi / baris / halaman</dt><dd>{{ $selectedStatement->version }} / {{ count($selectedEvidence['rows']) }} / {{ $selectedEvidence['result']['pages'] }}</dd></dl>
    @if(isset($selectedEvidence['result']['period_confirmation']))<p class="control-feedback" data-period-provenance>Periode {{ $selectedStatement->period_start }} ? {{ $selectedStatement->period_end }} berasal dari konfirmasi pilihan unduhan bank. Konfirmasi tersimpan pada riwayat audit; bukan header yang terbaca dari dokumen.</p>@endif
    @if(($selectedEvidence['validation']['checks']['account_identity']??false) && ($selectedEvidence['result']['metadata']['account']??null)!==strtoupper($selectedEvidence['account']->account_number))
    <p class="control-feedback" data-account-identity-confirmation>Perbedaan nol di depan nomor rekening telah dikonfirmasi untuk sumber ini dan dicatat dalam audit. Nomor pada dokumen asli dan master rekening tetap dipertahankan.</p>
    @endif
    @include('workspace.operations.derived-balances', ['balanceDerivation' => $selectedEvidence['result']['balance_derivation']??null])
    @if(($selectedEvidence['result']['auto_mapping']['layout']??null)==='maybank_23_v1')<p class="control-feedback" data-layout-provenance>CSV MAYBANK tanpa header dibaca menggunakan mapping yang dikonfirmasi pengguna dan tercatat pada audit dokumen ini. Saldo dan seluruh transaksi tetap diperiksa terhadap sumber asli.</p>@endif
    <ul class="ops-source-checks">@foreach($selectedEvidence['validation']['checks'] as $check=>$valid)<li><span class="control-pill {{ $valid?'yes':'no' }}">{{ $valid?'Lulus':'Periksa' }}</span>{{ ['account_identity'=>'Identitas rekening dari header asli','currency'=>'Mata uang sumber','period'=>'Periode sumber & cut-off','opening'=>'Saldo awal tersedia','closing'=>'Saldo akhir tersedia','source_headers'=>'Header tidak ambigu','source_environment'=>'Lingkungan data sesuai','all_rows_read'=>'Seluruh baris terbaca','pages_complete'=>'Seluruh halaman tersedia','row_values'=>'Tanggal & nilai transaksi valid','running_balance'=>'Saldo berjalan konsisten','closing_equation'=>'Saldo akhir sesuai mutasi','unique_transactions'=>'Tidak ada transaksi ambigu/duplikat'][$check]??$check }}</li>@endforeach</ul>
    @if($selectedStatement->status!=='approved' && $selectedStatement->status!=='superseded')
    <div class="control-actions ops-approval-actions">
        @foreach(['submit'=>'Submit Review','review'=>'Review Bukti','return'=>'Kembalikan ke Maker','approve'=>'Approve for Reconciliation'] as $action=>$label)
        <form method="post" action="{{ route('statement.'.$action,$selectedStatement->id) }}" data-pending-form>@csrf<input type="hidden" name="version" value="{{ $selectedStatement->version }}"><button type="submit" class="control-button {{ $action==='approve'?'control-primary':'' }}" @disabled(!($actionAbilities[$action]??false)) data-pending-label="Memproses…">{{ $label }}</button></form>
        @endforeach
    </div>
    @endif
    @if(app(\App\Services\TestingWorkflowAccess::class)->allows(auth()->user(), $selectedStatement->environment, $selectedStatement->company_id))
    <p class="control-caption" role="status">Mode uji satu akun aktif (Testing). Anda dapat Review Bukti, lalu Approve for Reconciliation tanpa berganti akun. Setiap tahap tetap diperiksa dan dicatat; ini tidak menulis ke SAP.</p>
    @endif
    <p class="control-caption">Pemisahan maker, reviewer, dan approver berlaku kecuali mode uji satu akun diaktifkan untuk data Testing. Approval memerlukan bukti sumber valid dan versi terbaru. Ini bukan Bank Matched, pelunasan AR/AP, atau verified saldo cut-off Working Capital.</p>
    @elseif($selectedStatement)<p class="ops-empty">Integritas bukti belum dapat dipastikan. Tindakan finansial diblokir sampai sumber diperbaiki.</p>
    @else<p class="ops-empty">Hasil validasi akan muncul setelah parser selesai. Tidak ada angka atau status approval contoh.</p>@endif
</x-ui.card>
</div>
<x-ui.card title="Hasil Parsing & Koreksi" icon="layers">
    <div class="control-scroll"><table class="ops-parsed-table"><thead><tr><th>Baris / Halaman</th><th>Tanggal / Referensi</th><th>Deskripsi</th><th>Debit</th><th>Kredit</th><th>Saldo</th><th>Tindak Lanjut</th></tr></thead><tbody>
    @forelse(($selectedStatement&&$selectedEvidence?$parsedRows:[]) as $position=>$row)<tr><td>{{ $row['source_row'] }} / {{ $row['page'] }}</td><td>{{ $row['date']??'Periksa tanggal' }}<small>{{ $row['reference'] }}</small></td><td>{{ $row['description'] }}@if($row['errors'])<small class="ops-form-error">{{ implode(', ',$row['errors']) }}</small>@endif</td><td>{{ $row['debit']??'Belum tersedia' }}</td><td>{{ $row['credit']??'Belum tersedia' }}</td><td>{{ $row['balance']??'Belum tersedia' }}</td><td>@if($canCorrect)<details><summary>Koreksi</summary><form method="post" action="{{ route('statement.correct',$selectedStatement->id) }}" data-pending-form class="ops-correction-form">@csrf<input type="hidden" name="version" value="{{ $selectedStatement->version }}"><input type="hidden" name="changes[0][position]" value="{{ $position }}"><label>Tanggal<input type="date" name="changes[0][date]" value="{{ $row['date'] }}" required></label><label>Referensi<input name="changes[0][reference]" value="{{ $row['reference'] }}" maxlength="255"></label>@foreach(['debit'=>'Debit','credit'=>'Kredit','balance'=>'Saldo'] as $field=>$label)<label>{{ $label }} (1234.56)<input name="changes[0][{{ $field }}]" value="{{ $row[$field] }}" inputmode="decimal" maxlength="30" required></label>@endforeach<label>Alasan<select name="reason_code"><option value="ocr_correction">Koreksi OCR dari dokumen asli</option><option value="source_transcription">Koreksi transkripsi sumber</option><option value="mapping_correction">Koreksi mapping</option></select></label><button type="submit" class="control-button" data-pending-label="Menyimpan…">Simpan Koreksi</button></form></details>@else<span class="control-caption">Source terkunci / bukan maker</span>@endif</td></tr>@empty<tr><td colspan="7" class="ops-empty">Belum ada baris yang dapat ditampilkan. Parsing gagal/tidak lengkap tidak menghasilkan transaksi bank operasional.</td></tr>@endforelse
    </tbody></table></div><div class="control-pagination">{{ $parsedRows->links() }}</div>
    @if($selectedStatement&&$selectedEvidence)<details class="ops-details"><summary>Teks sumber hasil ekstraksi (bukan dokumen pengganti)</summary><pre class="ops-source-text">{{ $selectedEvidence['result']['text'] }}</pre></details>
    @else<p class="ops-empty">Belum ada baris yang dapat ditampilkan. Parsing gagal/tidak lengkap tidak menghasilkan transaksi bank operasional.</p>@endif
</x-ui.card>
<x-ui.card title="Riwayat Parsing & Statement" icon="clock"><div class="control-scroll"><table><thead><tr><th>Run / Sumber</th><th>Status</th><th>Progres Parsing & Validasi</th><th>Hasil</th></tr></thead><tbody>@forelse($parseRuns as $run)<tr @if(in_array($run->status,['queued','running'])) data-ops-job="{{ route('parsing.status',$run->id) }}" @endif><td>#{{ substr($run->id,0,8) }}<small>Dokumen #{{ substr($run->statement_import_id,0,8) }}</small></td><td data-ops-status>{{ \App\Support\OperationMessage::status($run->status) }}</td><td><span data-ops-progress>{{ $run->pages_done }} / {{ $run->pages_total??'belum tersedia' }}</span>@include('workspace.operations.parse-progress',['progressRun'=>$run])<small data-ops-error>{{ \App\Support\OperationMessage::forCode($run->error_code) }}</small></td><td><a class="control-link" data-premium-nav href="{{ route('workspace.show',['module'=>'statements','mode'=>'operational','tab'=>$tab,'import_id'=>$run->statement_import_id,'environment'=>$environment]) }}">Lihat sumber & versi</a></td></tr>@empty<tr><td colspan="4" class="ops-empty">Belum ada permintaan parsing pada lingkungan ini.</td></tr>@endforelse</tbody></table></div></x-ui.card>
