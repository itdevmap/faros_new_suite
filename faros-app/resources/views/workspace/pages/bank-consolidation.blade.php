@extends('layouts.dashboard-v3')
@section('title', 'Dashboard 2 — Konsolidasi Saldo Bank')
@section('content')
<link rel="stylesheet" href="{{ asset('css/bank-consolidation.css') }}?v={{ filemtime(public_path('css/bank-consolidation.css')) }}">
@php
$group=$model['groups'][$currency]??[];
$money=fn($v)=>$v===null?'N/A':app(\App\Support\OperationalDashboard::class)->money($v,$currency);
$labels=['VALID'=>'Saldo valid / terverifikasi','REVIEW'=>'Perlu review (saldo / GL)','PROVISIONAL'=>'Data sementara','MISSING'=>'Belum tersedia'];
$counts=$group['counts']??array_fill_keys(array_keys($labels),0);$n=$group['accounts']??(int)$accountSummary->where('currency_code',$currency)->sum('account_count');
$filters=\Illuminate\Support\Arr::only($data,['company_id','source_id','q','sort','direction','status','issue']);
$filters+=['environment'=>$input['environment'],'cutoff'=>$input['cutoff'],'currency'=>$currency];
$link=fn($extra=[])=>route('dashboard.bank-consolidation',array_replace($filters,$extra));
$drill=fn($extra)=>$link($extra+['q'=>null,'status'=>null,'issue'=>null]).'#d2-accounts';
$issues=['difference'=>'Selisih Bank vs GL','gl_missing'=>'Menunggu bukti GL'];
$waitingMemory=$status==='WAITING_MEMORY';
$preparing=in_array($status,['PREPARING','REFRESHING','WAITING_MEMORY'],true);
$balanceNote=$waitingMemory?'Menunggu kapasitas memori':($preparing?'Bukti saldo sedang diperiksa':'Bukti saldo belum tersedia');
$sum=fn($rows,$key)=>count($values=array_values(array_filter(array_column($rows,$key),fn($v)=>$v!==null)))?\App\Support\Decimal::sum($values):null;
$scopeRows=array_values(array_filter($model['rows']??[],fn($r)=>$r['currency']===$currency));
$review=count(array_filter($scopeRows,fn($r)=>$r['difference']!==null&&\App\Support\Decimal::cmp($r['difference'],'0')!==0));
$unfinished=count(array_filter($scopeRows,fn($r)=>($r['unfinished']??0)>0));
$stops=['#0bc34d','#ffc027','#2794ee','#b5bfc1'];$offset=0;$stopsText=[];
foreach(array_values($counts) as $i=>$count){$end=$offset+($n?$count/$n*100:0);$stopsText[]=$stops[$i].' '.$offset.'% '.$end.'%';$offset=$end;}
@endphp
<div class="d2" data-bank-consolidation data-display-revision="{{ $revision }}" data-display-status="{{ $status }}" data-refresh-url="{{ $link(['refresh'=>1]) }}">
<section class="v3-page-header">
    <span class="v3-page-symbol" aria-hidden="true"><x-ui.icon name="bank" :size="24"/></span>
    <div class="v3-heading-copy">
        <h1>Konsolidasi Saldo Bank</h1>
        <x-ui.workspace-heading-info>
            <p>{{ $input['environment'] }} · Cut-off {{ $input['cutoff'] }} · {{ $currency }}</p>
        </x-ui.workspace-heading-info>
    </div>
    <a class="v3-refresh" href="{{ $link([]) }}" aria-label="Muat ulang ringkasan"><x-ui.icon name="sync" :size="18"/></a>
