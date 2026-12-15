<x-ui.card title="Riwayat Import & Pemeriksaan Keamanan" icon="statement">
<p class="ops-note">Hanya hasil scan bersih dengan bukti integritas yang dapat diteruskan ke parser. Waktu ditampilkan dalam WIB. Jika worker berhenti, antrean tetap tersimpan.</p>
@php($workflowVisible=collect($workflowHistory??[])->only($imports->pluck('id')->all()))
<div class="ops-workflow-page-summary" aria-label="Ringkasan status dokumen pada halaman ini">
    <div><strong>{{ $workflowVisible->where('state','submitted')->count() }}</strong><span>Menunggu review</span></div>
    <div><strong>{{ $workflowVisible->where('state','reviewed')->count() }}</strong><span>Sudah review · menunggu approval</span></div>
    <div class="is-approved"><strong>{{ $workflowVisible->where('state','approved')->count() }}</strong><span>Disetujui untuk rekonsiliasi</span></div>
    <div><strong>{{ $workflowVisible->whereNotIn('state',['submitted','reviewed','approved'])->count() }}</strong><span>Belum siap / perlu pemeriksaan</span></div>
</div><p class="control-caption">Ringkasan {{ $imports->count() }} dokumen pada halaman ini sesuai filter. Tahap persetujuan terpisah dari hasil validasi dan rekonsiliasi. <button type="button" class="control-link" data-refresh-preview>Perbarui status</button></p>
<form method="get" class="control-filter">
<input type="hidden" name="mode" value="operational"><input type="hidden" name="tab" value="{{ $tab }}"><input type="hidden" name="environment" value="{{ $environment }}">
<label>Perusahaan<select name="company_id"><option value="">Semua yang diizinkan</option>@foreach($companies as $c)<option value="{{ $c->id }}" @selected(($filters['company_id']??'')==$c->id)>{{ $c->company_code }}</option>@endforeach</select></label>
<label>Rekening<select name="account_id"><option value="">Semua rekening</option>@foreach($accounts as $a)<option value="{{ $a->id }}" @selected(($filters['account_id']??'')==$a->id)>{{ $a->bank_code }} / {{ $a->last_six }} / {{ $a->environment }}</option>@endforeach</select></label>
<label>Status<select name="status"><option value="">Semua status</option>@foreach(['quarantined','ready','rejected'] as $status)<option @selected(($filters['status']??'')===$status)>{{ $status }}</option>@endforeach</select></label><button class="control-button">Filter</button>
</form>
<div class="control-scroll"><table class="ops-document-table ops-workflow-history"><thead><tr><th>Dokumen / Upload</th><th>Review & Approval</th><th>Keamanan / Antrean</th><th>Mulai / Selesai scan</th><th>Hasil pemeriksaan</th><th>Aksi</th></tr></thead><tbody>
@forelse($imports as $i)
@php($scan=app(\App\Services\Intake\IntakeRuntime::class)->presentation($i,true))
@php($uploadPeriod=app(\App\Services\Parsing\StatementUploadPeriod::class)->read($i))
<tr data-scan-row @if($scan['poll']) data-ops-job="{{ route('intake.status',$i->id) }}" @endif>
<td>#{{ substr($i->id,0,8) }} / {{ strtoupper($i->format) }}<small>{{ $scan['uploaded_at'] }} WIB</small><small>Rekening #{{ $i->bank_account_id }} / {{ $i->environment }} / {{ $i->source }}</small><small data-upload-history-period>@if($uploadPeriod)Periode upload: {{ $uploadPeriod['start'] }} &mdash; {{ $uploadPeriod['end'] }}@else Periode upload belum diisi @endif</small><code title="{{ $i->checksum }}">{{ substr($i->checksum,0,12) }}</code></td>
<td>@include('workspace.operations.workflow-status',['workflow'=>$workflowHistory[$i->id]??null,'compact'=>true])</td>
<td><span class="control-pill {{ $i->scan_status==='clean'?'yes':($i->scan_status==='infected'?'no':'') }}" data-ops-status>{{ $scan['security_label'] }}</span><small data-ops-progress>{{ $scan['queue_status'] }}</small><progress data-scan-loader aria-label="Pemeriksaan keamanan sedang berjalan" @if($i->scan_status!=='scanning') hidden @endif></progress></td>
<td><small>Mulai: <span data-scan-start>{{ $scan['scan_started_at']??'-' }}</span></small><small>Selesai: <span data-scan-finish>{{ $scan['scan_finished_at']??'-' }}</span></small></td>
<td><small data-ops-error data-error-code="{{ $i->error_code }}">{{ $scan['error_message'] }}</small>@if($manage)<small><code data-scan-code>{{ $scan['reason_code'] }}</code></small>@endif<small data-scan-result>{{ $i->scan_status==='clean'?'Scan bersih; proses parsing terpisah.':($i->scan_status==='infected'?'Dokumen ditolak; tidak diteruskan.':'Dokumen tetap di karantina.') }}</small>@php($historyRun=\App\Models\StatementParseRun::where('statement_import_id',$i->id)->latest()->first())@include('workspace.operations.parse-progress',['progressRun'=>$historyRun])<small data-parser-status>{{ $scan['parser_status']?'Parser: '.$scan['parser_status'].' '.$scan['parser_message']:'' }}</small></td>
<td><a class="control-link" data-parse-preview @if($i->scan_status!=='clean') hidden @endif data-premium-nav href="{{ route('workspace.show',['module'=>'statements','mode'=>'operational','tab'=>$i->format==='pdf'?'PDF OCR Review':'Spreadsheet Mapping','import_id'=>$i->id,'environment'=>$i->environment]) }}">Lihat Hasil / Preview</a><a class="control-link" data-clean-download href="{{ route('intake.download',$i->id) }}" @if($i->scan_status!=='clean') hidden @endif>Download Privat</a>
@if(in_array($i->company_id,$uploadIds,true))<form method="post" action="{{ route('intake.retry',$i->id) }}" data-pending-form data-scan-retry @if(!$scan['retry_ready']) hidden @endif>@csrf<button class="control-button" type="submit" data-pending-label="Mengantrekan...">Ulangi Scan</button></form>@endif</td>
</tr>
@empty<tr><td colspan="6" class="ops-empty">Tidak ada dokumen sesuai akses/filter.</td></tr>@endforelse
</tbody></table></div><div class="control-pagination">{{ $imports->links() }}</div>
<p class="control-caption">Jika scanner belum siap, administrator perlu memperbaiki konfigurasi/definisi virus sebelum retry. Setelah scan bersih, periksa hasil parsing dan rincian validasi setiap dokumen. Approval dan rekonsiliasi tetap proses terpisah.</p>
</x-ui.card>
