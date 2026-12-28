@if(collect($portfolios)->contains(fn($p)=>$p['enabled']))
<link rel="stylesheet" href="{{ asset('css/dashboard-document-portfolio.css') }}?v={{ filemtime(public_path('css/dashboard-document-portfolio.css')) }}">
@if(collect($portfolios)->contains(fn($p)=>in_array('DISPLAY_PREPARING',$p['issues']??[],true)))
@include('workspace.pages.dashboard-display-status',['dashboardDisplay'=>['status'=>collect($portfolios)->first()['display_status']??'PREPARING']])
@endif
<section class="dashboard-documents" aria-label="Analisis operasional AR dan AP" data-dashboard-document-portfolios>
@foreach($portfolios as $docModule=>$p)@if($p['enabled'])
@php
$docMoney=fn($v)=>app(\App\Support\OperationalDashboard::class)->money($v,$portfolioInput['currency']);
$docLink=fn($extra=[])=>route('workspace.show',array_merge(['module'=>$docModule,'mode'=>'operational','cutoff'=>$portfolioInput['cutoff'],'currency'=>$portfolioInput['currency'],'environment'=>$portfolioInput['environment'],'source_id'=>$portfolioInput['source_id']??null,'company_id'=>count($portfolioInput['company_ids'])===1?$portfolioInput['company_ids'][0]:null,'balance_basis'=>'snapshot','tab'=>$docModule==='ar'?'Dashboard AR':'Dashboard AP'] + (isset($portfolioInput['period_start']) ? ['date_from'=>$portfolioInput['period_start'],'date_to'=>$portfolioInput['cutoff']] : []),$extra));
$docNoun=$docModule==='ar'?'Piutang':'Utang';
@endphp
<x-ui.card :title="'Analisis '.strtoupper($docModule).' · '.$docNoun" :icon="$docModule==='ar'?'users':'coins'" :dot="$portfolioDots ?? false" :data-document-module="$docModule">
<x-slot:action>@if($p['status']!=='NOT_AUTHORIZED')<a class="v3-text-button" data-premium-nav href="{{ $docLink() }}">Lihat Detail →</a>@endif</x-slot:action>
@if($p['status']==='LOADING')
<div class="dashboard-document-metrics">
@foreach(['Outstanding', 'Lewat jatuh tempo', 'Jatuh tempo 7 hari berikutnya'] as $metric)
<a data-premium-nav href="{{ $docLink() }}"><span>{{ $metric }}</span><strong>Memuat…</strong></a>
@endforeach
</div>
@elseif($p['status']==='NOT_AUTHORIZED')<p class="dashboard-document-note">Hak akses {{ strtoupper($docModule) }} belum tersedia untuk seluruh perusahaan terpilih.</p>
@else
<div class="dashboard-document-metrics">
<a data-premium-nav href="{{ $docLink(['tab'=>$docModule==='ar'?'Outstanding AR':'Outstanding AP']) }}"><span>Outstanding</span><strong data-document-outstanding><span class="faros-amount">{{ $docMoney($p['display_amount']) }}</span></strong><small>{{ !$p['scope_complete']?'Jumlah invoice belum tersedia':($p['partial']?'Subtotal diketahui; total belum final':$p['open_count'].' invoice bersaldo positif') }}</small></a>
<a data-premium-nav href="{{ $docLink(['tab'=>'Daftar Invoice','due_state'=>'OVERDUE']) }}"><span>Lewat jatuh tempo</span><strong data-document-overdue><span class="faros-amount">{{ $docMoney($p['display_overdue']) }}</span></strong><small>{{ $p['overdue_partial']?'Subtotal diketahui; ':'' }}{{ $p['overdue_count'] }} invoice</small></a>
<a data-premium-nav href="{{ $docLink(['tab'=>'Daftar Invoice','due_state'=>'DUE_SOON']) }}"><span>Jatuh tempo 7 hari berikutnya</span><strong><span class="faros-amount">{{ $docMoney($p['scope_complete']?$p['due_soon']:null) }}</span></strong><small>{{ $p['due_soon_count'] }} invoice{{ $p['unknown']||$p['unknown_due']?' · saldo diketahui saja':'' }}</small></a>
</div>
<p class="dashboard-document-note">@if(isset($portfolioInput['period_start']))Posting invoice {{ $portfolioInput['period_start'] }} – {{ $portfolioInput['cutoff'] }} · @endif Saldo SAP saat snapshot {{ implode(', ',$p['as_of'])?:'belum terverifikasi' }} · {{ $p['documents'] - $p['excluded'] }} invoice · {{ $p['verified_sources'] }}/{{ $p['expected_sources'] }} sumber terverifikasi.</p>
@if(!$p['scope_complete'])<p class="dashboard-document-warning" role="status">{{ match (true) {
    in_array('SAP_LOCAL_CURRENCY_REQUIRED', $p['issues'], true) => \App\Support\OperationMessage::forCode('SAP_LOCAL_CURRENCY_REQUIRED'),
    in_array('EXTRACTION_DATES_DIFFER', $p['issues'], true) => 'Tanggal snapshot antar sumber berbeda. Pilih satu sumber untuk total yang sebanding.',
    default => 'Analisis pada sumber, mata uang atau cut-off terpilih belum lengkap. Buka modul terkait untuk status analisis.',
} }}</p>@endif
<details class="dashboard-document-details"><summary>Aging, status pencocokan &amp; cakupan bukti</summary>
<div class="dashboard-document-aging">@foreach(['not_due'=>'Belum jatuh tempo','0_30'=>'0–30 hari','31_60'=>'31–60 hari','61_90'=>'61–90 hari','90_plus'=>'>90 hari'] as $bucket=>$name)<a data-premium-nav href="{{ $docLink(['tab'=>$docModule==='ar'?'AR Aging':'AP Aging','aging_bucket'=>$bucket]) }}"><span>{{ $name }}</span><strong><span class="faros-amount">{{ $docMoney($p['scope_complete']?$p['aging'][$bucket]:null) }}</span></strong></a>@endforeach</div>
<p>{{ $p['done'] }} Matched · {{ $p['partial_matches'] }} Partial Match
@if($p['closed_unmatched'] ?? 0)
    · <a data-premium-nav href="{{ $docLink(['tab'=>'Daftar Invoice','matching_status'=>\App\Services\Reconciliation\ClosedInvoiceStatus::KEY]) }}">{{ $p['closed_unmatched'] }} {{ \App\Services\Reconciliation\ClosedInvoiceStatus::LABEL }}</a>
