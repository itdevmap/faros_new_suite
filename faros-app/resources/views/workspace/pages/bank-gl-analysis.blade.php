@php
    $ga=$bankGlAnalysis??null;
    $gm=fn($n)=>$n===null?'Belum terbukti':app(\App\Support\OperationalDashboard::class)->money($n,$account?->currency_code??'');
    $gc=$ga['comparison']??null;
    $bankOpening=$gc?\App\Support\Decimal::sub($gc['bank_closing'],$gc['bank_movement']):null;
    $glOpening=($gc['gl_closing']??null)===null?null:\App\Support\Decimal::sub($gc['gl_closing'],$gc['gl_movement']);
    $openingDifference=$glOpening===null?null:\App\Support\Decimal::sub($bankOpening,$glOpening);
    $gbase=['module'=>'bank','mode'=>'operational','tab'=>'Bank-to-GL','environment'=>$environment,'account_id'=>$account?->id,'snapshot_id'=>$snapshot?->id,'cutoff'=>$cutoff,'statement_snapshot_id'=>$ga['statement_id']??request('statement_snapshot_id')];
    $netZero = $gc && \App\Support\Decimal::cmp($gc['movement_difference'], '0') === 0;
    $grossDifference = $netZero && (\App\Support\Decimal::cmp($ga['movement']['in_difference'], '0') !== 0
        || \App\Support\Decimal::cmp($ga['movement']['out_difference'], '0') !== 0);
    $preparedAt = !empty($ga['prepared_at']) ? \Carbon\CarbonImmutable::parse($ga['prepared_at'])->timezone('Asia/Jakarta')->format('d/m/Y H:i').' WIB' : null;
@endphp
<section class="bank-gl-analysis" data-bank-gl-analysis data-source-revision="{{ request()->attributes->get('faros.context')['revision']??'' }}" @if($bankGlPending??false) data-bank-gl-pending data-refresh-url="{{ request()->fullUrl() }}" @endif>
@if(!empty($error) && !session('control_error'))<p class="control-feedback error" role="alert">{{ $error }}</p>@endif
@if($bankGlPending??false)
<div class="control-feedback bank-gl-preparation" role="status" data-gl-preparation>
    <span class="premium-spinner" aria-hidden="true"></span>
    <span data-gl-preparation-message>Menyiapkan bukti Bank-to-GL. Hasil akan tampil otomatis.</span>
    <progress aria-label="Persiapan bukti Bank-to-GL"></progress>
    <button type="button" class="control-button" data-gl-preparation-retry hidden>Coba lagi</button>
</div>
@endif
@if($gc)
<x-ui.card title="Ringkasan Bank-to-GL" icon="layers" class="bank-gl-summary">
    <div class="bank-gl-context">
        <span data-gl-account-scope>COA <strong>{{ $account->gl_account }}</strong></span>
        <span data-gl-window>Periode <strong>{{ $gc['window'][0] }} — {{ $gc['window'][1] }}</strong></span>
        @if(!empty($ga['refreshing']))
            <span data-bank-last-verified role="status">Hasil terverifikasi {{ $preparedAt }} · sedang diperbarui</span>
        @endif
    </div>
    <div class="bank-gl-kpis">
        @foreach(['bank_closing'=>'Saldo akhir bank', 'gl_closing'=>'Saldo akhir GL', 'closing_difference'=>'Selisih saldo akhir', 'movement_difference'=>'Selisih mutasi neto'] as $key => $label)
            @php($difference = in_array($key, ['closing_difference', 'movement_difference'], true))
            <div @class(['bank-gl-metric', 'bank-gl-metric-difference' => $difference, 'bank-gl-metric-alert' => $difference && $gc[$key] !== null && \App\Support\Decimal::cmp($gc[$key], '0') !== 0])>
                <span>{{ $label }}</span>
                <strong data-gl-metric="{{ $key }}"><span class="faros-amount">{{ $gm($gc[$key]) }}</span></strong>
            </div>
        @endforeach
    </div>
    @if($grossDifference || $ga['net_zero_only'])
        <div class="bank-gl-notes" role="note">
            <x-ui.icon name="info" :size="17"/>
            <div>
                @if($grossDifference)
                    <p data-gl-gross-warning>Arus masuk dan keluar berbeda meski mutasi neto seimbang. Neto nol tidak berarti seluruh transaksi cocok.</p>
                @elseif($ga['net_zero_only'])
                    <p>Mutasi neto seimbang. Periksa sisa alokasi sebelum menyimpulkan rekonsiliasi selesai.</p>
                @endif
            </div>
        </div>
    @endif
    @include('workspace.pages.bank-gl-details')
    @include('workspace.pages.bank-gl-opening')