</section>
@if(session('status'))<p role="status">{{ session('status') }}</p>@endif
@if($errors->any())<p role="alert">{{ $errors->first() }}</p>@endif
@if($status!=='READY')
<div class="d2-pending" role="status" aria-live="polite">
    <strong>{{ $waitingMemory ? 'Worker menunggu memori server' : ($preparing ? ($model?'Memperbarui konsolidasi saldo…':'Menyiapkan konsolidasi saldo…') : ($model?'Pembaruan saldo gagal':'Ringkasan belum tersedia')) }}</strong>
    <span data-d2-message>
        @if($bankOnly)
            Saldo rekening koran yang lolos pemeriksaan sudah ditampilkan. Saldo SAP GL, tren, dan status finalisasi menyusul setelah worker selesai.
        @elseif($waitingMemory)
            Antrean tersimpan. Pemeriksaan dilanjutkan otomatis saat memori server tersedia.
        @elseif($preparing)
            {{ $model?'Hasil dari pemeriksaan terakhir tetap terlihat sambil menunggu bukti terbaru.':'Halaman menampilkan hasil secara otomatis setelah bukti diperiksa.' }}
        @elseif($status==='WORKER_REQUIRED')
            Worker rekonsiliasi diperlukan untuk memeriksa bukti saldo.
        @elseif($model)
            Hasil pemeriksaan terakhir masih ditampilkan. Muat ulang untuk memeriksa pembaruan.
        @else
            Periksa worker rekonsiliasi dan bukti sumber, lalu muat ulang.
        @endif
    </span>
    <button type="button" class="v3-global-apply" data-d2-retry hidden>Coba lagi</button>
    <a href="{{ $link() }}">Muat ulang</a>
</div>
@endif
<section class="d2-kpis" aria-label="Indikator konsolidasi">
@foreach([['bank','Saldo Bank Terverifikasi',$money($group['verified']??null),$model?($group['verified_known']??0).' / '.$n.' rekening tepat cut-off':$balanceNote],['coins','Saldo Sementara',$money($group['provisional']??null),$model?($group['provisional_known']??0).' rekening belum terverifikasi':$balanceNote],['bank','Total Perusahaan',(string)count($input['company_ids']),null],['statement','Total Rekening Aktif',(string)($model['account_count']??$accountSummary->sum('account_count')),'Semua mata uang · '. $n.' rekening '.$currency]] as [$icon,$title,$value,$note])
<article class="d2-card d2-kpi"><span class="d2-icon"><x-ui.icon :name="$icon" :size="32"/></span><div><h2>{{ $title }}</h2><strong>{{ $value }}</strong>@if($note)<small>{{ $note }}</small>@endif</div></article>
@endforeach
</section>

