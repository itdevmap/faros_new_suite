@php
    $ga=$bankGlAnalysis??null;
    $gm=fn($n)=>$n===null?'Belum terbukti':app(\App\Support\OperationalDashboard::class)->money($n,$account?->currency_code??'');
    $gc=$ga['comparison']??null;
    $bankOpening=$gc?\App\Support\Decimal::sub($gc['bank_closing'],$gc['bank_movement']):null;
    $glOpening=($gc['gl_closing']??null)===null?null:\App\Support\Decimal::sub($gc['gl_closing'],$gc['gl_movement']);
    $openingDifference=$glOpening===null?null:\App\Support\Decimal::sub($bankOpening,$glOpening);
    $gbase=['module'=>'bank','mode'=>'operational','tab'=>'Bank-to-GL','environment'=>$environment,'account_id'=>$account?->id,'snapshot_id'=>$snapshot?->id,'cutoff'=>$cutoff,'statement_snapshot_id'=>$ga['statement_id']??request('statement_snapshot_id')];
    if ($bankGlRange ?? null) {
        $gbase += ['period_start' => $bankGlRange[0], 'period_end' => $bankGlRange[1]];
    }
    $netZero = $gc && \App\Support\Decimal::cmp($gc['movement_difference'], '0') === 0;
    $grossDifference = $netZero && (\App\Support\Decimal::cmp($ga['movement']['in_difference'], '0') !== 0
        || \App\Support\Decimal::cmp($ga['movement']['out_difference'], '0') !== 0);
    $preparedAt = !empty($ga['prepared_at']) ? \Carbon\CarbonImmutable::parse($ga['prepared_at'])->timezone('Asia/Jakarta')->format('d/m/Y H:i').' WIB' : null;
    $tracePending = ($ga['trace']['state'] ?? null) === 'pending';
@endphp
<section class="bank-gl-analysis" data-bank-gl-analysis data-source-revision="{{ request()->attributes->get('faros.context')['revision']??'' }}" @if(($bankGlPending??false) || $tracePending) data-bank-gl-pending data-refresh-url="{{ request()->fullUrl() }}" @endif>
@if(!empty($error) && !session('control_error'))<p class="control-feedback error" role="alert">{{ $error }}</p>@endif
@if(($bankGlPending??false) || $tracePending)
<div class="control-feedback bank-gl-preparation" role="status" data-gl-preparation>
    <span class="premium-spinner" aria-hidden="true"></span>
    <span data-gl-preparation-message>{{ $tracePending ? 'Menyiapkan rincian jurnal dan dokumen SAP.' : 'Menyiapkan bukti Bank-to-GL. Hasil akan tampil otomatis.' }}</span>
    <progress aria-label="Persiapan bukti Bank-to-GL"></progress>
    <button type="button" class="control-button" data-gl-preparation-retry hidden>Coba lagi</button>
</div>
@endif
@if($gc)
<x-ui.card title="Ringkasan Bank-to-GL" icon="layers" class="bank-gl-summary">
    <div class="bank-gl-context">
        <span data-gl-account-scope>COA <strong><x-ui.gl-account :code="$account->gl_account" :source-id="$account->sap_data_source_id" :snapshot-id="$snapshot?->id" /></strong></span>
        <span data-gl-window>Periode <strong>{{ $gc['window'][0] }} — {{ $gc['window'][1] }}</strong></span>
        @if(!empty($ga['refreshing']))
            <span data-bank-last-verified role="status">Hasil terverifikasi {{ $preparedAt }} · sedang diperbarui</span>
        @endif
    </div>
    @if(($bankGlRange ?? null) && $gc['window'] !== $bankGlRange)
        <p class="control-caption" data-gl-partial-coverage>Perbandingan mencakup tanggal yang tersedia di rekening koran yang disetujui dan snapshot SAP.</p>
    @endif
    <div class="bank-gl-kpis">
        @foreach(['bank_closing'=>'Saldo akhir bank', 'gl_closing'=>'Saldo akhir GL', 'closing_difference'=>'Selisih saldo akhir', 'movement_difference'=>'Selisih mutasi neto'] as $key => $label)
            @php
                $difference = in_array($key, ['closing_difference', 'movement_difference'], true);
            @endphp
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
    @if(!$account)
        <p class="ops-empty">Pilih rekening untuk melihat perbandingan Bank-to-GL.</p>
    @elseif($bankGlCoverageMissing ?? false)
        <p class="ops-empty">Snapshot SAP belum tersedia untuk rekening pada rentang tanggal ini.</p>
    @elseif($bankGlRange ?? null)
        <p class="ops-empty">Belum ada rekening koran yang disetujui dengan tanggal yang tercakup di rentang ini dan snapshot SAP.</p>
    @else
        <p class="ops-empty">Belum ada rekening koran approved yang seluruh periodenya tercakup snapshot SAP pada cut-off ini. Periksa rekening dan periode.</p>
    @endif
</x-ui.card>
    @endif
    @unless($bankGlCoverageMissing ?? false)
        @include('workspace.pages.bank-gl-opening')
    @endunless
@endif

@if($ga)
    @include('workspace.pages.bank-gl-trace')
@endif

</section>
