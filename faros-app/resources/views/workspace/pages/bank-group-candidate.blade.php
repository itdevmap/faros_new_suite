@php
    $proposal = $candidate->payload;
    $groupLegs = $proposal['group_allocations'] ?? $proposal['group']['allocations'] ?? [];
    $groupBanks = count(array_unique(array_column($groupLegs, 'bank_transaction_id')));
    $groupJournals = count(array_unique(array_column($groupLegs, 'gl_key')));
@endphp
<article class="wb-recommendation" data-recommendation="{{ $candidate->id }}" data-group-candidate>
    <header class="wb-candidate-header">
        <div class="wb-doc-copy">
            <h4>Kandidat Grup</h4>
            <span>{{ $groupBanks }} mutasi → {{ $groupJournals }} GL</span>
        </div>
        <span class="wb-status amber">{{ $wbState?->reconciliation_case_id ? 'Usulan awal' : 'Alokasi manual' }}</span>
    </header>
    @if(isset($proposal['group']))
        @include('workspace.pages.bank-group-details', ['group' => $proposal['group']])
    @else
        <ul>
            @foreach($groupLegs as $leg)
                <li>JE {{ $leg['gl_key'] }} · <span class="faros-amount">{{ $dashboardAmounts->money($leg['amount'], $account->currency_code) }}</span></li>
            @endforeach
        </ul>
    @endif
    @if($wbCanPrepareAllocation)
        <button type="button" class="control-button wb-use" data-use-bank-candidate data-group-candidate-id="{{ $candidate->id }}" @disabled($wbLabel['stale'])>Gunakan grup untuk alokasi</button>
        @if($wbLabel['stale'])<p class="wb-footnote" role="status">Perbarui pencarian kandidat untuk menggunakan grup ini.</p>@endif
    @endif
</article>
