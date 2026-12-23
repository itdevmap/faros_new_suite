@if($selectedData['reading_conflicts']??[])
<details class="ar-evidence-reasons" data-document-reading-conflicts open><summary>Rincian selisih sumber SAP</summary>
@foreach($selectedData['reading_conflicts'] as $conflict)
<dl class="ar-detail-facts">
@if($conflict['kind']==='PAYMENT_CAPACITY')
<dt>DocNum pembayaran</dt><dd>{{ \App\Support\SapDocumentNumbers::related($selectedData, $module === 'ar' ? 'IncomingPayments' : 'VendorPayments', $conflict['source_key']) }}</dd>
<dt>Aplikasi pada akun kontrol</dt><dd><span class="faros-amount">{{ $money($conflict['allocated_in_control']) }}</span></dd><dt>Kapasitas jurnal kontrol</dt><dd><span class="faros-amount">{{ $money($conflict['journal_capacity']) }}</span></dd>
<dt>Jumlah aplikasi native</dt><dd><span class="faros-amount">{{ $money($conflict['native_applied']) }}</span></dd><dt>Kas / instrumen pembayaran</dt><dd><span class="faros-amount">{{ $money($conflict['native_total']) }}</span></dd>
<dt>Selisih aplikasi − jurnal</dt><dd><span class="faros-amount">{{ $money($conflict['journal_capacity']!==null?\App\Support\Decimal::sub($conflict['allocated_in_control'],$conflict['journal_capacity']):null) }}</span></dd>
<dt>Selisih aplikasi native − kas</dt><dd><span class="faros-amount">{{ $money($conflict['native_total']!==null?\App\Support\Decimal::sub($conflict['native_applied'],$conflict['native_total']):null) }}</span></dd>
@elseif($conflict['kind']==='DOCUMENT_CONTROL_TOTAL')
<dt>Jurnal invoice</dt><dd>#{{ $conflict['journal_id'] }}</dd><dt>Nilai invoice</dt><dd><span class="faros-amount">{{ $money($conflict['document_total']) }}</span></dd><dt>Nilai jurnal kontrol</dt><dd><span class="faros-amount">{{ $money($conflict['journal_total']) }}</span></dd><dt>Selisih invoice − jurnal</dt><dd><span class="faros-amount">{{ $money($conflict['difference']) }}</span></dd>
@else
<dt>Nilai invoice</dt><dd><span class="faros-amount">{{ $money($conflict['document_total']) }}</span></dd><dt>Total aplikasi sumber</dt><dd><span class="faros-amount">{{ $money($conflict['applied']) }}</span></dd>
@endif
</dl>
@endforeach
<p class="ar-muted">Konflik hanya menahan dokumen terkait. Tidak membebaskan kapasitas pembayaran atau membuat approval/pelunasan.</p>
</details>
@endif
@if($currentBasis&&($selectedData['portfolio']['reasons']??[]))
<details class="ar-evidence-reasons" open><summary>Mengapa saldo / jatuh tempo SAP belum final?</summary>
@foreach($selectedData['portfolio']['reasons'] as $reason)<p>{{ \App\Services\Reconciliation\DocumentSourceFacts::portfolioReason($reason) }}</p>@endforeach
</details>
@endif
