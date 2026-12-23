@if(isset($case->payload['manual_allocations']))
    @php($money = fn ($value) => app(\App\Support\OperationalDashboard::class)->money($value, $case->currency_code))
    @php($manual = $case->payload['manual_evidence'] ?? [])
    <details class="ops-details" open data-bank-manual-evidence>
        <summary>Sisa Alokasi</summary>
        @if($manual['reference'] ?? null)<p><strong>Referensi</strong> {{ $manual['reference'] }}</p>@endif
        @if($manual['note'] ?? null)<p>{{ $manual['note'] }}</p>@endif
        @if($case->payload['result'] === 'bank_manual_difference')
            <p>Kasus selisih. Approval mencatat hasil pemeriksaan tanpa mengalokasikan kapasitas bank atau GL.</p>
        @endif
        <ul>
            @foreach($case->payload['signed_remaining'] as $id => $remaining)
                <li>Mutasi #{{ substr($id, 0, 8) }} · sisa <strong class="faros-amount">{{ $money($remaining) }}</strong></li>
            @endforeach
        </ul>
    </details>
@endif
