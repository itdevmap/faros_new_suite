@extends('layouts.dashboard-v3')
@section('title', 'Dashboard 2 — Konsolidasi Saldo Bank')
@section('content')
<link rel="stylesheet" href="{{ asset('css/bank-consolidation.css') }}?v={{ filemtime(public_path('css/bank-consolidation.css')) }}">
@php
$group=$model['groups'][$currency]??[];
$money=fn($v)=>$v===null?'N/A':app(\App\Support\OperationalDashboard::class)->money($v,$currency);
$labels=['VALID'=>'Saldo valid / terverifikasi','REVIEW'=>'Perlu review (saldo / GL)','PROVISIONAL'=>'Data sementara','MISSING'=>'Belum tersedia'];
$counts=$group['counts']??array_fill_keys(array_keys($labels),0);$n=$group['accounts']??(int)$accountSummary->where('currency_code',$currency)->sum('account_count');
$link=fn($extra)=>route('dashboard.bank-consolidation',array_merge(request()->except(['refresh','format','status','issue']),$extra));
$sum=fn($rows,$key)=>count($values=array_values(array_filter(array_column($rows,$key),fn($v)=>$v!==null)))?\App\Support\Decimal::sum($values):null;
$scopeRows=array_values(array_filter($model['rows']??[],fn($r)=>$r['currency']===$currency));
$review=count(array_filter($scopeRows,fn($r)=>$r['difference']!==null&&\App\Support\Decimal::cmp($r['difference'],'0')!==0));
$unfinished=count(array_filter($scopeRows,fn($r)=>($r['unfinished']??0)>0));
$stops=['#0bc34d','#ffc027','#2794ee','#b5bfc1'];$offset=0;$stopsText=[];
foreach(array_values($counts) as $i=>$count){$end=$offset+($n?$count/$n*100:0);$stopsText[]=$stops[$i].' '.$offset.'% '.$end.'%';$offset=$end;}
@endphp
<div class="d2" data-bank-consolidation data-display-revision="{{ $revision }}" data-display-status="{{ !empty($model['pending'])?'PREPARING':$display['status'] }}">
<section class="v3-page-header d2-header"><button type="button" class="v3-page-symbol" data-v3-sidebar-toggle aria-controls="v3-primary-nav" aria-expanded="true" aria-label="Ciutkan navigasi"><x-ui.icon name="chart" :size="36"/></button><div><h1>Dashboard 2 — Konsolidasi Saldo Bank</h1><p>Saldo bank, bukti sumber, dan tindak lanjut seluruh perusahaan dalam scope.</p><small>DATA OPERASIONAL FAROS · {{ $input['environment'] }} · Cut-off {{ $input['cutoff'] }} · SAP read-only</small></div><img class="v3-skyline" src="{{ asset('images/v3-skyline.svg') }}" alt="" aria-hidden="true"><a class="v3-refresh" href="{{ $link([]) }}" aria-label="Muat ulang ringkasan"><x-ui.icon name="sync" :size="18"/></a></section>
<div class="d2-disclosure"><x-ui.icon name="info" :size="16"/> Tampilan {{ count($input['company_ids'])>1?'global':'perusahaan terpilih' }}. Saldo terverifikasi hanya pada cut-off yang dipilih; saldo sementara terpisah. Mata uang {{ $currency }}.</div>
@if(session('status'))<p role="status">{{ session('status') }}</p>@endif
@if(!empty($data['issue']))<p class="d2-table-note">Detail difilter: {{ $data['issue']==='difference'?'hanya selisih Bank–GL yang terukur':'saldo bank terverifikasi dengan GL belum tersedia' }}. <a href="{{ $link([]) }}">Hapus filter</a></p>@endif
@if($errors->any())<p role="alert">{{ $errors->first() }}</p>@endif
@if($display['status']!=='READY' || !empty($model['pending']))
<div class="d2-pending" role="status" aria-live="polite"><strong>{{ ($display['status']==='PREPARING' || !empty($model['pending']))?'Menyiapkan konsolidasi saldo…':'Ringkasan belum tersedia' }}</strong><span data-d2-message>{{ ($display['status']==='PREPARING' || !empty($model['pending']))?'Pemeriksaan bukti berlangsung di worker. Halaman diperbarui setelah siap.':'Periksa worker rekonsiliasi dan bukti sumber, lalu coba muat ulang.' }}</span><button type="button" class="v3-global-apply" data-d2-retry hidden>Coba lagi</button><a href="{{ $link([]) }}">Muat ulang</a></div>
@endif
@if($model && $display['status']==='REFRESHING')<p class="d2-table-note">Menampilkan hasil terakhir yang disiapkan {{ $display['prepared_at'] }} UTC sambil memperbarui bukti. Status sementara dan N/A tetap berlaku.</p>@endif
<section class="d2-kpis" aria-label="Indikator konsolidasi">
@foreach([['bank','Total Saldo Bank (Terverifikasi)',$money($group['verified']??null),$model?($group['verified_known']??0).' / '.$n.' rekening tepat cut-off':'Bukti saldo sedang diperiksa'],['coins','Saldo Sementara (Belum Terverifikasi)',$money($group['provisional']??null),$model?($group['provisional_known']??0).' rekening · dikecualikan dari saldo valid':'Bukti saldo sedang diperiksa'],['bank','Total Perusahaan',(string)count($input['company_ids']),'Seluruh perusahaan dalam scope'],['statement','Total Rekening Aktif',(string)($model['account_count']??$accountSummary->sum('account_count')),'Semua mata uang · '. $n.' rekening '.$currency]] as [$icon,$title,$value,$note])
<article class="d2-card d2-kpi"><span class="d2-icon"><x-ui.icon :name="$icon" :size="32"/></span><div><h2>{{ $title }}</h2><strong>{{ $value }}</strong><small>{{ $note }}</small></div></article>
@endforeach
</section>

