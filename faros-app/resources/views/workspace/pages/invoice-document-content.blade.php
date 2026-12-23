    @if($selectedData)
        @php
            $invoiceReadOnly = true;
        @endphp
        @include('workspace.pages.'.$module.'-detail-facts')
        @include('workspace.pages.invoice-settlement-note')
        @if($isClosedUnmatched($selectedData))
            <div class="ar-source-analysis" data-{{ $module }}-closed-unmatched-detail>
                @if(($selectedData['residual_upper_bound'] ?? null) !== null)
                    Sisa alokasi yang perlu dibuktikan <strong class="faros-amount">{{ $money($selectedData['residual_upper_bound']) }}</strong>
                @else
                    Sisa alokasi belum dapat dihitung.
                @endif
            </div>
        @endif
        @include('workspace.pages.down-payment-evidence', ['advances' => $selectedData['down_payment_evidence'] ?? [], 'advanceCurrency' => $selectedData['currency'] ?? ''])
        @include('workspace.pages.document-reading-conflicts')
        @include('workspace.pages.'.$module.'-source-links')
        @if($selectedData['applications'])
            <section class="invoice-applications">
                <h3>Alokasi SAP</h3>
                <div class="ar-table-scroll"><table>
                    <thead><tr><th>Dokumen</th><th>Tanggal</th><th>Nilai diterapkan</th></tr></thead>
                    <tbody>@foreach($selectedData['applications'] as $application)
                        @php
                            $paymentDocument = in_array($selectedData['family'], ['IncomingPayments', 'VendorPayments'], true);
                            $applicationFamily = $paymentDocument ? ($module === 'ar' ? 'Invoices' : 'PurchaseInvoices') : \App\Support\SapDocumentNumbers::applicationFamily($module, $application['kind']);
                            $applicationKey = $paymentDocument ? ($application['invoice_key'] ?? null) : ($application['source_key'] ?? null);
                        @endphp
                        <tr><td>{{ $application['kind'] }} #{{ $applicationFamily ? \App\Support\SapDocumentNumbers::related($selectedData, $applicationFamily, $applicationKey) : ($application['source_key'] ?? '—') }}</td><td>{{ $application['date'] }}</td><td class="faros-amount">{{ $money($application['amount']) }}</td></tr>
                    @endforeach</tbody>
                </table></div>
            </section>
        @endif
        @include('workspace.pages.invoice-detail-source')
        @foreach($bankLinks as $bank)
            <a class="control-link" data-premium-nav href="{{ route('workspace.show', ['module'=>'bank','tab'=>'Matching','account_id'=>$bank['account_id'],'case_id'=>$bank['case_id'],'cutoff'=>$bank['cutoff']]) }}">Lihat bukti Rekonsiliasi Bank</a>
        @endforeach
    @else
        <p class="ar-empty">Detail dokumen belum tersedia.</p>
    @endif
