@if(! empty($issue['invoice_observations']))
    <section class="bank-document-related">
        <h4>Status invoice terkait</h4>
        <ul role="list">
            @foreach($issue['invoice_observations'] as $invoice)
                <li>
                    <div class="bank-document-detail-values">
                        <a class="control-link" data-premium-nav href="{{ $documentUrl($invoice) }}">{{ $invoice['label'] }}</a>
                        @if($invoice['sap_status'] ?? null)
                            <span>SAP {{ $invoice['sap_status'] }}@if($invoice['status_date'] ?? null) · {{ $invoice['status_date'] }}@endif</span>
                        @endif
                    </div>
                    <div class="bank-document-detail-values bank-document-meta">
                        <span>Total invoice SAP <strong><span class="faros-amount">{{ $money($invoice['total']) }}</span></strong></span>
                        <span>Dibayar atau diterapkan di SAP <strong><span class="faros-amount">{{ $money($invoice['paid']) }}</span></strong></span>
                        <span>Outstanding SAP per {{ $invoice['balance_date'] }} <strong><span class="faros-amount">{{ $money($invoice['outstanding']) }}</span></strong></span>
                        @if($invoice['cutoff_outstanding'] !== null)
                            <span>Outstanding Rekon {{ strtoupper($invoice['module']) }} per {{ $invoice['cutoff_date'] }} <strong><span class="faros-amount">{{ $money($invoice['cutoff_outstanding']) }}</span></strong></span>
                            @if($invoice['outstanding_difference'] !== null)
                                <span>Selisih SAP − Rekon <strong><span class="faros-amount">{{ $money($invoice['outstanding_difference']) }}</span></strong></span>
                            @else
                                <span>Tanggal kedua saldo berbeda.</span>
                            @endif
                        @else
                            <span>Outstanding Rekon {{ strtoupper($invoice['module']) }} pada akhir periode belum terverifikasi.</span>
                        @endif
                    </div>
                    @foreach($invoice['relations'] ?? [] as $reference)
                        <div class="bank-document-detail-values bank-document-meta">
                            <strong>{{ $reference['label'] }}</strong>
                            <time datetime="{{ $reference['date'] }}">{{ $reference['date'] }}</time>
                            <span><span class="faros-amount">{{ $money($reference['amount']) }}</span></span>
                        </div>
                    @endforeach
                </li>
            @endforeach
        </ul>
    </section>
@endif
