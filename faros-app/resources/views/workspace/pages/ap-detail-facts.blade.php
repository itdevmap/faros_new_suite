@php($snapshotInvoice = $currentBasis && $selectedData['family'] === 'PurchaseInvoices')
<dl class="ar-detail-facts">
@include('workspace.pages.invoice-company-fact')
<dt>No {{ $selectedData['family']==='VendorPayments'?'Payment':'Invoice' }}</dt><dd>{{ $selectedData['doc_num'] }}</dd><dt>Tanggal {{ $selectedData['family']==='VendorPayments'?'Payment':'Invoice' }}</dt><dd>{{ $selectedData['posting_date'] }}</dd>
<dt>Supplier</dt><dd data-ar-private>{{ $selectedData['card_name'] }}</dd><dt>Jatuh Tempo</dt><dd>{{ $displayDue($selectedData)??'Belum terbukti' }}</dd>
<dt>Nilai {{ $selectedData['family']==='VendorPayments'?'Payment':'Invoice' }}</dt><dd>{{ $money($displayTotal($selectedData)) }}</dd><dt>Mata Uang</dt><dd>{{ $currency }}</dd>
<dt>{{ $snapshotInvoice ? 'Outstanding pada snapshot SAP' : 'Outstanding' }}</dt><dd>{{ $money($displayOpen($selectedData)) }}</dd><dt>Matching FAROS</dt><dd><span class="ar-status ar-status-{{ strtolower($selectedData['matching_status']) }}">{{ $labels[$selectedData['matching_status']] }}</span></dd>
@if($snapshotInvoice)
    <dt>Dibayar menurut snapshot SAP</dt><dd>{{ $money($selectedData['portfolio']['paid'] ?? null) }}</dd>
    <dt>Hari lewat jatuh tempo</dt><dd>{{ isset($selectedData['portfolio']['days_overdue']) ? $selectedData['portfolio']['days_overdue'].' hari' : 'Belum tersedia' }}</dd>
    <dt>Saldo terverifikasi per cut-off</dt><dd>{{ $money($selectedData['open_amount']) }}</dd>
    <dt>Tanggal ekstraksi SAP</dt><dd>{{ $selectedData['portfolio']['as_of'] ?? 'Belum tersedia' }}</dd>
@endif
</dl>
<div class="ar-status-evidence"><span>SAP Status: <strong>{{ $selectedData['sap_status'] }}</strong></span><span>Workflow FAROS: <strong>{{ $case?($caseStatus[$case->status]??$case->status):($caseStatus[$workflowByDocument[$selected->id]['status']]??'Belum review') }}</strong></span></div>
