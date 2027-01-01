@php
$outflow=$totals['ap']===null||$totals['expense']===null?null:\App\Support\Decimal::add($totals['ap'],$totals['expense']);
$cards=[['opening','Kas Operasional (Cut-off)',$totals['opening'],'bank',$totals['valid'].' / '.$totals['accounts'].' rekening valid · '.$cutoff],['receipt','Penerimaan Direncanakan',$totals['receipts'],'users','AR dipilih · nominal tanpa pembobotan'],['payment','Pengeluaran Direncanakan',$outflow,'coins','AP dan biaya non-AP'],['projection','Proyeksi Kas Operasional',$totals['ending'],'chart','Setelah funding approved · bersyarat'],['surplus','Dana Surplus',$dailyTotal['surplus'],'bank','Dana bebas minimum sepanjang minggu'],['need','Kebutuhan Funding',$dailyTotal['need'],'chart','Puncak kebutuhan per rekening / tanggal']];
@endphp
<section class="wcw-master-kpis" aria-label="Ringkasan budget mingguan">
@foreach($cards as [$kind,$title,$value,$icon,$note])
@if($tab==='Budget Mingguan')<button type="button" class="wcw-master-kpi" data-budget-open="{{ $kind }}" data-company="all">@else<a class="wcw-master-kpi" href="{{ $tabUrl('Budget Mingguan').'&drawer='.$kind }}" data-premium-nav>@endif
<span class="wcw-master-symbol"><x-ui.icon :name="$icon"/></span><span><span class="wcw-master-label">{{ $title }}</span><strong data-budget-kpi="{{ $kind }}">{{ $money($value) }}</strong><small>{{ $note }}</small>@if($kind==='opening'&&$value===null&&$totals['opening_subtotal']!==null)<small>Subtotal terbukti {{ $money($totals['opening_subtotal']) }} · parsial</small>@endif</span>
@if($tab==='Budget Mingguan')</button>@else</a>@endif
@endforeach
</section>
