<article class="bank-summary-card amber bank-summary-difference" data-summary-card="difference" data-all-account-movement data-difference="{{ count($movement['groups'])===1?$movement['groups'][0]['net']:'' }}">
    <span class="bank-summary-icon" aria-hidden="true"><x-ui.icon name="coins" :size="30"/></span>
    <div class="bank-summary-copy">
        <header><h2>Selisih Mutasi Neto Bank–GL</h2></header>
        <p><strong>Seluruh {{ $movement['count'] }} rekening perusahaan</strong> · sumber SAP terpilih</p>
        <small>{{ $movement['available'] }}/{{ $movement['count'] }} rekening memiliki bukti pembanding; bukan selisih saldo akhir.</small>
        @forelse($movement['groups'] as $group)
        <div class="bank-movement-total" data-movement-currency="{{ $group['currency'] }}">
            <small>{{ $group['complete']?'Total':'Subtotal tersedia' }} · {{ $group['currency'] }} · {{ $bwindow($group['window']) }}</small>
            <strong class="bank-summary-value">{{ app(\App\Support\OperationalDashboard::class)->money($group['net'],$group['currency']) }}</strong>
            <small>{{ $group['count'] }} rekening · {{ \App\Support\Decimal::cmp($group['absolute'],'0')===0?'Neto seimbang':'Ada selisih per rekening' }}</small>
            @if(\App\Support\Decimal::cmp($group['absolute'],\App\Support\Decimal::abs($group['net']))!==0)
            <small>Selisih berlawanan saling mengimbangi. Total absolut: {{ app(\App\Support\OperationalDashboard::class)->money($group['absolute'],$group['currency']) }}.</small>
            @endif
        </div>
        @empty<strong class="bank-summary-value">Belum tersedia</strong>@endforelse
        @if(collect($movement['rows'])->contains('refreshing',true))<p role="status" data-bank-last-verified>Hasil terakhir terverifikasi tetap ditampilkan untuk sumber dan periode yang sama. Pemeriksaan ulang berjalan.</p>@endif
        @if($movement['pending'])<p role="status" aria-live="polite" data-summary-progress>Menyiapkan bukti rekening lain melalui worker…</p><progress aria-label="Menyiapkan bukti Bank-to-GL seluruh rekening"></progress><button type="button" class="control-button" data-summary-retry hidden>Coba lagi</button>@endif
    </div>
</article>

<article class="bank-summary-card bank-movement-detail" aria-label="Rincian selisih mutasi neto seluruh rekening">
    <div class="bank-summary-copy">
        <header class="bank-movement-heading">
            <div class="bank-movement-title"><span class="bank-movement-heading-icon" aria-hidden="true"><x-ui.icon name="coins" :size="20"/></span><h2>Rincian Selisih Mutasi Neto Bank–GL</h2></div>
            <span class="bank-movement-scope">Seluruh rekening</span>
        </header>
        <ul class="bank-movement-accounts" aria-label="Selisih mutasi neto seluruh rekening">
        @foreach($movement['rows'] as $row)
            <li data-movement-account="{{ $row['account_id'] }}">
                @if($row['difference']!==null)
                <a class="bank-summary-link bank-movement-account" data-premium-nav aria-label="Lihat Bank-to-GL {{ $row['bank'] }} rekening ••••{{ $row['last_six'] }}" href="{{ route('workspace.show',['module'=>'bank','mode'=>'operational','tab'=>'Bank-to-GL','environment'=>$environment,'account_id'=>$row['account_id'],'snapshot_id'=>$snapshot->id,'cutoff'=>$cutoff,'statement_snapshot_id'=>$row['statement_id']]) }}">
                @else
                <div class="bank-movement-account bank-movement-unavailable">
                @endif
                    <span class="bank-movement-identity"><span class="bank-movement-bank">{{ $row['bank'] }}</span><span class="bank-movement-number">••••{{ $row['last_six'] }}</span>@if($row['difference']!==null)<span class="bank-movement-arrow" aria-hidden="true">↗</span>@endif</span>
                    <b class="bank-movement-amount">{{ $row['difference']!==null?app(\App\Support\OperationalDashboard::class)->money($row['difference'],$row['currency']):'Belum tersedia' }}</b>
                    <small class="bank-movement-period">{{ $row['currency'] }} · @if($row['difference']!==null){{ $bwindow($row['window']) }}@if($row['shared_coa']) · {{ $row['reason'] }}@endif @else{{ $row['reason'] }}@endif</small>
                @if($row['difference']!==null)</a>@else</div>@endif
            </li>
        @endforeach
        </ul>
        <div class="bank-movement-note"><svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" aria-hidden="true"><circle cx="12" cy="12" r="9"/><path d="M12 11v6m0-10v2"/></svg><small>Subtotal hanya menjumlah rekening dengan periode dan mata uang yang sama. Bukti belum lengkap tetap ditampilkan.</small></div>

    </div>
</article>
