@if($selectedData['reading_conflicts']??[])
<details class="ar-evidence-reasons" data-document-reading-conflicts open><summary>Rincian selisih sumber SAP</summary>
@foreach($selectedData['reading_conflicts'] as $conflict)
<dl class="ar-detail-facts">
@if($conflict['kind']==='PAYMENT_CAPACITY')
<dt>DocEntry pembayaran</dt><dd>#{{ $conflict['source_key'] }}</dd>
<dt>Aplikasi pada akun kontrol</dt><dd>{{ $money($conflict['allocated_in_control']) }}</dd><dt>Kapasitas jurnal kontrol</dt><dd>{{ $money($conflict['journal_capacity']) }}</dd>
<dt>Jumlah aplikasi native</dt><dd>{{ $money($conflict['native_applied']) }}</dd><dt>Kas / instrumen pembayaran</dt><dd>{{ $money($conflict['native_total']) }}</dd>
<dt>Selisih aplikasi − jurnal</dt><dd>{{ $money($conflict['journal_capacity']!==null?\App\Support\Decimal::sub($conflict['allocated_in_control'],$conflict['journal_capacity']):null) }}</dd>
<dt>Selisih aplikasi native − kas</dt><dd>{{ $money($conflict['native_total']!==null?\App\Support\Decimal::sub($conflict['native_applied'],$conflict['native_total']):null) }}</dd>
@elseif($conflict['kind']==='DOCUMENT_CONTROL_TOTAL')
<dt>Jurnal invoice</dt><dd>#{{ $conflict['journal_id'] }}</dd><dt>Nilai invoice</dt><dd>{{ $money($conflict['document_total']) }}</dd><dt>Nilai jurnal kontrol</dt><dd>{{ $money($conflict['journal_total']) }}</dd><dt>Selisih invoice − jurnal</dt><dd>{{ $money($conflict['difference']) }}</dd>
@else
<dt>Nilai invoice</dt><dd>{{ $money($conflict['document_total']) }}</dd><dt>Total aplikasi sumber</dt><dd>{{ $money($conflict['applied']) }}</dd>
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
