<details class="ar-row-actions">
    <summary aria-label="Rincian dokumen {{ $p['doc_num'] }}">⋯</summary>
    <div>
        <strong>{{ $p['doc_num'] }} · <span data-ar-private>{{ $p['card_name'] }}</span></strong>
        <small>BU {{ $companiesById->get($documentRun?->company_id)?->company_code ?? $documentRun?->company_db ?? '—' }}</small>
        <small>Tanggal {{ $invoiceDate }} · Jatuh tempo {{ $invoiceDue }}</small>
        <small>Nilai <span class="faros-amount">{{ $invoiceValue }}</span>@if($p['matching_status'] !== 'MATCHED' && ($p['source_header']['total_basis'] ?? null) === 'SAP_NET_DOCUMENT_TOTAL') · Neto SAP setelah uang muka @endif</small>
        <small>{{ in_array($p['family'], ['IncomingPayments', 'VendorPayments'], true) ? 'Belum dialokasi' : 'Outstanding' }} <span class="faros-amount">{{ $invoiceOutstanding }}</span></small>
        @if ($relatedPayments)
            <a data-premium-nav href="{{ $link(['selected' => $row->id, 'tab' => 'Matching Workspace']) }}">Payment terkait {{ $paymentReferences }}</a>
        @endif
        <small>Skor {{ $p['score'] === null ? '—' : $p['score'].'/100' }}</small>
        <small>SAP Status {{ $p['sap_status'] }}</small>
        <small>{{ in_array($p['family'], ['Invoices', 'PurchaseInvoices'], true) ? 'Status invoice' : 'Matching FAROS' }} {{ $rowStatusLabel }}</small>
        <small>Workflow FAROS {{ $caseStatus[$workflowByDocument[$row->id]['status']] ?? 'Belum ada review' }}</small>
        <small>{{ count($p['applications']) }} aplikasi sumber · sumber #{{ $documentRun?->sap_data_source_id }}</small>
        <a data-premium-nav href="{{ $link(['selected' => $row->id, 'tab' => 'Matching Workspace']) }}">Buka detail di Matching</a>
    </div>
</details>
