<dl class="ar-detail-facts">
<dt>No {{ $selectedData['family']==='IncomingPayments'?'Payment':'Invoice' }}</dt><dd>{{ $selectedData['doc_num'] }}</dd><dt>Tanggal {{ $selectedData['family']==='IncomingPayments'?'Payment':'Invoice' }}</dt><dd>{{ $selectedData['posting_date'] }}</dd>
<dt>Customer</dt><dd data-ar-private>{{ $selectedData['card_name'] }}</dd><dt>Jatuh Tempo</dt><dd>{{ $selectedData['due_date']??'Belum terbukti' }}</dd>
<dt>Nilai {{ $selectedData['family']==='IncomingPayments'?'Payment':'Invoice' }}</dt><dd>{{ $money($selectedData['document_total']) }}</dd><dt>Mata Uang</dt><dd>{{ $currency }}</dd>
<dt>Outstanding</dt><dd>{{ $money($selectedData['open_amount']) }}</dd><dt>Matching FAROS</dt><dd><span class="ar-status ar-status-{{ strtolower($selectedData['matching_status']) }}">{{ $labels[$selectedData['matching_status']] }}</span></dd>
</dl>
<div class="ar-status-evidence"><span>SAP Status: <strong>{{ $selectedData['sap_status'] }}</strong></span><span>Workflow FAROS: <strong>{{ $case?($caseStatus[$case->status]??$case->status):($caseStatus[$workflowByDocument[$selected->id]['status']]??'Belum review') }}</strong></span></div>