@endif
 · {{ $p['review'] }} Perlu Review · {{ $p['waiting'] }} Menunggu Data SAP · {{ $p['unmatched']+$p['discrepancy'] }} Unmatched/Selisih · {{ $p['excluded'] }} cancel dikecualikan.</p>
<p>{{ $p['unknown'] }} saldo native belum diketahui · {{ $p['unknown_due'] }} tanggal/cicilan belum lengkap · {{ $p['strict_unknown'] }} saldo historis masih memerlukan bukti. Aging 0–30 mencakup hari nol; overdue dimulai setelah hari jatuh tempo.</p>
<p>Angka mengikuti cakupan invoice snapshot; kelengkapan seluruh buku {{ $docModule==='ar'?'piutang':'utang' }} dan status tutup buku diperiksa terpisah. Jadwal jatuh tempo tidak otomatis menjadi forecast kas atau budget.</p>
@if(count($p['runs'])>1)<p>Sumber dalam agregasi: @foreach($p['runs'] as $run)<a data-premium-nav href="{{ $docLink(['source_id'=>$run['source_id'],'company_id'=>$run['company_id']]) }}">Sumber #{{ $run['source_id'] }}</a> @endforeach</p>@endif
</details>
@endif
</x-ui.card>
@endif @endforeach
</section>
@endif
