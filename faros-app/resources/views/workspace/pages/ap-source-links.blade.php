@if($selectedData['family']==='PurchaseInvoices')
<section class="ar-source-analysis" aria-label="Analisis otomatis SAP">
<h3>Hasil Penelusuran Otomatis SAP</h3>
<p>{{ $selectedData['matching_status']==='MATCHED'?'Alokasi sumber sudah cocok. Tidak perlu dicocokkan ulang.':($selectedData['matching_status']==='WAITING_SOURCE'?'Sistem menunggu kelengkapan bukti sumber; bukan tugas matching manual.':'Sistem telah memeriksa hubungan dokumen dan alokasinya.') }}</p>
@include('workspace.pages.down-payment-live-lookup', ['advanceModule' => 'ap'])
@foreach($selectedData['source_links']??[] as $edge)
<details class="ar-native-link"><summary>{{ ['VendorPayments'=>'Outgoing Payment','PurchaseCreditNotes'=>'Credit Memo','PurchaseDownPayments'=>'AP Down Payment','JournalEntries'=>'Journal Entry','InternalReconciliations'=>'Internal Reconciliation'][$edge['family']]??$edge['family'] }} #{{ $edge['doc_num'] }} <span>{{ $edge['settlement_verified']?'Alokasi terbukti':'Relasi sumber' }}</span></summary><small>{{ $edge['basis'] }}</small><p>{{ $edge['date']??'Tanggal belum terbukti' }} @if($edge['applied_amount']!==null) · {{ $money($edge['applied_amount']) }} @endif</p><small>DocEntry / key: {{ $edge['source_key'] }} · Bukti dalam snapshot terpilih</small></details>
@endforeach
@if($selectedData['source_scan']['manual_je_preview_truncated']??false)<p>{{ $selectedData['source_scan']['manual_je_found'] }} JE supplier ditemukan; pratinjau menampilkan 10. Bukti aplikasi tetap memerlukan relasi rekonsiliasi asli.</p>@endif
@if(empty($selectedData['source_links']))<p>Belum ada relasi asli SAP yang ditemukan dalam cakupan snapshot.</p>@endif
<small>Credit Memo, APDP, JE dan rekonsiliasi dicari dari identitas SAP. Relasi saja tidak membuktikan pelunasan.</small>
</section>
@endif