<div class="d2-main-grid">
<section id="d2-accounts" class="d2-card d2-company-panel"><header><h2><x-ui.icon name="bank"/>Konsolidasi Saldo Bank per Perusahaan</h2><div class="d2-panel-actions">
@if($visible)<button type="button" data-d2-expand aria-controls="d2-account-list" aria-expanded="{{ $filtered?'true':'false' }}">{{ $filtered?'Tutup semua rekening':'Buka semua rekening' }}</button>@endif
@if($canExport && $visibleAccounts)<a href="{{ $link(['format'=>'csv']) }}">Unduh CSV</a>@endif
</div></header>
<details class="d2-filter-drawer" open><summary>Filter rekening</summary><form method="get" class="d2-filters" action="{{ route('dashboard.bank-consolidation') }}#d2-accounts">
<label>Cut-off<input type="date" name="cutoff" value="{{ $input['cutoff'] }}" max="{{ now('Asia/Jakarta')->toDateString() }}"></label>
<input type="hidden" name="environment" value="{{ $input['environment'] }}">@if($input['source_id'])<input type="hidden" name="source_id" value="{{ $input['source_id'] }}">@endif @if(isset($data['company_id']))<input type="hidden" name="company_id" value="{{ $data['company_id'] }}">@endif
<label>Cari perusahaan / rekening<input type="search" name="q" value="{{ $data['q']??'' }}" placeholder="Nama, bank, enam digit, COA"></label>
<label>Mata uang<select name="currency">@foreach(array_unique(array_merge($currencies,[$currency])) as $cur)<option @selected($cur===$currency)>{{ $cur }}</option>@endforeach</select></label>
<label>Status<select name="status"><option value="">Semua status</option>@foreach($labels as $key=>$label)<option value="{{ $key }}" @selected(($data['status']??'')===$key)>{{ $label }}</option>@endforeach</select></label>
<label>Tindak lanjut<select name="issue"><option value="">Semua kondisi</option>@foreach($issues as $key=>$label)<option value="{{ $key }}" @selected(($data['issue']??'')===$key)>{{ $label }}</option>@endforeach</select></label>
<label>Urutkan<select name="sort">@foreach(['company'=>'Perusahaan','accounts'=>'Jumlah rekening','verified'=>'Saldo terverifikasi','difference'=>'Selisih'] as $key=>$label)<option value="{{ $key }}" @selected(($data['sort']??'company')===$key)>{{ $label }}</option>@endforeach</select></label>
<label>Arah<select name="direction"><option value="asc">Naik</option><option value="desc" @selected(($data['direction']??'asc')==='desc')>Turun</option></select></label><div class="d2-filter-actions"><button type="submit">Terapkan</button>@if($filtered || isset($data['sort']) || isset($data['direction']))<a href="{{ $drill(['sort'=>null,'direction'=>null]) }}">Reset filter</a>@endif</div>
</form></details>
<p class="d2-table-note">@if($model && $filtered){{ $visibleAccounts }} dari {{ $n }} rekening sesuai filter · @endif N/A menandakan bukti belum lengkap.</p>
<p class="d2-table-note d2-scroll-hint">Geser tabel untuk melihat semua kolom.</p>
<div class="d2-table-scroll" tabindex="0" role="region" aria-label="Tabel rekening. Geser untuk melihat kolom lainnya."><table class="d2-table"><thead><tr><th>No.</th><th>Perusahaan</th><th>Jumlah<br>Rekening</th><th>Saldo Rekening Koran<br>Terverifikasi</th><th>Saldo Rekening Koran<br>Sementara</th><th>Saldo SAP GL</th><th>Selisih<br>(Bank vs GL)</th><th>Status</th><th>Aksi</th></tr></thead><tbody id="d2-account-list">
@forelse($visible as $company)
<?php $g=$company['groups'][$currency]??[]; ?>
<tr><td>{{ $loop->iteration }}</td><td><button class="d2-company-toggle" type="button" data-d2-company="{{ $company['id'] }}" aria-expanded="{{ $filtered?'true':'false' }}" aria-controls="d2-company-{{ $company['id'] }}">{{ $company['code'] }} <span aria-hidden="true">⌄</span></button><small>{{ $company['name'] }}</small></td><td>{{ $g['accounts']??0 }}@if($filtered)<small>{{ count($company['visible_rows']) }} sesuai filter</small>@endif</td><td><span class="faros-amount">{{ $money($g['verified']??null) }}</span><small>{{ $g['verified_known']??0 }}/{{ $g['accounts']??0 }} rekening {{ $currency }}</small></td><td><span class="faros-amount">{{ $money($g['provisional']??null) }}</span></td><td><span class="faros-amount">{{ $money($g['gl']??null) }}</span><small>{{ $g['gl_known']??0 }}/{{ $g['accounts']??0 }} rekening</small></td><td><span class="faros-amount">{{ $money($g['difference']??null) }}</span><small>{{ $g['difference_known']??0 }}/{{ $g['accounts']??0 }} pasangan</small></td><td><span class="d2-badge">{{ ($g['counts']['REVIEW']??0)?'Perlu review':(($g['counts']['PROVISIONAL']??0)?'Data sementara':(($g['counts']['MISSING']??0)?'Belum lengkap':($g?'Sesuai':'Tidak ada rekening'))) }}</span></td><td><button type="button" class="d2-detail-toggle" data-d2-company="{{ $company['id'] }}" aria-expanded="{{ $filtered?'true':'false' }}" aria-controls="d2-company-{{ $company['id'] }}" aria-label="Rincian rekening {{ $company['code'] }}"><x-ui.icon name="search" :size="16"/></button></td></tr>
<tr id="d2-company-{{ $company['id'] }}" class="d2-detail" @if(!$filtered) hidden @endif><td colspan="9"><strong>{{ $company['name'] }} · {{ $currency }}</strong><table><thead><tr><th>Bank / Rekening</th><th>COA</th><th>Terverifikasi</th><th>Sementara / tanggal bukti</th><th>GL / selisih</th><th>Bukti / status</th></tr></thead><tbody>
@forelse($company['visible_rows'] as $r)<tr><td><a href="{{ $r['url'] }}">{{ $r['bank'] }} · {{ $r['account'] }}</a><small>{{ $r['currency'] }} · Sumber #{{ $r['source_id'] }}</small></td><td>{{ $r['coa']??'Belum dipetakan' }}</td><td><span class="faros-amount">{{ $money($r['verified']) }}</span></td><td><span class="faros-amount">{{ $money($r['provisional']) }}</span><small>{{ $r['evidence_date']??'Tidak tersedia' }}</small></td><td><span class="faros-amount">{{ $money($r['gl']) }}</span><small>Selisih <span class="faros-amount">{{ $money($r['difference']) }}</span></small></td><td><span class="d2-badge">{{ $labels[$r['status']] }}</span><small>{{ $r['reason'] }}</small><small>{{ str_replace('lihat status pengambilan GL di atas','buka Bank-to-GL untuk rincian bukti',$r['gl_reason']) }}</small><small>Batas snapshot SAP {{ $r['snapshot_cutoff']??'Tidak tersedia' }}</small><small>Sync {{ $r['last_sync']??'Belum tersedia' }} UTC</small>@if($r['source_url'])<a href="{{ $r['source_url'] }}">Dokumen sumber ↗</a>@endif<small>{{ $r['unfinished']===null?'Finalisasi transaksi belum dapat diperiksa':$r['unfinished'].' matched belum final (bulan terpilih)' }}</small></td></tr>@empty<tr><td colspan="6">Tidak ada rekening dalam mata uang/filter ini.</td></tr>@endforelse
</tbody></table></td></tr>
@empty
@if(!$model)
@foreach($companies->whereIn('id',$input['company_ids']) as $company)
<tr data-d2-company-pending><td>{{ $loop->iteration }}</td><td>{{ $company->company_code }}<small>{{ $company->company_name }}</small></td><td>{{ $accountSummary->where('company_id',$company->id)->where('currency_code',$currency)->sum('account_count') }}</td><td colspan="5">{{ $balanceNote }} · {{ $currency }}</td><td>—</td></tr>
@endforeach
@else
<tr><td colspan="9">Tidak ada perusahaan sesuai filter.</td></tr>
@endif
@endforelse
</tbody><tfoot><tr><td colspan="3">Subtotal tersedia · {{ count($input['company_ids']) }} perusahaan · {{ $currency }}</td><td><span class="faros-amount">{{ $money($group['verified']??null) }}</span></td><td><span class="faros-amount">{{ $money($group['provisional']??null) }}</span></td><td><span class="faros-amount">{{ $money($group['gl']??null) }}</span></td><td><span class="faros-amount">{{ $money($group['difference']??null) }}</span></td><td colspan="2">{{ $group['difference_known']??0 }}/{{ $n }} pasangan</td></tr></tfoot></table></div>
<p class="d2-table-note">@if($filtered)Filter berlaku pada detail. @endif COA bersama dihitung sekali. Selisih memakai pasangan Bank–GL lengkap. @if(($group['difference_known']??0)>0) Bank berpasangan <span class="faros-amount">{{ $money($group['paired_bank']??null) }}</span> − GL berpasangan <span class="faros-amount">{{ $money($group['paired_gl']??null) }}</span> = <span class="faros-amount">{{ $money($group['difference']) }}</span>.@endif</p>
</section>
<aside class="d2-right"><section class="d2-card"><header><h2><x-ui.icon name="chart"/>Ringkasan Rekening Bank <small>({{ $currency }})</small></h2></header><div class="d2-donut-panel"><div class="d2-donut" style="background:conic-gradient({{ $model && $n ? implode(',',$stopsText) : '#e3ece8 0% 100%' }})" role="img" aria-label="{{ $model ? $n.' rekening · '.implode(', ',array_map(fn($key)=>$labels[$key].' '.$counts[$key],array_keys($labels))) : 'Status rekening belum tersedia' }}"><div><strong>{{ $model?$n:'—' }}</strong><span>Rekening</span></div></div>
<ul>@foreach($labels as $key=>$label)
    <li>
        <a href="{{ $drill(['status'=>$key]) }}"><i aria-hidden="true" style="background:{{ $stops[$loop->index] }}"></i>{{ $label }}</a>
        <strong>{{ $model?$counts[$key]:'—' }}</strong><span>{{ $model && $n ? number_format($counts[$key]/$n*100,1,',','.').' %' : '—' }}</span>
    </li>