<div class="d2-main-grid">
<section class="d2-card d2-company-panel"><header><h2><x-ui.icon name="bank"/>Konsolidasi Saldo Bank per Perusahaan</h2><div class="d2-panel-actions"><button type="button" data-d2-expand @disabled(!$model)>Saldo per Rekening</button>@if($canExport && $model)<a href="{{ $link(['format'=>'csv','status'=>$data['status']??null,'issue'=>$data['issue']??null]) }}">↓ Ekspor</a>@endif</div></header>
<details class="d2-filter-drawer" @if(!empty($data['q'])||!empty($data['status'])||!empty($data['issue'])) open @endif><summary>Filter rekening, mata uang, pencarian & urutan · {{ $currency }}</summary><form method="get" class="d2-filters" action="{{ route('dashboard.bank-consolidation') }}">
<label>Cut-off<input type="date" name="cutoff" value="{{ $input['cutoff'] }}" max="{{ now('Asia/Jakarta')->toDateString() }}"></label>
@if(!empty($data['issue']))<input type="hidden" name="issue" value="{{ $data['issue'] }}">@endif<input type="hidden" name="environment" value="{{ $input['environment'] }}">@if($input['source_id'])<input type="hidden" name="source_id" value="{{ $input['source_id'] }}">@endif @if(count($input['company_ids'])===1)<input type="hidden" name="company_id" value="{{ $input['company_ids'][0] }}">@endif
<label>Cari perusahaan / rekening<input type="search" name="q" value="{{ $data['q']??'' }}" placeholder="Nama, bank, enam digit, COA"></label>
<label>Mata uang<select name="currency">@foreach(array_unique(array_merge($currencies,[$currency])) as $cur)<option @selected($cur===$currency)>{{ $cur }}</option>@endforeach</select></label>
<label>Status<select name="status"><option value="">Semua status</option>@foreach($labels as $key=>$label)<option value="{{ $key }}" @selected(($data['status']??'')===$key)>{{ $label }}</option>@endforeach</select></label>
<label>Urutkan<select name="sort">@foreach(['company'=>'Perusahaan','accounts'=>'Jumlah rekening','verified'=>'Saldo terverifikasi','difference'=>'Selisih'] as $key=>$label)<option value="{{ $key }}" @selected(($data['sort']??'company')===$key)>{{ $label }}</option>@endforeach</select></label>
<label>Arah<select name="direction"><option value="asc">Naik</option><option value="desc" @selected(($data['direction']??'asc')==='desc')>Turun</option></select></label><button type="submit">Terapkan</button><a href="{{ $link(['q'=>null,'status'=>null,'issue'=>null]) }}">Reset</a>
</form></details>
<p class="d2-table-note">{{ $currency }} · N/A berarti bukti belum lengkap. Nilai yang tersedia adalah subtotal; bukan total lengkap bila cakupan kurang.</p>
<div class="d2-table-scroll"><table class="d2-table"><thead><tr><th>No.</th><th>Perusahaan</th><th>Jumlah<br>Rekening</th><th>Saldo Rekening Koran<br>Terverifikasi</th><th>Saldo Rekening Koran<br>Sementara</th><th>Saldo SAP GL</th><th>Selisih<br>(Bank vs GL)</th><th>Status</th><th>Aksi</th></tr></thead><tbody>
@forelse($visible as $company)
<?php $g=$company['groups'][$currency]??[]; ?>
<tr><td>{{ $loop->iteration }}</td><td><button class="d2-company-toggle" type="button" data-d2-company="{{ $company['id'] }}" aria-expanded="false" aria-controls="d2-company-{{ $company['id'] }}">{{ $company['code'] }} <span>⌄</span></button></td><td>{{ $company['accounts'] }}</td><td>{{ $money($g['verified']??null) }}<small>{{ $g['verified_known']??0 }}/{{ $g['accounts']??0 }} rekening {{ $currency }}</small></td><td>{{ $money($g['provisional']??null) }}</td><td>{{ $money($g['gl']??null) }}<small>{{ $g['gl_known']??0 }}/{{ $g['accounts']??0 }} rekening</small></td><td>{{ $money($g['difference']??null) }}<small>{{ $g['difference_known']??0 }}/{{ $g['accounts']??0 }} pasangan</small></td><td><span class="d2-badge">{{ ($g['counts']['REVIEW']??0)?'Perlu review':(($g['counts']['PROVISIONAL']??0)?'Data sementara':(($g['counts']['MISSING']??0)||!$g?'Belum lengkap':'Sesuai')) }}</span></td><td><button type="button" class="d2-detail-toggle" data-d2-company="{{ $company['id'] }}" aria-expanded="false" aria-controls="d2-company-{{ $company['id'] }}" aria-label="Lihat rekening {{ $company['code'] }}"><x-ui.icon name="search" :size="16"/></button></td></tr>
<tr id="d2-company-{{ $company['id'] }}" class="d2-detail" hidden><td colspan="9"><strong>{{ $company['name'] }} · {{ $currency }}</strong><table><thead><tr><th>Bank / Rekening</th><th>COA</th><th>Terverifikasi</th><th>Sementara / tanggal bukti</th><th>GL / selisih</th><th>Bukti / status</th></tr></thead><tbody>
@forelse($company['visible_rows'] as $r)<tr><td><a href="{{ $r['url'] }}">{{ $r['bank'] }} · {{ $r['account'] }}</a><small>{{ $r['currency'] }} · Sumber #{{ $r['source_id'] }}</small></td><td>{{ $r['coa']??'Belum dipetakan' }}</td><td>{{ $money($r['verified']) }}</td><td>{{ $money($r['provisional']) }}<small>{{ $r['evidence_date']??'Tidak tersedia' }}</small></td><td>{{ $money($r['gl']) }}<small>Selisih {{ $money($r['difference']) }}</small></td><td><span class="d2-badge">{{ $labels[$r['status']] }}</span><small>{{ $r['reason'] }}</small><small>{{ str_replace('lihat status pengambilan GL di atas','buka Bank-to-GL untuk rincian bukti',$r['gl_reason']) }}</small><small>Batas snapshot SAP {{ $r['snapshot_cutoff']??'Tidak tersedia' }}</small><small>Sync {{ $r['last_sync']??'Belum tersedia' }} UTC</small>@if($r['source_url'])<a href="{{ $r['source_url'] }}">Dokumen sumber ↗</a>@endif<small>{{ $r['unfinished']===null?'Finalisasi transaksi belum dapat diperiksa':$r['unfinished'].' matched belum final (bulan terpilih)' }}</small></td></tr>@empty<tr><td colspan="6">Tidak ada rekening dalam mata uang/filter ini.</td></tr>@endforelse
</tbody></table></td></tr>
@empty
@if(!$model)
@foreach($companies->whereIn('id',$input['company_ids']) as $company)
<tr data-d2-company-pending><td>{{ $loop->iteration }}</td><td>{{ $company->company_code }}</td><td>{{ $accountSummary->where('company_id',$company->id)->sum('account_count') }}</td><td colspan="5">Bukti saldo sedang diperiksa · {{ $currency }} · belum ada nilai terverifikasi</td><td>—</td></tr>
@endforeach
@else
<tr><td colspan="9">Tidak ada perusahaan sesuai filter.</td></tr>
@endif
@endforelse
</tbody><tfoot><tr><td colspan="3">Subtotal tersedia · {{ count($input['company_ids']) }} perusahaan · {{ $currency }}</td><td>{{ $money($group['verified']??null) }}</td><td>{{ $money($group['provisional']??null) }}</td><td>{{ $money($group['gl']??null) }}</td><td>{{ $money($group['difference']??null) }}</td><td colspan="2">{{ $group['difference_known']??0 }}/{{ $n }} pasangan</td></tr></tfoot></table></div>
<p class="d2-table-note">KPI dan total mencakup scope perusahaan; pencarian/status menyaring detail. Rekening dalam mata uang lain tetap dapat dipilih melalui filter. COA bersama tidak dijumlah ganda. Selisih hanya dari pasangan lengkap; bukan pengurangan subtotal dengan cakupan berbeda. @if(($group['difference_known']??0)>0) Bank berpasangan {{ $money($group['paired_bank']??null) }} − GL berpasangan {{ $money($group['paired_gl']??null) }} = {{ $money($group['difference']) }}.@endif</p>
</section>
<aside class="d2-right"><section class="d2-card"><header><h2><x-ui.icon name="chart"/>Ringkasan Rekening Bank <small>({{ $currency }})</small></h2></header><div class="d2-donut-panel"><div class="d2-donut" style="background:conic-gradient({{ $n?implode(',',$stopsText):'#e3ece8 0% 100%' }})" role="img" aria-label="{{ $n }} rekening; {{ implode(', ',array_map(fn($key)=>$labels[$key].' '.$counts[$key],array_keys($labels))) }}"><div><strong>{{ $model?$n:'—' }}</strong><span>Rekening</span></div></div><ul>@foreach($labels as $key=>$label)<li><a href="{{ $link(['status'=>$key]) }}"><i style="background:{{ $stops[$loop->index] }}"></i>{{ $label }}</a><strong>{{ $model?$counts[$key]:'—' }}</strong><span>{{ $n?number_format($counts[$key]/$n*100,1,',','.').' %':'—' }}</span></li>@endforeach</ul></div><p class="d2-table-note">Valid = bank terbukti dan GL sesuai. Bank approved dengan selisih / GL belum lengkap masuk review.</p></section>
<section class="d2-card"><header><h2><x-ui.icon name="chart"/>Tindak Lanjut Prioritas</h2><a href="{{ $link(['status'=>null]) }}">Lihat semua →</a></header><div class="d2-followups">
@foreach([['REVIEW','Selisih Bank vs GL',$review],['PROVISIONAL','Saldo sementara, menunggu statement',$counts['PROVISIONAL']],['MISSING','Statement belum tersedia / bukti belum valid',$counts['MISSING']]] as [$key,$label,$count])<a href="{{ $link(['status'=>$key,'issue'=>$key==='REVIEW'?'difference':null]) }}"><span>{{ $label }}</span><strong>{{ $model?$count:'—' }} rekening</strong><span>→</span></a>@endforeach
<a href="#d2-finalization" data-d2-finalization><span>Perlu finalisasi rekonsiliasi</span><strong>{{ $model?$unfinished:'—' }} rekening</strong><span>→</span></a></div><small class="d2-table-note">Status saldo rekening berbeda dari matching transaksi. @if($model)<a href="{{ $link(['issue'=>'gl_missing']) }}">{{ count(array_filter($scopeRows,fn($r)=>$r['verified']!==null&&$r['gl']===null)) }} rekening menunggu bukti GL</a>.@endif</small></section></aside>
</div>
<div class="d2-bottom-grid"><section class="d2-card d2-trend"><header><h2><x-ui.icon name="chart"/>Tren Total Saldo Bank (Konsolidasi)</h2></header>
@php
$history=$model['trend']??[];$series=[];$max='0.0000';
foreach($history as $point){$p=$point['groups'][$currency]??[];$series[]=['date'=>$point['date'],'verified'=>$p['verified']??null,'provisional'=>$p['provisional']??null];foreach(['verified','provisional'] as $key){$value=$p[$key]??null;if($value!==null&&\App\Support\Decimal::cmp(\App\Support\Decimal::abs($value),$max)>0)$max=\App\Support\Decimal::abs($value);}}
@endphp
@if($model && array_filter($series,fn($p)=>$p['verified']!==null||$p['provisional']!==null))
<svg viewBox="0 0 760 190" role="img" aria-label="Tren saldo {{ $currency }}; titik tanpa data tidak dihubungkan"><path d="M55 20V155H735 M55 45H735 M55 100H735" fill="none" stroke="#dceae3"/>
@foreach(['verified'=>'#07a833','provisional'=>'#b17c1d'] as $key=>$color)
<?php $previous=null; ?>
@foreach($series as $i=>$p)
@if($p[$key]!==null)
<?php $x=65+$i*130; ?><?php $y=88-(\App\Support\Decimal::cmp($max,'0')===0?0:((float)$p[$key]/(float)$max)*62); ?>
@if($previous)<path d="M{{ $previous[0] }} {{ $previous[1] }} L{{ $x }} {{ $y }}" stroke="{{ $color }}" stroke-width="3" fill="none" @if($key==='provisional') stroke-dasharray="5 5" @endif/>@endif
<circle cx="{{ $x }}" cy="{{ $y }}" r="4" fill="white" stroke="{{ $color }}" stroke-width="3"><title>{{ $p['date'] }} · {{ $key==='verified'?'Terverifikasi':'Sementara' }} · {{ $money($p[$key]) }}</title></circle><?php $previous=[$x,$y]; ?>
@else <?php $previous=null; ?> @endif
@endforeach @endforeach
@foreach($series as $i=>$p)<text x="{{ 65+$i*130 }}" y="178" text-anchor="middle" font-size="11" fill="#526a5e">{{ \Carbon\CarbonImmutable::parse($p['date'])->locale('id')->translatedFormat('M Y') }}</text>@endforeach
</svg>
<div class="d2-legend"><span>● Saldo terverifikasi</span><span>┄ Saldo sementara</span></div>
<details class="d2-history"><summary>Rincian tren dan tanggal bukti</summary><table><thead><tr><th>Cut-off</th><th>Terverifikasi</th><th>Sementara</th></tr></thead><tbody>@foreach($series as $p)<tr><td>{{ $p['date'] }}</td><td>{{ $money($p['verified']) }}</td><td>{{ $money($p['provisional']) }}</td></tr>@endforeach</tbody></table></details>
@else <p class="d2-empty">Belum ada bukti saldo untuk tren {{ $currency }} pada periode ini.</p> @endif
<small class="d2-table-note">Closing tepat pada cut-off; bulan tanpa data tetap N/A. Titik adalah subtotal tersedia, bukan estimasi saldo grup lengkap.</small></section>
<section class="d2-card"><header><h2><x-ui.icon name="chart"/>Saldo Bank per Status Rekonsiliasi</h2></header><div class="d2-bars">
@foreach($labels as $key=>$label)
<?php $statusRows=array_values(array_filter($scopeRows,fn($r)=>$r['status']===$key)); ?>
<a href="{{ $link(['status'=>$key]) }}"><span><i style="background:{{ $stops[$loop->index] }}"></i>{{ $label }}</span><span class="d2-bar-track"><i style="width:{{ $n?$counts[$key]/$n*100:0 }}%;background:{{ $stops[$loop->index] }}"></i></span><strong>{{ $money($sum($statusRows,$key==='PROVISIONAL'?'provisional':'verified')) }}</strong><small>{{ $model?$counts[$key]:'—' }} / {{ $model?$n:'—' }}</small></a>
@endforeach</div><p class="d2-table-note">Panjang bar = proporsi rekening; nominal = saldo terbukti yang tersedia per kategori. Tidak menyatakan seluruh transaksi sudah matched/approved.</p></section></div>
<details id="d2-finalization" class="d2-card d2-finalization"><summary>Rekening dengan transaksi matched yang belum final · bulan cut-off</summary>@forelse(array_filter($scopeRows,fn($r)=>($r['unfinished']??0)>0) as $r)<p><a href="{{ $r['url'] }}">{{ $r['bank'] }} {{ $r['account'] }} · {{ $r['unfinished'] }} transaksi</a></p>@empty<p>Tidak ada transaksi matched belum final dalam bukti yang tersedia. Status yang belum dapat diverifikasi tetap tercantum pada detail rekening.</p>@endforelse</details>
<footer class="d2-provenance">Disiapkan: {{ $display['prepared_at']??'Menunggu worker' }} · Snapshot SAP terakhir dalam scope: {{ $model['last_sync']??'Belum tersedia' }} UTC. Ini konsolidasi bukti FAROS, bukan pembaruan SAP langsung.</footer>
</div>
@endsection
