<details class="ar-extended-source">
    <summary>Sumber dan Bukti SAP</summary>
    <dl class="ar-detail-facts ar-extended-facts">
        @include('workspace.pages.invoice-company-fact')
        <dt>Sumber</dt>
        <dd>{{ $selectedRun?->company_db }} · {{ $currency }}</dd>
        <dt>DocNum</dt>
        <dd>{{ \App\Support\SapDocumentNumbers::label($selectedData['doc_num'] ?? null) }} <small>{{ $selectedData['family'] }}</small></dd>
        @if($selectedRun)
            <dt>Snapshot</dt>
            <dd>{{ $selectedRun->sap_snapshot_id }}</dd>
        @endif
        @if($currentBasis)
            @if(!empty($selectedData['portfolio']['as_of']))
                <dt>Tanggal Snapshot</dt>
                <dd>{{ $selectedData['portfolio']['as_of'] }}</dd>
            @endif
            <dt>Nilai per Cut-off</dt>
            <dd><span class="faros-amount">{{ $money($selectedData['document_total']) }}</span></dd>
            <dt>Saldo per Cut-off</dt>
            <dd><span class="faros-amount">{{ $money($selectedData['open_amount']) }}</span></dd>
            @if($selectedData['due_date'] !== $displayDue($selectedData))
                <dt>Jatuh Tempo per Cut-off</dt>
                <dd>{{ $selectedData['due_date'] ?? 'Belum terbukti' }}</dd>
            @endif
            @if($selectedData['family'] === 'PurchaseInvoices' || ($selectedData['family'] === 'Invoices' && ! ($selectedData['cancelled'] ?? false)))
                <dt>Dibayar menurut snapshot SAP</dt>
                <dd><span class="faros-amount">{{ $money($selectedData['portfolio']['paid'] ?? null) }}</span></dd>
                <dt>Hari lewat jatuh tempo</dt>
                <dd>{{ isset($selectedData['portfolio']['days_overdue']) ? $selectedData['portfolio']['days_overdue'].' hari' : 'Belum tersedia' }}</dd>
            @endif
        @endif
        @if($module === 'ar' && ($selectedData['bank_charge_amount'] ?? null) !== null)
            <dt>Biaya bank di jurnal SAP</dt>
            <dd><span class="faros-amount">{{ $money($selectedData['bank_charge_amount']) }}</span></dd>
        @endif
        <dt>Alokasi Terbukti</dt>
        <dd><span class="faros-amount">{{ $money($selectedData['applied_amount']) }}</span></dd>
    </dl>
</details>
