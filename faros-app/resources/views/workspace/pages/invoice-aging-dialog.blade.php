<dialog id="invoice-aging-dialog" class="control-dialog invoice-document-dialog" aria-labelledby="invoice-aging-title">
    <header class="ar-card-title">
        <h2 id="invoice-aging-title">Aging {{ $module === 'ar' ? 'Piutang' : 'Utang' }}</h2>
        <button type="button" class="control-button" data-control-close autofocus>Tutup</button>
    </header>
    <div class="ar-table-scroll"><table>
        <thead><tr><th>Jatuh tempo</th><th>Nilai</th><th>Invoice</th></tr></thead>
        <tbody>@foreach($bucketLabels as $bucket => $label)
            <tr><th>{{ $label }}</th><td class="faros-amount">{{ $money($currentBasis && count($portfolioStats['as_of']) > 1 ? null : $summary['aging'][$bucket]) }}</td><td>{{ $summary['aging_counts'][$bucket] }}</td></tr>
        @endforeach</tbody>
    </table></div>
</dialog>
