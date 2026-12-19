<link rel="stylesheet" href="{{ asset('css/bank-summary.css') }}?v={{ filemtime(public_path('css/bank-summary.css')) }}">
@php
    $bs = $bankSummary ?? app(\App\Services\Reconciliation\BankWorkspaceSummary::class)->empty();
    $bc = $bs['counts'];
    $bd = $bs['difference'];
    $btotal = $bc['total'];
    $bpercent = fn ($count) => $btotal ? number_format($count / $btotal * 100, 1, ',', '.') : '0,0';
    $bformat = fn ($count) => $count === null ? 'Belum tersedia' : number_format($count, 0, ',', '.');
    $balanced = $bd['available'] && \App\Support\Decimal::cmp($bd['comparison']['movement_difference'], '0') === 0;
    $bdate = fn ($date) => \Carbon\CarbonImmutable::parse($date)->locale('id')->translatedFormat('d M Y');
    $bwindow = function ($window) use ($bdate) { return $window[0] === $window[1] ? $bdate($window[0]) : (substr($window[0],0,7) === substr($window[1],0,7) ? substr($window[0],8,2).'–'.$bdate($window[1]) : $bdate($window[0]).' – '.$bdate($window[1])); };
@endphp
<div class="bank-summary-wrap" @if(($bs['movement_overview']['pending']??false)||($bd['reason_code']??null)==='BANK_PROJECTION_PENDING') data-bank-summary-pending data-summary-url="{{ route('bank.workspace.summary',['account_id'=>$account->id,'snapshot_id'=>$snapshot->id,'cutoff'=>$cutoff,'period_start'=>$bs['window'][0]??null,'statement_snapshot_id'=>request('statement_snapshot_id')]) }}" data-source-revision="{{ request()->attributes->get('faros.context')['revision']??'' }}" @endif>
<section class="bank-summary" aria-label="Ringkasan rekonsiliasi rekening dan periode terpilih" data-bank-summary data-summary-total="{{ $btotal }}" data-summary-verified="{{ $bs['verified']?'true':'false' }}">
    @foreach([
        ['key'=>'matched','title'=>'Matched','icon'=>'check-circle','tone'=>'green'],
        ['key'=>'review','title'=>'Perlu Review','icon'=>'search','tone'=>'amber'],
        ['key'=>'unmatched','title'=>'Unmatched','icon'=>'ban','tone'=>'red']
    ] as $card)
    <article class="bank-summary-card {{ $card['tone'] }}" data-summary-card="{{ $card['key'] }}" data-count="{{ $bc[$card['key']] }}">
        <span class="bank-summary-icon" aria-hidden="true">@if($card['icon']==='ban')<svg width="30" height="30" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><circle cx="12" cy="12" r="9"/><path d="m6 6 12 12"/></svg>@else<x-ui.icon :name="$card['icon']" :size="30"/>@endif</span>
        <div class="bank-summary-copy"><header><h2>{{ $card['title'] }}</h2></header>
        <strong class="bank-summary-value">{{ $bformat($bc[$card['key']]) }}@if($bs['verified']) <span>transaksi</span>@endif</strong>
        @if($bs['verified'])<p><b>{{ $bpercent($bc[$card['key']]) }}%</b> dari {{ $bformat($btotal) }} transaksi</p>@else<p>Menunggu bukti status yang sah</p>@endif
        @if($card['key']==='matched' && $bc['pending_approval'])<small>{{ $bformat($bc['pending_approval']) }} belum final; lanjutkan pengajuan/review/approval</small>@endif
        @if($card['key']==='matched' && $bc['finalized'])<small data-bank-finalized-count>{{ $bformat($bc['finalized']) }} selesai / approved FAROS</small>@endif</div>
    </article>
    @endforeach
    @if(isset($bs['movement_overview']))
    @include('workspace.pages.bank-movement-overview',['movement'=>$bs['movement_overview']])
    @else
    <article class="bank-summary-card amber bank-summary-difference" data-summary-card="difference" data-difference="{{ $bd['comparison']['movement_difference']??'' }}">
        <span class="bank-summary-icon" aria-hidden="true"><x-ui.icon name="coins" :size="30"/></span>
        <div class="bank-summary-copy"><header><h2>Selisih Mutasi Neto Bank–GL</h2></header>
        <strong class="bank-summary-value">@if($bd['available'])<a class="bank-summary-link" data-premium-nav aria-label="Lihat perhitungan Bank-to-GL" title="Lihat perhitungan Bank-to-GL" href="{{ route('workspace.show',['module'=>'bank','mode'=>'operational','tab'=>'Bank-to-GL','environment'=>$environment,'account_id'=>$account->id,'snapshot_id'=>$snapshot->id,'cutoff'=>$cutoff,'statement_snapshot_id'=>$bd['statement_id']]) }}"><span class="faros-amount">{{ app(\App\Support\OperationalDashboard::class)->money($bd['comparison']['movement_difference'],$bd['currency']) }}</span></a><span class="bank-summary-badge {{ $balanced?'balanced':'' }}">{{ $balanced?'Neto seimbang':'Ada selisih' }}</span>@else Belum tersedia @endif</strong>
        @if($bd['available'])
        <p>Mutasi neto {{ $bwindow($bd['comparison']['window']) }}</p><small>Rekening {{ $account->bank_code }} · ••••{{ $account->last_six }} · {{ $bd['currency'] }}; bukan selisih saldo akhir</small>
        @unless($bd['comparison']['history_complete'])<small>Saldo akhir GL belum terbukti</small>@endunless
        @if($bd['trend'])<small class="bank-summary-trend {{ $bd['trend']['direction']<0?'decrease':($bd['trend']['direction']>0?'increase':'') }}">{{ $bd['trend']['direction']<0?'▼':($bd['trend']['direction']>0?'▲':'•') }} {{ str_replace('.',',',$bd['trend']['percent']) }}% besar selisih vs {{ $bdate($bd['trend']['window'][0]) }} – {{ $bdate($bd['trend']['window'][1]) }}</small>@else<small>Tren sebelumnya belum tersedia</small>@endif
        @else<p @if(($bd['reason_code']??null)==='BANK_PROJECTION_PENDING') role="status" aria-live="polite" data-summary-progress @endif>{{ $bd['reason'] }}</p>@if(($bd['reason_code']??null)==='BANK_PROJECTION_PENDING')<progress aria-label="Menyiapkan bukti Bank-to-GL"></progress><button type="button" class="control-button" data-summary-retry hidden>Coba lagi</button>@endif @endif
        </div>
    </article>
    @endif