@endforeach</ul></div><p class="d2-table-note">Status valid memerlukan saldo bank terverifikasi dan GL yang sesuai.</p></section>
<section class="d2-card"><header><h2><x-ui.icon name="chart"/>Tindak Lanjut Prioritas</h2><a href="{{ $drill([]) }}">Lihat semua →</a></header><div class="d2-followups">
@foreach([[null,'Selisih Bank vs GL',$review,'difference'],['PROVISIONAL','Saldo sementara, menunggu statement',$counts['PROVISIONAL'],null],['MISSING','Statement belum tersedia / bukti belum valid',$counts['MISSING'],null]] as [$key,$label,$count,$issue])<a href="{{ $drill(['status'=>$key,'issue'=>$issue]) }}"><span>{{ $label }}</span><strong>{{ $model?$count:'—' }} rekening</strong><span>→</span></a>@endforeach
<a href="#d2-finalization" data-d2-finalization><span>Perlu finalisasi rekonsiliasi</span><strong>{{ $model && !$bankOnly ? $unfinished : '—' }} rekening</strong><span>→</span></a></div><small class="d2-table-note">Status saldo rekening berbeda dari matching transaksi. @if($model)<a href="{{ $drill(['issue'=>'gl_missing']) }}">{{ count(array_filter($scopeRows,fn($r)=>$r['verified']!==null&&$r['gl']===null)) }} rekening menunggu bukti GL</a>.@endif</small></section></aside>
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
<details class="d2-history"><summary>Rincian tren dan tanggal bukti</summary><table><thead><tr><th>Cut-off</th><th>Terverifikasi</th><th>Sementara</th></tr></thead><tbody>@foreach($series as $p)<tr><td>{{ $p['date'] }}</td><td><span class="faros-amount">{{ $money($p['verified']) }}</span></td><td><span class="faros-amount">{{ $money($p['provisional']) }}</span></td></tr>@endforeach</tbody></table></details>
@else <p class="d2-empty">{{ $bankOnly ? 'Tren menyusul setelah worker selesai.' : ($model ? 'Belum ada bukti saldo untuk tren '.$currency.' pada periode ini.' : $balanceNote.'.') }}</p> @endif
<small class="d2-table-note">Subtotal pada setiap cut-off. Bulan tanpa bukti ditandai N/A.</small></section>
<section class="d2-card"><header><h2><x-ui.icon name="chart"/>Saldo Bank per Status Rekonsiliasi</h2></header><div class="d2-bars">
@foreach($labels as $key=>$label)
<?php $statusRows=array_values(array_filter($scopeRows,fn($r)=>$r['status']===$key)); ?>
<a href="{{ $drill(['status'=>$key]) }}"><span><i style="background:{{ $stops[$loop->index] }}"></i>{{ $label }}</span><span class="d2-bar-track"><i style="width:{{ $n?$counts[$key]/$n*100:0 }}%;background:{{ $stops[$loop->index] }}"></i></span><strong><span class="faros-amount">{{ $money($sum($statusRows,$key==='PROVISIONAL'?'provisional':'verified')) }}</span></strong><small>{{ $model?$counts[$key]:'—' }} / {{ $model?$n:'—' }}</small></a>
@endforeach</div><p class="d2-table-note">Bar menunjukkan proporsi rekening. Nominal mengikuti bukti saldo tiap status.</p></section></div>
<details id="d2-finalization" class="d2-card d2-finalization"><summary>Rekening dengan transaksi matched yang belum final · bulan cut-off</summary>@forelse(array_filter($scopeRows,fn($r)=>($r['unfinished']??0)>0) as $r)<p><a href="{{ $r['url'] }}">{{ $r['bank'] }} {{ $r['account'] }} · {{ $r['unfinished'] }} transaksi</a></p>@empty<p>{{ $bankOnly ? 'Status finalisasi menunggu pemeriksaan worker.' : ($model ? 'Belum ditemukan transaksi matched yang menunggu finalisasi dalam bukti yang tersedia.' : $balanceNote.'.') }}</p>@endforelse</details>
<footer class="d2-provenance">Disiapkan {{ $display['prepared_at'] ? \Carbon\CarbonImmutable::parse($display['prepared_at'])->setTimezone('Asia/Jakarta')->format('d/m/Y H:i').' WIB' : '—' }} · Snapshot SAP terakhir {{ !empty($model['last_sync']) ? \Carbon\CarbonImmutable::parse($model['last_sync'],'UTC')->setTimezone('Asia/Jakarta')->format('d/m/Y H:i').' WIB' : '—' }}</footer>
</div>
@endsection
