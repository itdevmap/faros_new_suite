@if($selectedData['sap_cancellation_document'] ?? false)
    <p class="ar-muted">SAP mencatat ini sebagai dokumen pembatalan. Periksa invoice asal dan tanggal jurnal pembatalan untuk cut-off terpilih.</p>
@elseif($selectedData['sap_status'] === 'CLOSED' && $selectedData['matching_status'] === 'DISCREPANCY'
    && ($selectedData['portfolio']['open'] ?? null) !== null && \App\Support\Decimal::cmp($selectedData['portfolio']['open'], '0') === 0)
    <p class="ar-muted">Saldo pada snapshot SAP sudah nol. FAROS masih menemukan selisih pada bukti rekonsiliasi.</p>
@endif