</section>
<details class="bank-summary-details" data-bank-summary-details>
    <summary>
        <x-ui.icon name="coins" :size="16"/>
        <span>{{ isset($bs['movement_overview']) ? 'Rincian selisih mutasi neto Bank–GL' : 'Cakupan ringkasan Matching' }}</span>
        @if(isset($bs['movement_overview']))
            <span class="bank-summary-detail-count">{{ $bs['movement_overview']['count'] }} rekening</span>
        @endif
    </summary>
    <div class="bank-summary-card bank-movement-detail">
        @if(isset($bs['movement_overview']))
            @php($movement = $bs['movement_overview'])
        <ul class="bank-movement-accounts workspace-compact-scroll" aria-label="Selisih mutasi neto seluruh rekening" tabindex="0">
        @foreach($movement['rows'] as $row)
            <li data-movement-account="{{ $row['account_id'] }}">
                @if($row['difference']!==null)
                <a class="bank-summary-link bank-movement-account" data-premium-nav aria-label="Lihat Bank-to-GL {{ $row['bank'] }} rekening ••••{{ $row['last_six'] }}" href="{{ route('workspace.show',['module'=>'bank','mode'=>'operational','tab'=>'Bank-to-GL','environment'=>$environment,'account_id'=>$row['account_id'],'snapshot_id'=>$snapshot->id,'cutoff'=>$cutoff,'statement_snapshot_id'=>$row['statement_id']]) }}">
                @else
                <div class="bank-movement-account bank-movement-unavailable">
                @endif
                    <span class="bank-movement-identity"><span class="bank-movement-bank">{{ $row['bank'] }}</span><span class="bank-movement-number">••••{{ $row['last_six'] }}</span>@if($row['difference']!==null)<span class="bank-movement-arrow" aria-hidden="true">↗</span>@endif</span>
                    <b class="bank-movement-amount"><span class="faros-amount">{{ $row['difference']!==null?app(\App\Support\OperationalDashboard::class)->money($row['difference'],$row['currency']):'Belum tersedia' }}</span></b>
                    <small class="bank-movement-period">{{ $row['currency'] }} · @if($row['difference']!==null){{ $bwindow($row['window']) }}@if($row['shared_coa']) · {{ $row['reason'] }}@endif @else{{ $row['reason'] }}@endif</small>
                @if($row['difference']!==null)</a>@else</div>@endif
            </li>
        @endforeach
        </ul>
        <div class="bank-movement-note"><svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" aria-hidden="true"><circle cx="12" cy="12" r="9"/><path d="M12 11v6m0-10v2"/></svg><small>Subtotal hanya menjumlah rekening dengan periode dan mata uang yang sama. Bukti belum lengkap tetap ditampilkan.</small></div>
        @endif
        <p class="bank-summary-scope">Mutasi rekening terpilih @if($bs['window'][0] ?? null){{ $bwindow($bs['window']) }}@else sampai {{ $bdate($cutoff) }}@endif; tidak dibatasi pencarian, status, atau halaman daftar. Matched mencakup alokasi yang dicadangkan; approval tetap ditampilkan terpisah.</p>
        <p class="bank-summary-scope">@if(isset($bs['movement_overview']))Kartu selisih Bank–GL mencakup rekening pada perusahaan dan sumber SAP terpilih. @endif Angkanya mengikuti mutasi neto pada periode bukti, sedangkan saldo akhir diperiksa di Bank-to-GL.</p>
    </div>
</details>
</div>
