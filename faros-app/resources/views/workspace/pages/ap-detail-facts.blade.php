<dl class="ar-detail-facts">
<dt>No {{ $selectedData['family']==='VendorPayments'?'Payment':'Invoice' }}</dt><dd>{{ $selectedData['doc_num'] }}</dd><dt>Tanggal {{ $selectedData['family']==='VendorPayments'?'Payment':'Invoice' }}</dt><dd>{{ $selectedData['posting_date'] }}</dd>
<dt>Supplier</dt><dd data-ar-private>{{ $selectedData['card_name'] }}</dd><dt>Jatuh Tempo</dt><dd>{{ $displayDue($selectedData)??'Belum terbukti' }}</dd>
<dt>Nilai {{ $selectedData['family']==='VendorPayments'?'Payment':'Invoice' }}</dt><dd><span class="faros-amount">{{ $money($displayTotal($selectedData)) }}</span></dd>
<dt>Outstanding</dt><dd><span class="faros-amount">{{ $money($displayOpen($selectedData)) }}</span></dd><dt>{{ $selectedData['family'] === 'PurchaseInvoices' ? 'Status invoice' : 'Matching FAROS' }}</dt><dd>
    @if($isClosedUnmatched($selectedData))
        <span class="ar-status ar-status-closed-unmatched">{{ $closedLabel }}</span>
    @else
        <span class="ar-status ar-status-{{ strtolower($selectedData['matching_status']) }}">{{ ($selectedData['family'] === 'PurchaseInvoices' ? $invoiceLabels : $labels)[$invoiceStatusCode($selectedData)] }}</span>
    @endif
</dd>
@include('workspace.pages.invoice-balance-finding', ['document' => $selectedData, 'findingDetail' => true])
</dl>
<div class="ar-status-evidence"><span>SAP Status: <strong>{{ $selectedData['sap_status'] }}</strong></span><span>Workflow FAROS: <strong>{{ $case?($caseStatus[$case->status]??$case->status):($caseStatus[$workflowByDocument[$selected->id]['status']]??'Belum review') }}</strong></span></div>
