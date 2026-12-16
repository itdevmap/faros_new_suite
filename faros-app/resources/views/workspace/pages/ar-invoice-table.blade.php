<div class="ar-table-scroll"><table data-ar-invoices class="ar-reference-table"><colgroup><col style="width:3%"><col style="width:11%"><col style="width:13%"><col style="width:8%"><col style="width:8%"><col style="width:11%"><col style="width:11%"><col style="width:10%"><col style="width:14%"><col style="width:6%"><col style="width:5%"></colgroup><thead><tr><th aria-label="Pilih dokumen"><span class="ar-checkbox"></span></th><th>No {{ $tab==='Incoming Payments'?'Payment':'Invoice' }}</th><th>Customer</th><th>Tanggal</th><th>Jatuh Tempo</th><th>Nilai {{ $tab==='Incoming Payments'?'Payment':'Invoice' }}</th><th>{{ $tab==='Incoming Payments'?'Belum Dialokasi':'Outstanding' }}</th><th>Status</th><th>Payment Terkait</th><th>Skor</th><th>Aksi</th></tr></thead><tbody>
@forelse($rows as $row)
@php($p=$rowData[$row->id])
@php($documentRun = $runsById->get($row->ar_analysis_run_id))
<tr class="{{ $selected?->id===$row->id?'ar-selected':'' }}">
<td><a data-premium-nav href="{{ $link(['selected'=>$row->id]) }}" aria-label="Pilih dokumen {{ $p['doc_num'] }}"><span class="ar-checkbox">{{ $selected?->id===$row->id?'✓':'' }}</span></a></td>
<td>@include('workspace.pages.invoice-document-number')</td>
<td><span data-ar-private>{{ $p['card_name'] }}</span></td>
<td>{{ \Carbon\CarbonImmutable::parse($p['posting_date'])->format('d M Y') }}</td>
<td>{{ $displayDue($p)?\Carbon\CarbonImmutable::parse($displayDue($p))->format('d M Y'):'Belum terbukti' }}</td>
<td class="ar-money-cell"><strong>{{ $money($displayTotal($p)) }}</strong>@if(($p['source_header']['total_basis']??null)==='SAP_NET_DOCUMENT_TOTAL')<small>Neto SAP setelah uang muka</small>@endif</td>
<td class="ar-money-cell">{{ $money($p['family']==='IncomingPayments'?$p['unapplied_amount']:$displayOpen($p)) }}</td>
<td>
    @if($isClosedUnmatched($p))
        <span class="ar-status ar-status-closed-unmatched" data-ar-closed-unmatched-row>{{ $closedLabel }}</span>
    @else
        <span class="ar-status ar-status-{{ strtolower($p['matching_status']) }}">{{ $labels[$p['matching_status']] }}</span>
    @endif
    <small>SAP: {{ $p['source_header']['cancellation_status']??$p['sap_status'] }} · {{ $p['source_header']['document_status']??$p['sap_status'] }}</small></td>
<td>@php($relatedPayments=array_values(array_filter($p['applications'],fn($a)=>$a['kind']==='payment')))@if($relatedPayments)<a data-premium-nav href="{{ $link(['selected'=>$row->id,'tab'=>'Matching Workspace']) }}" title="DocEntry pembayaran dari aplikasi SAP">{{ implode(', ',array_map(fn($a)=>'#'.$a['source_key'],array_slice($relatedPayments,0,2))) }}{{ count($relatedPayments)>2?' +'.(count($relatedPayments)-2):'' }}</a>@else<span aria-label="Belum ada aplikasi sumber">—</span>@endif</td>
<td><span class="ar-score">{{ $p['score']===null?'—':$p['score'].'/100' }}</span></td>
<td><details class="ar-row-actions"><summary aria-label="Rincian dokumen {{ $p['doc_num'] }}">⋯</summary><div><strong>SAP Status: {{ $p['sap_status'] }}</strong><small>Matching FAROS: {{ $labels[$p['matching_status']] }}</small><small>Workflow FAROS: {{ $caseStatus[$workflowByDocument[$row->id]['status']]??'Belum ada review' }}</small><small>{{ count($p['applications']) }} aplikasi sumber · sumber #{{ collect($runs)->firstWhere('id',$row->ar_analysis_run_id)?->sap_data_source_id }}</small><a data-premium-nav href="{{ $link(['selected'=>$row->id,'tab'=>'Matching Workspace']) }}">Detail &amp; pembayaran terkait</a></div></details></td>
</tr>
@empty<tr><td colspan="11" class="ar-empty">{{ $runs?'Tidak ada dokumen dalam filter ini.':'Jalankan Analisis AR dari sumber/snapshot yang tersedia.' }}</td></tr>@endforelse
</tbody></table></div>
