@php
    $activeStatus = request('matching_status');
    $activeBalanceFinding = request('balance_finding');
    $balanceCounts = $summary['invoice_balance_counts'] ?? [];
    $resetUrl = route('workspace.show', ['module' => $module, 'mode' => 'operational', 'tab' => $tab,
        'cutoff' => $cutoff, 'currency' => $currency] + \Illuminate\Support\Arr::only($f, [
            'company_id', 'source_id', 'snapshot_id', 'environment', 'balance_basis', 'analysis_from', 'analysis_to', 'per_page',
        ]));
@endphp
<div class="ar-invoice-list-controls">
<div class="ar-category-toolbar">
<nav class="ar-status-tabs" aria-label="{{ in_array($tab, ['Incoming Payments', 'Outgoing Payments'], true) ? 'Filter status matching' : 'Filter status invoice' }}">
    <a data-premium-nav href="{{ $link(['matching_status' => null]) }}" @if(! $activeStatus) aria-current="page" @endif>Semua ({{ array_sum($statusFilterCounts) }})</a>
    @foreach($filterLabels as $status => $label)
        @php($count = $statusFilterCounts[$status] ?? 0)
        @continue(! $count && $activeStatus !== $status)
        <a data-premium-nav href="{{ $link(['matching_status' => $status]) }}"
            @if($status === $closedStatus) data-{{ $module }}-closed-unmatched-filter @endif
            @if($activeStatus === $status) aria-current="page" @endif>{{ $label }} ({{ $count }})</a>
    @endforeach
</nav>
<a class="control-button ar-table-reset" data-premium-nav data-invoice-filter-reset href="{{ $resetUrl }}" title="Reset filter tabel; sumber dan periode dipertahankan">Reset</a>
</div>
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
