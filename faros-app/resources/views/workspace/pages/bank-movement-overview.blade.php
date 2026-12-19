<article class="bank-summary-card amber bank-summary-difference" data-summary-card="difference" data-all-account-movement data-difference="{{ count($movement['groups'])===1?$movement['groups'][0]['net']:'' }}">
    <span class="bank-summary-icon" aria-hidden="true"><x-ui.icon name="coins" :size="30"/></span>
    <div class="bank-summary-copy">
        <header><h2>Selisih Mutasi Neto Bank–GL</h2></header>
        <p><strong>{{ $movement['available'] }}/{{ $movement['count'] }}</strong> rekening punya bukti</p>
        @forelse($movement['groups'] as $group)
        <div class="bank-movement-total" data-movement-currency="{{ $group['currency'] }}">
            <strong class="bank-summary-value"><span class="faros-amount">{{ app(\App\Support\OperationalDashboard::class)->money($group['net'],$group['currency']) }}</span></strong>
            <small>{{ $group['complete'] ? 'Total' : 'Subtotal tersedia' }} &middot; {{ $group['currency'] }} &middot; {{ $bwindow($group['window']) }}</small>
            @if(\App\Support\Decimal::cmp($group['absolute'],\App\Support\Decimal::abs($group['net']))!==0)
            <small>Selisih berlawanan saling mengimbangi. Total absolut: <span class="faros-amount">{{ app(\App\Support\OperationalDashboard::class)->money($group['absolute'],$group['currency']) }}</span>.</small>
            @endif
        </div>
        @empty<strong class="bank-summary-value">Belum tersedia</strong>@endforelse
        @if(collect($movement['rows'])->contains('refreshing',true))<p role="status" data-bank-last-verified>Memperbarui hasil terverifikasi.</p>@endif
        @if($movement['pending'])<p role="status" aria-live="polite" data-summary-progress>Menyiapkan bukti rekening lain melalui worker…</p><progress aria-label="Menyiapkan bukti Bank-to-GL seluruh rekening"></progress><button type="button" class="control-button" data-summary-retry hidden>Coba lagi</button>@endif
    </div>
</article>
