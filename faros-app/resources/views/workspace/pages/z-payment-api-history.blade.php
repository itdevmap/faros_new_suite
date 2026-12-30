<x-ui.card title="Riwayat IP/OP Terkonfirmasi SAP" icon="clock" id="riwayat-ip-op-sap">
    @if($postedError)
        <p class="control-feedback error" role="alert">{{ $postedError }}</p>
    @elseif(!$apiHistoryAvailable)
        <p class="ops-empty" role="status">Penyimpanan konfirmasi API belum terpasang di server ini.</p>
    @else
        <p class="control-caption">Periode mengikuti tanggal konfirmasi API. Rincian invoice, mutasi, dan JE memakai bukti yang tersimpan pada usulan.</p>
        @forelse($postedPayments ?? [] as $receipt)
            @php($payment = $receipt->proposal->payload)
            @php($confirmed = \Carbon\CarbonImmutable::parse($receipt->confirmed_at, 'UTC')->setTimezone('Asia/Jakarta')->locale('id'))
            <details class="control-card" data-payment-api-receipt>
                <summary>{{ $payment['payment_type'] }} · {{ $receipt->sap_doc_number ? 'DocNum '.$receipt->sap_doc_number : 'DocEntry '.$receipt->sap_doc_entry }} · {{ $money->money($payment['outstanding'], $payment['currency']) }}</summary>
                <dl class="invoice-bank-facts">
                    <div><dt>Konfirmasi API</dt><dd>{{ $confirmed->translatedFormat('d M Y H:i:s') }} WIB</dd></div>
                    <div><dt>CompanyDB SAP</dt><dd>{{ $receipt->proposal->company_db }}</dd></div>
                    <div><dt>DocEntry SAP</dt><dd>{{ $receipt->sap_doc_entry }}</dd></div>
                    <div><dt>JE pembayaran SAP</dt><dd>{{ $receipt->sap_journal ? 'JE '.$receipt->sap_journal : 'Belum diterima dari API' }}</dd></div>
                    <div><dt>ID request</dt><dd>{{ $receipt->request_id }}</dd></div>
                    <div><dt>Invoice {{ strtoupper($payment['module']) }}</dt><dd>{{ $payment['invoice_number'] }} · DocEntry {{ $payment['invoice_key'] }}</dd></div>
                    <div><dt>Mitra usaha</dt><dd>{{ $payment['partner'] }}</dd></div>
                    <div><dt>Nominal usulan</dt><dd>{{ $money->money($payment['outstanding'], $payment['currency']) }}</dd></div>
                </dl>
                <h3>Mutasi dan JE pada usulan</h3>
                <div class="control-scroll" role="region" aria-label="Mutasi dan JE pada usulan" tabindex="0">
                    @include('workspace.pages.z-payment-allocations', ['allocations' => $payment['allocations'], 'linkMutations' => true])
                </div>
            </details>
        @empty
            <p class="ops-empty">Belum ada konfirmasi API bahwa pembayaran tercatat di SAP pada periode ini.</p>
        @endforelse
        {{ $postedPayments?->links() }}
    @endif
</x-ui.card>
