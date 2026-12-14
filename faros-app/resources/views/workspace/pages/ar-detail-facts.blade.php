<dl class="ar-detail-facts">
@include('workspace.pages.invoice-company-fact')
<dt>No {{ $selectedData['family']==='IncomingPayments'?'Payment':'Invoice' }}</dt><dd>{{ $selectedData['doc_num'] }}</dd><dt>Tanggal {{ $selectedData['family']==='IncomingPayments'?'Payment':'Invoice' }}</dt><dd>{{ $selectedData['posting_date'] }}</dd>
<dt>Customer</dt><dd data-ar-private>{{ $selectedData['card_name'] }}</dd><dt>Jatuh Tempo</dt><dd>{{ $displayDue($selectedData)??'Belum terbukti' }}</dd>
<dt>Nilai {{ $selectedData['family']==='IncomingPayments'?'Payment':'Invoice' }}</dt><dd>{{ $money($displayTotal($selectedData)) }}</dd><dt>Mata Uang</dt><dd>{{ $currency }}</dd>
<dt>Outstanding</dt><dd>{{ $money($displayOpen($selectedData)) }}</dd><dt>Matching FAROS</dt><dd><span class="ar-status ar-status-{{ strtolower($selectedData['matching_status']) }}">{{ $labels[$selectedData['matching_status']] }}</span></dd>
@if($currentBasis&&$selectedData['family']==='Invoices'&&!($selectedData['cancelled']??false))<dt>Dibayar / diterapkan SAP</dt><dd>{{ $money($selectedData['portfolio']['paid']??null) }}</dd><dt>Days Overdue</dt><dd>{{ $selectedData['portfolio']['days_overdue']??'Belum tersedia' }} hari</dd><dt>Saldo terbukti cut-off</dt><dd>{{ $money($selectedData['open_amount']) }}</dd><dt>Basis saldo SAP</dt><dd>{{ $selectedData['portfolio']['as_of']??'Belum tersedia' }} ? snapshot</dd>@endif
@if(($selectedData['bank_charge_amount'] ?? null) !== null)
<dt>Biaya bank di jurnal SAP</dt><dd>{{ $money($selectedData['bank_charge_amount']) }}</dd>
<dt>Nominal dialokasikan</dt><dd>{{ $money($selectedData['applied_amount']) }}</dd>
@endif
</dl>
<div class="ar-status-evidence"><span>SAP Status: <strong>{{ $selectedData['sap_status'] }}</strong></span><span>Workflow FAROS: <strong>{{ $case?($caseStatus[$case->status]??$case->status):($caseStatus[$workflowByDocument[$selected->id]['status']]??'Belum review') }}</strong></span></div>
