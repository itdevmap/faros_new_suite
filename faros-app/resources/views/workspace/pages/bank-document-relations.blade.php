<div class="bank-document-relations" data-bank-document-relations>
    <strong>Relasi {{ strtoupper($module) }}</strong>
    @if ($detail['references'])
        <ul role="list">
            @foreach (array_slice($detail['references'], 0, 3) as $reference)
                <li>
                    <div class="bank-document-detail-values">
                        @if ($reference['tab'] && ($reference['verified'] || $reference['date']))
                            <a class="control-link" data-premium-nav href="{{ $documentUrl($reference) }}">{{ $reference['label'] }}</a>
                        @else
                            <strong>{{ $reference['label'] }}</strong>
                        @endif
                        @if ($reference['related_amount'] !== null)
                            <span><span class="faros-amount">{{ $money($reference['related_amount']) }}</span></span>
                        @endif
                        <span class="bank-document-meta">{{ $reference['verified'] ? 'Alokasi terverifikasi' : 'Tercantum di SAP' }}</span>
                        @if ($reference['sap_invoice_status'])
                            <span class="bank-document-meta">SAP {{ $reference['sap_invoice_status'] }}</span>
                        @endif
                    </div>
                    @if ($reference['draws'])
                        <ul class="bank-document-draw-path" aria-label="Invoice yang memakai DP" role="list">
                            @foreach (array_slice($reference['draws'], 0, 2) as $draw)
                                <li class="bank-document-detail-values">
                                    <span>DP dipakai di</span>
                                    <a class="control-link" data-premium-nav href="{{ $documentUrl($draw) }}">{{ $draw['label'] }}</a>
                                    <span><span class="faros-amount">{{ $money($draw['draw_amount']) }}</span></span>
                                </li>
                            @endforeach
                        </ul>
                        @if (count($reference['draws']) > 2)
                            <small>{{ count($reference['draws']) - 2 }} invoice pemakai DP lainnya di Lihat Detail</small>
                        @endif
                    @endif
                </li>
            @endforeach
        </ul>
        @if (count($detail['references']) > 3)
            <small>{{ count($detail['references']) - 3 }} relasi lainnya di Lihat Detail</small>
        @endif
    @elseif ($detail['document_date'] && $document && ! in_array($document['family'], ['IncomingPayments', 'VendorPayments'], true))
        <span class="bank-document-meta">
            Dokumen asal jurnal
            @if ($detail['sap_invoice_status'])
                · SAP {{ $detail['sap_invoice_status'] }}
            @endif
        </span>
    @else
        <span class="bank-document-meta">Dokumen tujuan belum terbukti pada periode ini.</span>
    @endif
</div>
