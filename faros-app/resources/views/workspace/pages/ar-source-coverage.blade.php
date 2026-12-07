<details class="canonical-settings ar-source-completeness" data-ar-source-coverage>
<summary>Kelengkapan sumber &amp; pemeriksaan otomatis</summary>
@foreach($sourceRefreshes??[] as $refresh)<p role="status">Refresh sumber #{{ $refresh->sap_data_source_id }}: {{ $refresh->status }} · {{ number_format($refresh->fetched_count,0,',','.') }} dokumen/baris sudah dibaca. Analisis akan dimulai otomatis setelah snapshot terverifikasi.</p>@endforeach
@forelse($runs as $coverageRun)
@php($sourceCoverage=$coverageRun->payload['coverage'])
@php($readiness=$sourceCoverage['readiness']??[])
<p><strong>Sumber #{{ $coverageRun->sap_data_source_id }}</strong> · {{ ($readiness['old_open_scan']??false)?'Invoice terbuka lama sudah ditelusuri':'Cakupan masih berdasarkan periode snapshot' }}. {{ $readiness['invoice_waiting']??0 }} invoice menunggu bukti sumber; {{ $readiness['payment_unknown']??0 }} sisa pembayaran belum terverifikasi.</p>
@if(($sourceCoverage['excluded_account_payments']??0)>0)<p>{{ $sourceCoverage['excluded_account_payments'] }} penerimaan bertipe akun G/L dikeluarkan dari daftar pembayaran customer AR; bukan pembayaran customer yang belum dialokasikan.</p>@endif
@if(($sourceCoverage['excluded_supplier_payments']??0)>0)<p>{{ $sourceCoverage['excluded_supplier_payments'] }} penerimaan bertipe supplier dikeluarkan dari pembayaran customer AR dan tetap tersedia pada sumber SAP.</p>@endif
@if(!empty($readiness['missing_dependencies']))<p>Referensi belum ditemukan: @foreach($readiness['missing_dependencies'] as $family=>$count){{ $family }} {{ $count }}{{ $loop->last?'.':'; ' }}@endforeach</p>@endif
<p>Riwayat Internal Reconciliation dan saldo buku besar belum dinyatakan lengkap. Perbandingan dengan laporan resmi SAP dan UAT Accounting masih menunggu bukti.</p>
@empty<p>Belum ada analisis lengkap untuk sumber terpilih.</p>@endforelse
<div class="control-actions">
@foreach($targets as $target)
<form method="post" action="{{ route('ar.source.refresh',$target['source']->id) }}" data-pending-form>
@include('workspace.pages.v2.source-fields')
<input type="hidden" name="cutoff" value="{{ $cutoff }}"><input type="hidden" name="request_key" value="{{ (string)\Illuminate\Support\Str::uuid() }}">
<button type="submit" class="control-button" @disabled(!$target['can_analyze']||!app(\App\Services\AccessControl::class)->allows(auth()->user(),'sap.sync.execute',$target['source']->company_id)) data-pending-label="Mengantrekan…">Lengkapi Data AR · {{ $target['source']->company_db }}</button>
</form>
@endforeach
</div><p>Refresh membaca invoice terbuka lama, aktivitas 90 hari sampai cut-off, Credit Memo, Down Payment, dan dokumen referensi. Setelah selesai sistem menganalisis otomatis. Lihat progres di <a data-premium-nav href="{{ route('workspace.show',['module'=>'sap','tab'=>'Riwayat']) }}">Riwayat SAP Sync</a>.</p>
</details>
