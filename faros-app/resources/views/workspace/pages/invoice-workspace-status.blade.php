@php
    $activeStatus = request('matching_status');
    $activeBalanceFinding = request('balance_finding');
    $balanceCounts = $summary['invoice_balance_counts'] ?? [];
@endphp
<div class="ar-invoice-list-controls">
<nav class="ar-status-tabs" aria-label="{{ in_array($tab, ['Incoming Payments', 'Outgoing Payments'], true) ? 'Filter status matching' : 'Filter status invoice' }}">
    <a data-premium-nav href="{{ $link(['matching_status' => null]) }}" @if(! $activeStatus) aria-current="page" @endif>Semua ({{ $documentCount }})</a>
    @foreach($filterLabels as $status => $label)
        @php($count = $statusFilterCounts[$status] ?? 0)
        @continue(! $count && $activeStatus !== $status)
        <a data-premium-nav href="{{ $link(['matching_status' => $status]) }}"
            @if($status === $closedStatus) data-{{ $module }}-closed-unmatched-filter @endif
            @if($activeStatus === $status) aria-current="page" @endif>{{ $label }} ({{ $count }})</a>
    @endforeach
</nav>
@if($balanceCounts)
    <nav class="ar-status-tabs ar-payment-categories" aria-label="Kategori pembayaran invoice">
        <span>Status pembayaran</span>
        <a data-premium-nav href="{{ $link(['balance_finding' => null]) }}" @if(!$activeBalanceFinding) aria-current="page" @endif>Semua</a>
        @foreach(\App\Services\Reconciliation\InvoiceBalanceFinding::LABELS as $category => $label)
            <a data-premium-nav href="{{ $link(['balance_finding' => $category]) }}"
                @if($activeBalanceFinding === $category) aria-current="page" @endif>{{ $label }} ({{ $balanceCounts[$category] }})</a>
        @endforeach
    </nav>
@endif
</div>
