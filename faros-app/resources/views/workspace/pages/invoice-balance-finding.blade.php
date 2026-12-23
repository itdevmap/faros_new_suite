@php($finding = \App\Services\Reconciliation\InvoiceBalanceFinding::forDocument($document, $currentBasis))
@if($finding && $findingDetail)
    <dt>Temuan saldo</dt>
    <dd data-invoice-balance-finding>
        <span class="ar-status ar-status-{{ $finding['tone'] }}">{{ $finding['label'] }}</span>
        @if($finding['allocated'] !== null)
            <small>{{ $finding['from_allocation'] ? 'Alokasi terbukti' : 'Pelunasan tercatat di SAP' }} · <span class="faros-amount">{{ $money($finding['allocated']) }}</span></small>
        @endif
    </dd>
@elseif($finding)
    <small class="ar-balance-finding" data-invoice-balance-finding>{{ $finding['label'] }}</small>
@endif
