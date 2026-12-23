@php
    $findingsFrom = $documentIssues['from'] ?? $start;
    $findingsUntil = $documentIssues['until'] ?? $end;
    $findingsPeriodLabel = \Carbon\CarbonImmutable::parse($findingsFrom)->locale('id')->translatedFormat('j M Y')
        .($findingsFrom !== $findingsUntil ? ' – '.\Carbon\CarbonImmutable::parse($findingsUntil)->locale('id')->translatedFormat('j M Y') : '');
    $findingsPeriodScope = request()->only('company_id', 'source_id', 'bank_transaction_id') + [
        'tab' => $tab,
        'account_id' => $documentIssues['account']->id,
        'invoice_module' => $documentIssues['invoiceModule'] ?? '',
    ];
@endphp
<details class="v3-workspace-period" data-bank-findings-period>
    <summary class="v3-period-trigger" aria-label="Ubah periode Temuan: {{ $findingsPeriodLabel }}" title="{{ $findingsPeriodLabel }}">
        <x-ui.period-trigger-content :label="$findingsPeriodLabel" />
    </summary>
    {{-- Reuse the shared GET header picker, including month/range enhancement. --}}
    <form method="get" action="{{ route('workspace.show', ['module' => 'bank']) }}#selisih-bank-sap" class="v3-period-popover" data-dashboard-period-filter>
        @foreach($findingsPeriodScope as $field => $value)
            @if(is_scalar($value))
                <input type="hidden" name="{{ $field }}" value="{{ $value }}">
            @endif
        @endforeach
        <div class="v3-period-range">
            <label>Dari<input type="date" name="period_start" value="{{ $findingsFrom }}" required></label>
            <label>Sampai<input type="date" name="period_end" value="{{ $findingsUntil }}" max="{{ now('Asia/Jakarta')->toDateString() }}" required></label>
        </div>
        <div class="control-actions"><button type="submit" class="control-button control-primary">Terapkan</button></div>
    </form>
</details>
