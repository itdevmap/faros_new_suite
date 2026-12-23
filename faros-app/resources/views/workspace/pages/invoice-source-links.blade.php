@php
    $links = $selectedData['source_links'] ?? [];
    $hasRecordedLinks = in_array(true, array_column($links, 'recorded_on_invoice'), true);
    $showRecordedLinks = $hasRecordedLinks && $isClosedUnmatched($selectedData);
    if ($showRecordedLinks) {
        usort($links, fn ($left, $right) => ($right['recorded_on_invoice'] ?? false) <=> ($left['recorded_on_invoice'] ?? false));
    }
    $labelFor = [
        'IncomingPayments' => 'Incoming Payment', 'VendorPayments' => 'Outgoing Payment',
        'CreditNotes' => 'Credit Memo', 'PurchaseCreditNotes' => 'Credit Memo',
        'DownPayments' => 'AR Down Payment', 'PurchaseDownPayments' => 'AP Down Payment',
        'JournalEntries' => 'Journal Entry', 'InternalReconciliations' => 'Internal Reconciliation',
    ];
@endphp
<details class="ar-source-analysis ar-detail-disclosure" aria-label="Analisis otomatis SAP" @if($showRecordedLinks || ($invoiceReadOnly ?? false)) open @endif>
    <summary>Penelusuran Otomatis SAP <small>{{ count($links) }} relasi</small></summary>
    @foreach($links as $edge)
        @php
            $number = $edge['doc_num'] ?? null;
            $key = $edge['source_key'] ?? null;
            $keyLabel = match ($edge['family']) {
                'JournalEntries' => 'No. jurnal',
                'InternalReconciliations' => 'No. rekonsiliasi',
                default => 'DocNum',
            };
            $recorded = $edge['recorded_on_invoice'] ?? false;
            $missing = ($edge['target_available'] ?? true) === false;
        @endphp
        <details class="ar-native-link" @if($recorded) data-invoice-source-reference @endif>
            <summary>
                {{ $labelFor[$edge['family']] ?? $edge['family'] }}
                @if($number) #{{ $number }} @elseif($key && in_array($edge['family'], ['JournalEntries', 'InternalReconciliations'], true)) · {{ $keyLabel }} {{ $key }} @else · DocNum belum tersedia @endif
                <span>
                    @if($edge['settlement_verified'])
                        Alokasi terbukti
                    @elseif($missing)
                        Tercatat di invoice · Detail belum tersedia
                    @elseif($recorded)
                        Tercatat di invoice
                    @else
                        Relasi sumber
                    @endif
                </span>
            </summary>
            <small>{{ match ($edge['basis']) {
                'DocumentReferences' => 'Referensi dokumen pada invoice SAP',
                'Invoice.TransNum', 'Invoice.TransNum = JournalEntries.JdtNum' => 'Jurnal posting invoice SAP',
                'DownPaymentsToDraw.DocEntry' => 'Uang muka yang dirujuk invoice SAP',
                default => str_replace(['PaymentInvoices.DocEntry', 'DocumentLines.BaseEntry', 'InternalReconciliationRows.SrcObjAbs'], ['Relasi invoice pembayaran', 'Relasi invoice asal', 'Relasi rekonsiliasi internal'], $edge['basis']),
            } }}</small>
            @if($edge['date'] || $edge['applied_amount'] !== null)
                <p>{{ $edge['date'] ?? 'Tanggal belum terbukti' }} @if($edge['applied_amount'] !== null) · <span class="faros-amount">{{ $money($edge['applied_amount']) }}</span> @endif</p>
            @endif
            @if($key && $number)<small>{{ $keyLabel }} {{ $key }}</small>@endif
        </details>
    @endforeach
    @if($selectedData['source_scan']['manual_je_preview_truncated'] ?? false)
        <p>{{ $selectedData['source_scan']['manual_je_found'] }} jurnal dengan partner yang sama ditemukan. Pratinjau menampilkan 10.</p>
    @endif
    @if(!$links)<p>Belum ada relasi pada snapshot SAP.</p>@endif
    @include('workspace.pages.down-payment-live-lookup')
</details>
