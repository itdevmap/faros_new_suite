@extends('layouts.dashboard-v3')
@section('title','Laporan Closing')
@section('content')
@php
use App\Services\Closing\{ClosingAccess,ClosingReport,ClosingSelection,ClosingTrendAccounts,ClosingMath as M};
use App\Services\Closing\ClosingDecimal as D;
$active=$input['tab'];$month=\Carbon\CarbonImmutable::parse($input['end_month'].'-01')->locale('id')->translatedFormat('F Y');
$label=$active==='cash-flow'?'Statement of Cash Flow':($active==='profit-loss'?'Profit & Loss Statement':'Tren COA Antar-SBU');
$trendPrepared=($display['status']??'READY')==='READY';
$canRead=$active==='cash-flow'?$report['cfReady']:($active==='profit-loss'?$report['plReady']:($trendPrepared&&!empty($report['sources'])));
$trendCanDetail=$canDetail&&empty($report['issues']);
$anchoredTrendKeys=$report['anchoredTrendKeys']??[];
$cashBalanceUsesAnchor=$report['cashBalanceUsesAnchor']??false;
$chart=[];$trendPartial=false;$trendUnavailable=[];
foreach($input['coa'] as $key){$account=$report['catalog'][$key]??null;if(!$account)continue;
    $individual=[];
    foreach($scope['companies'] as $c){
        if(!isset($report['series'][$key][$c->id]))continue;
        $individual[]=['key'=>$key,'label'=>$account['code'].' · '.$account['name'].' / '.$c->company_code,'company_id'=>$c->id,'basis'=>$account['basis'],'values'=>array_map(fn($p)=>$report['series'][$key][$c->id][$p]??null,$report['periods'])];
    }
    $hasValues=(bool)array_filter($individual,fn($series)=>(bool)array_filter($series['values'],fn($v)=>$v!==null));
    if(!$hasValues){$trendUnavailable[]=$account['code'].' · '.$account['name'].': '.($account['basis']===null?'Basis dan tanda nilai akun belum terverifikasi.':(in_array($account['basis'],['closing','gl_closing'],true)?'Saldo akhir memerlukan bukti histori yang lengkap.':'Data mutasi belum tersedia pada SBU/periode ini.'));}
    if($input['trend_mode']==='sbu'){
        array_push($chart,...$individual);
        $trendPartial=$trendPartial||!empty($report['issues']);
    }elseif($report['issues']||count($individual)!==count($scope['companies'])){
        // A source-qualified COA is not an implicit mapping to other companies.
        // Show original verified components; never relabel their subtotal as a total.
        $trendPartial=true;array_push($chart,...$individual);
    }else{
        $values=[];foreach($report['periods'] as $p){$parts=[];$complete=true;foreach($scope['companies'] as $c){$v=$report['series'][$key][$c->id][$p]??null;if($v===null)$complete=false;else $parts[]=$v;}$values[]=$complete&&$parts?D::sum($parts):null;}
        $chart[]=['key'=>$key,'label'=>$account['code'].' · '.$account['name'],'company_id'=>null,'basis'=>$account['basis'],'values'=>$values];
    }
}
@endphp
<link rel="stylesheet" href="{{ asset('css/closing.css') }}?v={{ filemtime(public_path('css/closing.css')) }}">
<section class="closing" data-closing data-closing-module="{{ asset('js/closing.js') }}?v={{ filemtime(public_path('js/closing.js')) }}" data-report-url="{{ route('closing.index') }}" data-status-url="{{ route('closing.status') }}" data-detail-url="{{ route('closing.detail') }}" data-journal-url="{{ route('closing.journal') }}" data-detail-allowed="{{ ($active==='coa-trend'?$trendCanDetail:$canDetail)?'1':'0' }}">
<header class="closing-heading"><div><p>FAROS V2 <span>Closing</span></p><h1>Laporan Closing</h1><h2>{{ $label }}</h2></div><span class="closing-lock"><x-ui.icon name="shield" :size="15"/> SAP Business One · Read-only</span></header>
<nav class="closing-tabs" aria-label="Laporan Closing">@foreach($tabs as $key=>$name)<a href="{{ route('closing.index',array_replace($input,['tab'=>$key])) }}" @if($active===$key) aria-current="page" @endif><x-ui.icon :name="$key==='coa-trend'?'chart':($key==='cash-flow'?'coins':'layers')" :size="20"/>{{ $name }}</a>@endforeach</nav>
<form action="{{ route('closing.index') }}" method="get" class="closing-filters" data-closing-filters>
<input type="hidden" name="tab" value="{{ $active }}">
@if($active==='coa-trend')<div class="closing-select-coa">@include('closing.selection',['kind'=>'coa','title'=>'COA','choices'=>collect($report['catalog'])->map(fn($a)=>['value'=>$a['key'],'label'=>$a['code'].' · '.$a['name'].' / '.implode(', ',$a['companies']),'note'=>ClosingTrendAccounts::basisLabel($a['basis']).(!empty($a['gl_fallback'])?' - basis laporan UNMAPPED':'').($a['mapped']?'':' · Belum dipetakan lintas SBU')])->values(),'selected'=>$input['coa']])</div>@endif
@if($active==='coa-trend')<label>Dari<input type="month" name="start_month" value="{{ $input['start_month'] }}" required></label>@endif
<label>{{ $active==='coa-trend'?'Sampai':'Periode' }}<input type="month" name="end_month" value="{{ $input['end_month'] }}" required></label>
@include('closing.selection',['kind'=>'company_ids','title'=>'SBU','choices'=>$companies->map(fn($c)=>['value'=>(string)$c->id,'label'=>$c->company_code.' · '.$c->company_name,'note'=>'Master aktif, sesuai hak akses']),'selected'=>array_map('strval',$input['company_ids'])])
<label>Mata Uang<select name="currency" required>@if(!$currencies)<option value="">Belum dikonfigurasi</option>@endif @foreach($currencies as $cur)<option @selected($cur===$input['currency'])>{{ $cur }}</option>@endforeach</select></label>
@if($active==='coa-trend')<label>Interval<select name="interval"><option value="monthly">Bulanan</option></select></label><label>Mode<select name="trend_mode"><option value="consolidated" @selected($input['trend_mode']==='consolidated')>Konsolidasi</option><option value="sbu" @selected($input['trend_mode']==='sbu')>Per SBU</option></select></label>@else<input type="hidden" name="trend_mode" value="{{ $input['trend_mode'] }}">@foreach($input['coa'] as $key)<input type="hidden" name="coa[]" value="{{ $key }}">@endforeach @endif
<div class="closing-filter-actions"><button type="submit" class="closing-primary">Terapkan</button><a href="{{ route('closing.index',['tab'=>$active]) }}">Reset</a></div>
<div class="closing-selected-tags" data-closing-tags aria-label="COA terpilih" aria-live="polite">@if($active==='coa-trend')@foreach($input['coa'] as $key)<span class="closing-tag">{{ isset($report['catalog'][$key])?$report['catalog'][$key]['code'].' · '.$report['catalog'][$key]['name']:$key }}</span>@endforeach @endif</div><p class="closing-filter-error" role="alert" data-closing-filter-error hidden></p>
</form>
@if(isset($coaCatalog))
<div class="closing-provenance" data-closing-coa-catalog-status><span>Master COA: {{ count($coaCatalog['catalog']) }} akun tersedia. Daftar akun dapat dipilih selama grafik disiapkan.</span><details><summary>Ketersediaan master per SBU</summary><ul>@foreach($coaCatalog['masters'] as $master)<li>{{ $master['company'] }}: {{ $master['accounts'] }} akun; sinkronisasi {{ \Carbon\CarbonImmutable::parse($master['captured_at'],'UTC')->setTimezone('Asia/Jakarta')->format('d M Y H:i') }} WIB.</li>@endforeach @foreach($coaCatalog['issues'] as $issue)<li>{{ $issue['company'] }}: {{ $issue['code']==='COA_MASTER_UNAVAILABLE'?'Master COA terverifikasi belum tersedia untuk periode ini.':ClosingSelection::message($issue['code']) }}</li>@endforeach</ul></details></div>
@endif
@if($errors->any())<p class="closing-warning" role="alert">{{ $errors->first() }}</p>@endif
<div class="closing-provenance"><span><i></i> Sumber: snapshot SAP read-only · {{ $scope['environment'] }}</span><span>Periode {{ $input['start'] }} – {{ $input['end'] }}</span><details><summary>Sumber terverifikasi &amp; kelengkapan ({{ count($report['sources']) }}/{{ count($scope['ids']) }} SBU)</summary><ul>@foreach($report['sources'] as $source)<li>{{ $source['company'] }} · {{ $source['company_db'] }} · Sumber #{{ $source['source_id'] }} · snapshot {{ $source['snapshot_id'] }}<br>Sinkronisasi {{ \Carbon\CarbonImmutable::parse($source['captured_at'],'UTC')->setTimezone('Asia/Jakarta')->format('d M Y H:i') }} WIB · cakupan {{ $source['period_start'] }} – {{ $source['period_end'] }}</li>@endforeach @foreach($report['issues'] as $issue)<li>{{ $issue['company'] }}: {{ ClosingSelection::message($issue['code']) }}</li>@endforeach</ul></details></div>
@if($active!=='coa-trend')
<details class="closing-provenance" data-closing-definition><summary>Aturan laporan &amp; status konfigurasi</summary><ul>
@forelse($report['sources'] as $source)
<li><strong>{{ $source['company'] }} · {{ ($source['definition_status']??'configured')==='provisional'?'Aturan sementara':'Aturan dikonfigurasi' }}</strong> · revisi {{ $source['definition_revision']??'—' }}<br>{{ implode('; ',$source['definition_rules']??[]) }}@if(($source['cash_flow_method']??null)==='direct')<br>Cash Flow: metode langsung.@endif</li>
@empty<li>Definisi sumber belum tersedia. Ketentuan bawaan konfigurasi: {{ implode('; ',app(\App\Services\Closing\ClosingDefinition::class)->labels(config('closing.defaults',[]))) }}.@if(config('closing.defaults.cash_flow.method')==='direct') Cash Flow: metode langsung.@endif<br>Override sumber dan kelengkapan data diperiksa saat persiapan laporan.</li>@endforelse
</ul><p>Aturan dapat disesuaikan per sumber dan COA oleh pengelola konfigurasi. Status ini belum menyatakan kecocokan dengan laporan resmi SAP. Akun lain yang belum dipetakan tetap ditandai belum lengkap.</p></details>
@endif
@if(($display['status']??'READY')==='PREPARING')<section class="closing-warning" role="status" data-closing-preparing><strong>Menyiapkan laporan Closing…</strong><p data-closing-preparing-message>Snapshot sedang diperiksa oleh worker. Halaman akan diperbarui saat hasil tersedia; proses ini dapat memerlukan beberapa menit.</p><span class="closing-skeleton"></span><a href="{{ request()->fullUrl() }}">Periksa kembali</a></section>
@elseif(!$canRead||($active==='coa-trend'&&!empty($report['issues'])))<section class="closing-warning" role="status"><strong>Data laporan belum lengkap</strong><p>Nilai yang belum memiliki dasar terverifikasi ditampilkan sebagai N/A. Periksa cakupan periode, mata uang, dan definisi laporan pada sumber yang dipilih.</p><details @if($active!=='profit-loss') open @endif><summary>Kebutuhan data per SBU</summary><ul>@foreach($report['issues'] as $issue)<li>{{ $issue['company'] }} · {{ ClosingSelection::message($issue['code']) }}</li>@endforeach @foreach($active==='cash-flow'?$report['cfIssues']:($active==='profit-loss'?$report['plIssues']:[]) as $issue)<li>{{ $issue }}</li>@endforeach</ul></details></section>@endif
@if($active!=='coa-trend')
<div class="closing-kpis {{ $active==='profit-loss'?'closing-kpis-pl':'' }}">
@php($cards=$active==='cash-flow'?['opening'=>'Saldo Awal Kas','netCash'=>'Arus Kas Bersih','closing'=>'Saldo Akhir Kas']:['revenue'=>'Pendapatan','gross'=>'Laba Kotor','net'=>'Laba Bersih','gross_margin'=>'Gross Profit Margin','operating_margin'=>'Operating Profit Margin','net_margin'=>'Net Profit Margin'])
@foreach($cards as $key=>$name)@php($margin=str_contains($key,'margin'))@php($value=$active==='cash-flow'?$report[$key]:$report['metrics'][$key])<article class="closing-kpi"><span class="closing-kpi-icon"><x-ui.icon :name="$margin?'chart':'coins'" :size="24"/></span><div><h3>{{ $name }}</h3><strong title="{{ $value===null?'Belum tersedia':$value }}">{{ $margin?M::percent($value):($value===null?'N/A':($input['currency']==='IDR'?'Rp ':'').M::money($value)) }}</strong>@if($margin&&$value!==null&&$report['previousMetrics']&&$report['previousMetrics'][$key]!==null)@php($change=bcsub($value,$report['previousMetrics'][$key],8))<small>{{ bccomp($change,'0',8)>=0?'+':'' }}{{ str_replace('%','',M::percent($change)) }} pp vs bulan sebelumnya</small>@else<small>{{ $value===null?($margin&&$report['plReady']&&$report['metrics']['revenue']!==null&&D::cmp($report['metrics']['revenue'],'0')===0?'Pendapatan bersih nol':'Dasar laporan belum tersedia'):($margin?'Laba / pendapatan bersih konsolidasi':$input['currency'].' · '.$month) }}</small>@endif</div></article>@endforeach
</div>
@endif
<div class="closing-body" data-closing-body>
<div class="closing-report-column">
@if($active==='profit-loss')
@include('closing.pnl-journal-references')
@endif
@if($active==='profit-loss'&&!$report['issues']&&!empty($report['plActivity']))
@include('closing.pnl-activity')
@endif
@if($active==='coa-trend')
<section class="closing-card closing-chart-card"><header><h3>Tren COA Terpilih</h3><span>{{ $input['trend_mode']==='sbu'?'Per SBU':'Konsolidasi' }} · {{ $input['currency']?:'Mata uang belum tersedia' }}</span></header>@if($trendPartial)<p class="closing-warning" role="status" data-closing-trend-partial>Grafik menampilkan data per SBU yang tersedia dan terverifikasi. COA antarperusahaan belum dipetakan atau ada sumber yang belum lengkap. <strong>Total konsolidasi tetap N/A.</strong>@if(!$trendCanDetail) Pilih SBU yang datanya lengkap untuk membuka rincian transaksi.@endif</p>@endif
@if($anchoredTrendKeys)<p class="closing-caption">Saldo COA menggunakan saldo akhir SAP dan mutasi periode yang terverifikasi. Saldo bulan sebelumnya dihitung dari saldo akhir dikurangi mutasi periode.</p>@endif
@if($trendUnavailable)<ul class="closing-caption" data-closing-trend-unavailable>@foreach($trendUnavailable as $reason)<li>{{ $reason }}</li>@endforeach</ul>@endif
@if(collect($input['coa'])->contains(fn($key)=>!empty($report['catalog'][$key]['gl_fallback'])))<p class="closing-caption" data-closing-gl-basis><strong>Saldo GL (debit - kredit).</strong> Nilai negatif menunjukkan neto kredit. Akun induk mencakup posting langsung dan akun anak sesuai hierarki SAP. Basis laporan Finance tetap <strong>UNMAPPED</strong>; saldo GL memerlukan histori jurnal lengkap.</p>@endif
<p class="closing-caption" data-closing-applied-coa><strong>COA ditampilkan:</strong> {{ collect($input['coa'])->map(fn($key)=>isset($report['catalog'][$key])?$report['catalog'][$key]['code'].' · '.$report['catalog'][$key]['name']:$key)->implode('; ') ?: 'Belum ada COA dipilih' }}</p><p class="closing-caption">Mutasi periode untuk P&amp;L; saldo akhir hanya dengan bukti sejarah lengkap. COA berbeda ditampilkan sebagai seri terpisah.</p><div data-closing-chart class="closing-chart" aria-label="Grafik tren COA"><p class="closing-empty">{{ !$input['coa']?'Pilih satu atau beberapa COA, lalu klik Terapkan.':'Memuat grafik…' }}</p></div><div data-closing-legend class="closing-legend" aria-label="Legenda seri"></div></section>
<section class="closing-card"><header><h3>Perbandingan Seluruh SBU</h3><span>{{ $month }}</span></header><div class="closing-table-scroll"><table class="closing-matrix"><thead><tr><th>SBU</th>@foreach($input['coa'] as $key)@if(isset($report['catalog'][$key]))<th>{{ $report['catalog'][$key]['code'] }}<small>{{ $report['catalog'][$key]['name'] }}</small><small>{{ ClosingTrendAccounts::basisLabel($report['catalog'][$key]['basis']) }} · {{ $input['currency'] }}</small></th><th>Perubahan<small>vs bulan sebelumnya</small></th>@endif @endforeach</tr></thead><tbody>
@foreach($companies as $company)<tr><th>{{ $company->company_code }}<small>{{ $company->company_name }}</small></th>@foreach($input['coa'] as $key)@if(isset($report['catalog'][$key]))@php($cell=$report['matrix'][$company->id][$key]??null)<td>@if(in_array($company->id,$scope['ids'],true))<button type="button" class="closing-amount" data-closing-target="{{ $key }}" data-company="{{ $company->id }}" data-period="{{ $input['end_month'] }}" data-label="{{ $report['catalog'][$key]['code'].' · '.$report['catalog'][$key]['name'] }}" @disabled(!$trendCanDetail||isset($anchoredTrendKeys[$key])||!$canRead||($cell['amount']??null)===null)>{{ M::money($canRead?($cell['amount']??null):null) }}</button>@else<span class="closing-caption">Di luar filter</span>@endif</td><td>{{ M::money($canRead?($cell['change']??null):null) }}</td>@endif @endforeach</tr>@endforeach
</tbody><tfoot><tr><th>Total SBU terpilih</th>@foreach($input['coa'] as $key)@if(isset($report['catalog'][$key]))@php($totalSeries=collect($chart)->first(fn($s)=>$s['key']===$key&&$s['company_id']===null))@php($parts=array_map(fn($c)=>$report['matrix'][$c->id][$key]['amount']??null,$scope['companies']->all()))@php($total=$canRead&&!$report['issues']&&$parts&&!in_array(null,$parts,true)?D::sum($parts):null)<td><button type="button" class="closing-amount" data-closing-target="{{ $key }}" data-period="{{ $input['end_month'] }}" data-label="{{ $report['catalog'][$key]['code'].' · '.$report['catalog'][$key]['name'] }}" @disabled(!$canDetail||isset($anchoredTrendKeys[$key])||$total===null)>{{ M::money($total) }}</button></td><td>—</td>@endif @endforeach</tr></tfoot></table></div>@unless($input['coa'])<p class="closing-empty">Kolom COA akan muncul setelah filter diterapkan.</p>@endunless</section>
@else
<section class="closing-card closing-statement"><div class="closing-table-scroll"><table><thead><tr><th>COA / Deskripsi</th><th>{{ $month }} ({{ $input['currency']?:'N/A' }})</th></tr></thead><tbody>
@php($groups=$active==='cash-flow'?ClosingReport::CF_GROUPS:ClosingReport::PL_GROUPS)
@foreach($groups as $key=>$name)@php($children=$active==='cash-flow'?($report['cfItems'][$key]??[]):($report['plAccounts'][$key]??[]))
<tr class="closing-group"><th><button type="button" class="closing-expand" aria-expanded="true" data-closing-group="{{ $key }}" aria-label="Buka/tutup {{ $name }}">⌄</button>{{ $name }}</th><td><button type="button" class="closing-amount" data-closing-target="group:{{ $key }}" data-label="{{ $name }}" @disabled(!$canDetail||!$canRead)>{{ M::money($canRead?($active==='cash-flow'?$report['cf'][$key]:$report['pl'][$key]):null) }}</button></td></tr>
@foreach($children as $child)<tr data-closing-parent="{{ $key }}" data-closing-ancestors="{{ json_encode($child['ancestors']??[]) }}"><th class="closing-child" style="--closing-depth:{{ $child['depth']??0 }}">@if($child['has_children']??false)<button type="button" class="closing-expand" aria-expanded="true" data-closing-node="{{ $child['key'] }}" aria-label="Buka/tutup COA {{ $child['code'] }}">⌄</button>@endif{{ $child['code'] }} <span>{{ $child['name'] }}</span></th><td><button type="button" class="closing-amount" data-closing-target="{{ $active==='cash-flow'?'item:'.$child['key']:$child['key'] }}" data-label="{{ $child['code'].' · '.$child['name'] }}" @disabled(!$canDetail||!$canRead)>{{ M::money($canRead?$child['amount']:null) }}</button></td></tr>@endforeach
@if($active==='profit-loss'&&$key==='cogs')<tr class="closing-subtotal"><th>Laba Kotor</th><td>{{ M::money($report['metrics']['gross']) }}</td></tr>@endif
@if($active==='profit-loss'&&$key==='operating_expense')<tr class="closing-subtotal"><th>Laba Operasi</th><td>{{ M::money($report['metrics']['operating']) }}</td></tr>@endif
@endforeach
@if($active==='profit-loss')<tr class="closing-final"><th>Laba Bersih</th><td>{{ M::money($report['metrics']['net']) }}</td></tr>@else
<tr class="closing-subtotal"><th>Arus Kas Bersih</th><td>{{ M::money($report['netCash']) }}</td></tr>
@foreach(['opening'=>'Saldo Awal Kas','closing'=>'Saldo Akhir Kas'] as $key=>$name)<tr class="{{ $key==='closing'?'closing-final':'' }}"><th>{{ $name }}</th><td><button type="button" class="closing-amount" data-closing-target="balance:{{ $key }}" data-label="{{ $name }}" @disabled(!$canDetail||$cashBalanceUsesAnchor||$report[$key]===null)>{{ M::money($report[$key]) }}</button></td></tr>@endforeach @endif
</tbody></table></div><div class="closing-access-note"><x-ui.icon name="info" :size="24"/><p><strong>Detail transaksi · Read-only</strong><br>{{ $canDetail?'Klik nominal group atau COA untuk menelusuri jurnal pembentuknya.':'Akses rincian memerlukan permission closing.detail.view dan akses seluruh SBU terpilih.' }}@if($active==='cash-flow')<br>{{ $cashBalanceUsesAnchor?'Saldo akhir dihitung dari saldo COA SAP dan jurnal setelah cut-off. Saldo awal dihitung dari saldo akhir dan mutasi periode.':($report['cashReconciled']?'Saldo awal + arus kas bersih + penyesuaian = saldo akhir pada snapshot ini.':'Rekonsiliasi saldo kas belum terverifikasi. Jurnal umum tidak dianggap sebagai klasifikasi cash flow.') }}@endif</p></div></section>
@endif
</div>
<aside class="closing-card closing-detail" aria-label="{{ $active==='coa-trend'?'Detail Tren COA':($active==='cash-flow'?'Detail Transaksi':'Detail Transaksi COA') }}" data-closing-detail hidden tabindex="-1"><header><h3>{{ $active==='coa-trend'?'Detail Tren COA':($active==='cash-flow'?'Detail Transaksi':'Detail Transaksi COA') }}</h3><button type="button" class="closing-close" data-closing-close aria-label="Tutup detail">×</button></header><div class="closing-detail-context" data-closing-detail-context></div><div class="closing-detail-total"><span>Total Nilai Laporan</span><strong data-closing-detail-total>—</strong></div>
<div class="closing-detail-tabs" role="tablist" aria-label="Rincian tren" @if($active!=='coa-trend') hidden @endif><button role="tab" aria-selected="true" data-closing-detail-tab="transactions" type="button">Transaksi</button><button role="tab" aria-selected="false" data-closing-detail-tab="companies" type="button">Per SBU</button></div>
<form class="closing-detail-search" data-closing-detail-search><label class="visually-hidden" for="closing-detail-q">Cari transaksi</label><input type="search" id="closing-detail-q" name="q" maxlength="100" placeholder="Cari jurnal, dokumen, partner, referensi…"><button type="submit">Cari</button></form>
<div class="closing-detail-loading" data-closing-detail-loading role="status" hidden><span class="closing-skeleton"></span><span class="closing-skeleton"></span><span class="closing-skeleton"></span>Memuat rincian terverifikasi…</div><p class="closing-warning" data-closing-detail-error role="alert" hidden></p>
<div data-closing-detail-results></div><div class="closing-detail-pagination" data-closing-detail-pagination></div><div data-closing-journal hidden class="closing-journal" tabindex="-1"></div>
</aside></div>
<footer class="closing-footer"><span>Data dari snapshot FAROS · Tidak ada posting SAP</span><span>Agregasi manajemen; eliminasi intercompany dan konsolidasi legal belum diterapkan.</span></footer>
<script type="application/json" data-closing-state>{!! json_encode(['input'=>$input,'chart'=>$chart,'anchorKeys'=>$anchoredTrendKeys,'periods'=>$report['periods'],'ready'=>$canRead,'canDetail'=>$active==='coa-trend'?$trendCanDetail:$canDetail],JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_HEX_QUOT) !!}</script>
</section>
@endsection
