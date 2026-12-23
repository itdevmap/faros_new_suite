<div class="ar-table-scroll" role="region" tabindex="0" aria-label="Tabel dokumen AP"><table data-ar-invoices data-table-single-line class="invoice-document-table"><thead><tr><th>No {{ $tab==='Outgoing Payments'?'Payment':'Invoice' }}</th><th>Supplier</th><th>Tanggal</th><th>Jatuh Tempo</th><th>Nilai {{ $tab==='Outgoing Payments'?'Payment':'Invoice' }}</th><th>{{ $tab==='Outgoing Payments'?'Belum Dialokasi':'Outstanding' }}</th><th>Status</th><th>Dokumen Terkait</th></tr></thead><tbody>
@forelse($rows as $row)
@php
    $p = $rowData[$row->id];
    $documentRun = $runsById->get($row->ap_analysis_run_id);
    $invoiceDate = \Carbon\CarbonImmutable::parse($p['posting_date'])->format('d M Y');
    $due = $displayDue($p);
    $invoiceDue = $due ? \Carbon\CarbonImmutable::parse($due)->format('d M Y') : 'Belum terbukti';
    $invoiceValue = $money($displayTotal($p));
    $invoiceOutstanding = $money($p['family'] === 'VendorPayments' ? $p['unapplied_amount'] : $displayOpen($p));
    $closedUnmatched = $isClosedUnmatched($p);
    $rowStatusLabel = ($p['family'] === 'PurchaseInvoices' ? $invoiceLabels : $labels)[$invoiceStatusCode($p)];
@endphp
<tr class="{{ request('selected')===$row->id?'ar-selected':'' }}">
<td>@include('workspace.pages.invoice-document-number')</td>
<td><span data-ar-private title="{{ $p['card_name'] }}">{{ $p['card_name'] }}</span></td>
<td>{{ $invoiceDate }}</td>
<td>{{ $invoiceDue }}</td>
<td class="ar-money-cell"><strong title="{{ $invoiceValue }}"><span class="faros-amount">{{ $invoiceValue }}</span></strong></td>
<td class="ar-money-cell" title="{{ $invoiceOutstanding }}"><span class="faros-amount">{{ $invoiceOutstanding }}</span></td>
<td>
    @if($closedUnmatched)
        <span class="ar-status ar-invoice-status ar-status-closed-unmatched" title="{{ $rowStatusLabel }}" data-ap-closed-unmatched-row>{{ $rowStatusLabel }}</span>
    @else
        <span class="ar-status ar-status-{{ strtolower($p['matching_status']) }} @if($p['family'] === 'PurchaseInvoices') ar-invoice-status @endif" title="{{ $rowStatusLabel }}">{{ $rowStatusLabel }}</span>
    @endif
    @include('workspace.pages.invoice-balance-finding', ['document' => $p, 'findingDetail' => false])
</td>
<td>@include('workspace.pages.invoice-related-documents')</td>
</tr>
@empty<tr><td colspan="8" class="ar-empty">{{ $processing ? 'Hasil tampil setelah analisis selesai.' : ($runs ? 'Tidak ada dokumen dalam filter ini.' : 'Pilih rentang posting invoice untuk menjalankan analisis.') }}</td></tr>@endforelse
</tbody></table></div>
