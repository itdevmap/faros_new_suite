@php
    $closedStatus = \App\Services\Reconciliation\ClosedInvoiceStatus::KEY;
    ['total' => $total, 'done' => $done] = \App\Services\Reconciliation\InvoiceReconciliationProgress::totals(
        $summary['documents'], $invoiceStatusCounts['EXCLUDED'], $summary['counts']['MATCHED'],
        $invoiceStatusCounts['PARTIAL_MATCH'], $invoiceStatusCounts[$closedStatus],
    );
    $progressCounts = array_diff_key(array_filter($invoiceStatusCounts), ['EXCLUDED' => true]);
    $rate = $total ? (int) round(100 * $done / $total) : null;
@endphp

<section class="ar-card ar-progress">
    <h2><x-ui.icon name="target" :size="20"/>Progres Rekonsiliasi {{ $moduleLabel }}</h2>
    <div class="ar-progress-body">
        <div class="ar-ring" style="--ar-progress:{{ $rate ?? 0 }}%">
            <strong>{{ $rate === null ? '—' : $rate.'%' }}</strong>
        </div>
        <div><strong>{{ number_format($done, 0, ',', '.') }} / {{ number_format($total, 0, ',', '.') }} invoice</strong></div>
        @if ($total)
            <div class="ar-progress-categories">
                @foreach ($progressCounts as $status => $count)
                    <a data-premium-nav data-progress-status="{{ $status }}"
                        href="{{ $link(['matching_status' => $status, 'tab' => 'Daftar Invoice', 'payment_state' => null, 'document_key' => null, 'due_state' => null]) }}">
                        <strong>{{ $progressLabels[$status] }}</strong>
                        <span>{{ number_format($count, 0, ',', '.') }} invoice</span>
                        <small>{{ number_format(100 * $count / $total, 1, ',', '.') }} %</small>
                    </a>
                @endforeach
            </div>
        @endif
    </div>
</section>