</x-ui.card>
@else
    @if(!($bankGlPending??false) && empty($error))
<x-ui.card title="Ringkasan Bank-to-GL" icon="layers">
    <p class="ops-empty">Belum ada rekening koran approved yang seluruh periodenya tercakup snapshot SAP pada cut-off ini. Periksa rekening dan periode.</p>
</x-ui.card>
    @endif
    @include('workspace.pages.bank-gl-opening')
@endif

@if($ga)
<x-ui.card title="Pasangan mutasi bank dan SAP GL" icon="layers" class="bank-gl-matches">
    <x-slot:action><span class="bank-gl-count">{{ $ga['pairs']['total'] }} pasangan</span></x-slot:action>
    <div class="control-scroll workspace-compact-scroll" tabindex="0" role="region" aria-label="Pasangan mutasi bank dan SAP GL" data-gl-scroll="pairs">
        <table data-gl-row-pairs>
            <thead><tr><th scope="col">Mutasi bank</th><th scope="col">Jurnal SAP GL</th><th scope="col">Nominal pasangan</th><th scope="col">Status</th></tr></thead>
            <tbody>
            @forelse($ga['pairs']['rows'] as $pair)
                <tr data-gl-pair-status="{{ $pair['status'] }}">
                    <td>
                        <a class="control-link" data-premium-nav href="{{ route('workspace.show',array_replace($gbase,['tab'=>'Matching','statement_snapshot_id'=>null,'bank_transaction_id'=>$pair['bank_id']])) }}">Mutasi #{{ substr($pair['bank_id'],0,8) }}</a>
                        <small><time datetime="{{ $pair['bank_date'] }}">{{ $pair['bank_date'] }}</time> · <span class="faros-amount">{{ $gm($pair['bank_signed']) }}</span></small>
                    </td>
                    <td>
                        @if(config('v2.matching_workbench') && config('v2.matching'))
                            <a class="control-link" data-premium-nav href="{{ route('workspace.show',array_replace($gbase,['tab'=>'Matching','statement_snapshot_id'=>null,'gl_key'=>$pair['gl_id']])) }}">{{ $pair['gl_id'] }}</a>
                        @else
                            {{ $pair['gl_id'] }}
                        @endif
                        <small><time datetime="{{ $pair['gl_date'] }}">{{ $pair['gl_date'] }}</time> · <span class="faros-amount">{{ $gm($pair['gl_signed']) }}</span></small>
                    </td>
                    <td class="bank-gl-pair-amount"><span class="faros-amount">{{ $gm(\App\Support\Decimal::cmp($pair['bank_signed'],'0') < 0 ? '-'.$pair['amount'] : $pair['amount']) }}</span></td>
                    <td><span class="bank-gl-pair-status" @if($pair['status'] === 'provisional') title="Hasil matching otomatis. Alokasi final belum tercatat." @endif>{{ match($pair['status']) {'final' => 'Alokasi final', 'provisional' => 'Matched', 'candidate' => 'Kandidat · perlu review'} }}</span></td>
                </tr>
            @empty
                <tr><td colspan="4" class="ops-empty">Belum ada pasangan pada periode ini.</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
    @if($ga['pairs']['last'] > 1)
        @include('workspace.pages.bank-gl-pagination',['gp'=>$ga['pairs'],'gparam'=>'pair_gl_page'])
    @endif
</x-ui.card>
@endif

</section>
