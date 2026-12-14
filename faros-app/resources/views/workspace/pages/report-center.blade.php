@extends('layouts.dashboard-v3')
@section('title','Laporan — Report Center')
@section('content')
<link rel="stylesheet" href="{{ asset('css/report-center.css') }}">
<section data-report-center data-canonical-page="reports" data-page-contract="faros.reports.v3.1">
<header class="v3-page-header control-heading"><button type="button" class="v3-page-symbol" data-v3-sidebar-toggle aria-controls="v3-primary-nav" aria-expanded="true" aria-label="Ciutkan navigasi"><x-ui.icon name="chart" :size="36"/></button><div><h1>Laporan — Report Center</h1><p>Laporan keuangan, bukti rekonsiliasi, dan kesiapan closing dalam satu workspace.</p><span class="control-data-label">{{ $reportPage['label'] }} · {{ $reportPage['note'] }}</span></div><img class="v3-skyline" src="{{ asset('images/v3-skyline.svg') }}" alt=""></header>
<nav class="control-tabs" aria-label="Jenis laporan">@foreach($tabs as $key=>$label)@php $context=array_intersect_key($input,array_flip(['company_ids','environment','currency','cutoff'])); if($key==='working_capital' && \Carbon\CarbonImmutable::parse($input['cutoff'])->dayOfWeekIso!==7){unset($context['cutoff']);} if($key!=='working_capital'){$context+=array_intersect_key($input,array_flip(['period_start','source_id','ar_control','ap_control']));} @endphp
<a href="{{ route('reports.index',$context+['kind'=>$key]) }}" data-premium-nav @if($key===$kind) aria-current="page" @endif><x-ui.icon name="{{ $key==='bank'?'bank':($key==='audit_closing'?'shield':'chart') }}" :size="20"/>{{ $label }}</a>@endforeach</nav>
@foreach(['status','report_error'] as $message)@if(session($message))<div class="control-feedback {{ $message==='status'?'':'error' }}" role="{{ $message==='status'?'status':'alert' }}">{{ session($message) }}</div>@endif @endforeach
@if($errors->any())<div class="control-feedback error" role="alert"><strong>Filter atau perubahan belum diterapkan.</strong><ul>@foreach($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul></div>@endif
@if(!$operational)<p class="control-feedback" role="status">SIMULASI LOKAL · Struktur laporan dapat ditinjau. Perhitungan, riwayat, snapshot dan ekspor operasional hanya tersedia setelah memilih sumber operasional.</p>@endif
@if(isset($reportDisplay) && $reportDisplay['status']!=='READY')
<section class="control-card" role="status" aria-live="polite" @if($reportDisplay['status']==='PREPARING') data-report-display-pending aria-busy="true" @endif>
<h2>{{ $reportDisplay['status']==='PREPARING'?'Menyiapkan laporan terverifikasi':($reportDisplay['status']==='WORKER_REQUIRED'?'Worker laporan perlu diaktifkan':'Persiapan laporan belum berhasil') }}</h2>
<p data-report-display-message>{{ $reportDisplay['status']==='PREPARING'?'Bukti sedang menunggu atau diperiksa oleh worker. Halaman diperbarui otomatis saat siap; nilai belum tersedia sampai pemeriksaan selesai.':(in_array($reportDisplay['reason_code']??null,['REPORT_DISPLAY_SIZE','RECON_SNAPSHOT_MEMORY_BUDGET','BANK_DISPLAY_PREPARATION_TIMEOUT'],true)?'Cakupan laporan melebihi kapasitas atau waktu persiapan. Persempit perusahaan, sumber, rekening atau periode, lalu terapkan filter kembali. Tidak ada hasil parsial yang digunakan.':'Periksa worker Rekonsiliasi di menu System. Muat ulang setelah worker aktif; percobaan gagal dapat diulang setelah satu menit.') }}</p>
@if($reportDisplay['status']==='PREPARING')<button type="button" class="control-button" data-report-display-retry hidden>Coba muat ulang</button>@else<a class="control-button" href="{{ request()->fullUrl() }}" data-premium-nav>Muat ulang</a>@endif
<p class="control-caption">Hasil mengikuti perusahaan, sumber, environment, periode dan izin Anda. Simpan Snapshot tersedia setelah laporan siap.</p>
</section>
@elseif(isset($reportDisplay) && $reportDisplay['status']==='READY')
<p class="control-caption" role="status">Laporan terverifikasi disiapkan {{ $reportDisplay['prepared_at'] }} UTC. Perubahan bukti atau filter memerlukan persiapan ulang.</p>
@endif
@if($error)<div class="control-feedback error" role="alert">{{ $error }} <a href="{{ route('reports.index',['kind'=>$kind]) }}" data-premium-nav>Coba lagi</a></div>@endif
<form method="get" action="{{ route('reports.index') }}" class="control-card rc-filters" data-pending-form>
<input type="hidden" name="kind" value="{{ $kind }}">
<label>Perusahaan<select name="company_ids[]" multiple size="2" @required($operational) @disabled(!$operational)>@unless($operational)<option selected>Simulasi — pilih sumber operasional</option>@endunless
@foreach($companies as $company)<option value="{{ $company->id }}" @selected(in_array($company->id,$input['company_ids']))>{{ $company->company_code }}</option>@endforeach</select></label>
<label>Environment<select name="environment">@foreach(['Testing','Production'] as $env)<option @selected($input['environment']===$env)>{{ $env }}</option>@endforeach</select></label>
@if($kind!=='working_capital')<label>Sumber SAP<select name="source_id"><option value="">Semua sumber berizin</option>@foreach($sources as $source)<option value="{{ $source->id }}" @selected(($input['source_id']??'')==$source->id)>{{ $source->company_db }} · #{{ $source->company_id }}</option>@endforeach</select></label><label>Periode mulai<input type="date" name="period_start" value="{{ $input['period_start'] }}" required></label>@endif
<label>Cut-off{{ $kind==='working_capital'?' (Minggu)':' / periode akhir' }}<input type="date" name="cutoff" value="{{ $input['cutoff'] }}" max="{{ now('Asia/Jakarta')->toDateString() }}" required></label>
<label>Currency<input name="currency" value="{{ $input['currency'] }}" pattern="[A-Z]{3}" maxlength="3" required></label>
@if(in_array($kind,['bank','working_capital']))<label>Bank Account<select name="bank_account_id"><option value="">Semua bank berizin</option>@foreach($accounts as $account)<option value="{{ $account->id }}" @selected(($input['bank_account_id']??'')==$account->id)>{{ $account->bank_code }} · #{{ $account->id }} · {{ $account->currency_code }}</option>@endforeach</select></label>@endif
@if(in_array($kind,['ar','ap','consolidated','audit_closing']))
@foreach(($kind==='ar'?['ar']:($kind==='ap'?['ap']:['ar','ap'])) as $module)<label>Akun kontrol {{ strtoupper($module) }}<input name="{{ $module }}_control" value="{{ $input[$module.'_control']??'' }}" maxlength="64" placeholder="Kode akun kontrol"></label>@endforeach
@if(in_array($kind,['ar','ap']))<label>{{ $kind==='ar'?'Customer':'Supplier' }} (kode)<input name="card_code" value="{{ $input['card_code']??'' }}" maxlength="64" placeholder="Semua kode BP"></label>@endif
@endif
@if($kind==='working_capital')<label>As-of<input type="date" name="as_of" value="{{ $input['as_of'] }}" max="{{ now('Asia/Jakarta')->toDateString() }}" required></label><label>Horizon minggu<input type="number" name="weeks" min="1" max="13" value="{{ $input['weeks'] }}" required></label>@else<label>Status bukti<select name="status"><option value="">Semua status</option>@foreach(['complete'=>'Lengkap','incomplete'=>'Perlu bukti'] as $value=>$label)<option value="{{ $value }}" @selected(($input['status']??'')===$value)>{{ $label }}</option>@endforeach</select></label>@endif
@if($kind==='audit_closing')<label>Batas analisis SLA (jam)<input type="number" name="sla_hours" min="1" max="8760" value="{{ $input['sla_hours']??48 }}"></label>@endif
<div class="rc-filter-actions"><button type="submit" class="control-button control-primary" @disabled(!$operational) data-pending-label="Menyiapkan laporan…">Terapkan Filter</button><a class="control-button" href="{{ route('reports.index',['kind'=>$kind]) }}" data-premium-nav>Reset</a></div>
<p class="control-caption rc-full">Pilihan sumber mengikuti environment saat ini; terapkan environment dahulu untuk memperbarui pilihan. Periode akhir mengikuti cut-off. Semua nilai hanya untuk scope terpilih; bukti yang belum ada ditampilkan “Belum tersedia”.</p>
</form>
@php
$money=fn($value)=>$value===null?'Belum tersedia':$input['currency'].' '.app(\App\Services\Reporting\ReportExport::class)->money((string)$value);
$totals=$analysis['totals']??[];
$wc=$analysis['working_capital']??null;
$firstWeek=$wc['group'][0]??[];
$columns=app(\App\Services\Reporting\ReportExport::class)->columns($kind);
@endphp
<section class="v3-kpis control-kpis">
@if($kind==='working_capital')
<x-ui.kpi-card badge="Scope" title="Saldo Cut-off" :value="$money($firstWeek['opening']??null)" icon="bank" note="Minggu pertama · sesuai kualitas bukti"/>
<x-ui.kpi-card badge="Scope" title="Budget AR Mingguan" :value="$money($firstWeek['budget_ar']??null)" icon="users" note="Baseline / budget, terpisah dari rencana"/>
<x-ui.kpi-card badge="Scope" title="Budget AP Mingguan" :value="$money($firstWeek['budget_ap']??null)" icon="coins" note="Minggu pertama dalam scope"/>
<x-ui.kpi-card badge="Scope" title="Forecast Saldo Akhir" :value="$money($firstWeek['ending']??null)" icon="chart" note="Skenario; usulan funding bukan cash tersedia"/>
@elseif($kind==='bank')
@php $banks=$analysis['banks']??[]; @endphp
@php $difference=$banks&&!in_array(null,array_column($banks,'difference'),true)?\App\Support\Decimal::sum(array_column($banks,'difference')):null; @endphp
<x-ui.kpi-card badge="Scope" title="Saldo Bank" :value="$money($totals['bank_balance']['value']??null)" icon="bank" note="Seluruh rekening dalam scope; unknown tetap unknown"/>
<x-ui.kpi-card badge="Scope" title="Selisih Bank vs GL" :value="$money($difference)" icon="chart" note="Cut-off dan currency yang sama"/>
<x-ui.kpi-card badge="Scope" title="Bukti Rekening Lengkap" :value="$analysis===null?'Belum tersedia':count(array_filter($banks,fn($b)=>$b['complete'])).' / '.count($banks)" icon="check" note="Cakupan seluruh rekening terpilih"/>
<x-ui.kpi-card badge="Scope" title="Perlu Tindak Lanjut" :value="$analysis===null?'Belum tersedia':(string)count($analysis['exceptions']??[])" icon="shield" note="Pengecualian bukti dan workflow"/>
@elseif(in_array($kind,['ar','ap']))
@php $docs=$analysis['documents']??[]; @endphp
<x-ui.kpi-card badge="Scope" :title="strtoupper($kind).' Outstanding'" :value="$money($totals[$kind.'_open']['value']??null)" icon="coins" note="Scope akun kontrol / BP terpilih"/>
<x-ui.kpi-card badge="Scope" title="Dokumen pada Preview" :value="$analysis===null?'Belum tersedia':(string)$rows->total()" icon="statement" note="Seluruh detail sebelum pagination"/>
<x-ui.kpi-card badge="Scope" title="Sumber Kontrol" :value="$analysis===null?'Belum tersedia':(string)count($docs)" icon="database" note="Sumber dan akun kontrol terpilih"/>
<x-ui.kpi-card badge="Scope" title="Pengecualian" :value="$analysis===null?'Belum tersedia':(string)count($analysis['exceptions']??[])" icon="shield" note="Approval tidak menyelesaikan unknown"/>
@else
<x-ui.kpi-card badge="Scope" title="Saldo Bank" :value="$money($totals['bank_balance']['value']??null)" icon="bank" note="Cut-off · bukan penjumlahan saldo tak lengkap"/>
<x-ui.kpi-card badge="Scope" title="AR Outstanding" :value="$money($totals['ar_open']['value']??null)" icon="users" note="Scope akun kontrol / Customer terpilih"/>
<x-ui.kpi-card badge="Scope" title="AP Outstanding" :value="$money($totals['ap_open']['value']??null)" icon="coins" note="Scope akun kontrol / Supplier terpilih"/>
<x-ui.kpi-card badge="Scope" title="Pengecualian" :value="$analysis===null?'Belum tersedia':(string)count($analysis['exceptions']??[])" icon="shield" note="Readiness scope terpilih; bukan approval closing"/>
@endif
</section>
<div class="rc-workspace"><x-ui.card :title="$tabs[$kind]??'Laporan'" icon="statement"><x-slot:action><a class="control-link" href="#rc-history">Riwayat Laporan</a></x-slot:action>
<div class="control-scroll"><table><thead><tr>@foreach($columns as $label)<th>{{ $label }}</th>@endforeach<th>Detail</th></tr></thead><tbody>
@forelse($rows as $row)<tr>@foreach(array_keys($columns) as $field)<td>{{ app(\App\Services\Reporting\ReportExport::class)->cell($row,$field) }}</td>@endforeach<td><details><summary>Bukti &amp; tindak lanjut</summary><div class="rc-detail"><p>Company #{{ $row['company_id']??'—' }} · sumber #{{ $row['source_id']??'—' }} · {{ $input['environment'] }} · {{ $input['currency'] }} · cut-off {{ $input['cutoff'] }}</p><p>{{ $row['reason']??($row['complete']??false?'Bukti lengkap pada scope ini.':'Periksa kelengkapan bukti pada modul asal.') }}</p>
@php $target=in_array($kind,['bank','ar','ap'])?$kind:($kind==='working_capital'?'working-capital':null); $right=$target==='bank'?'bank.match.view':($target==='working-capital'?'working_capital.view':$target.'.view'); @endphp
@if($target&&app(\App\Services\AccessControl::class)->allows(auth()->user(),$right,(int)($row['company_id']??0)))<a class="control-link" href="{{ route('workspace.show',['module'=>$target,'mode'=>'operational']) }}" data-premium-nav>Buka modul terkait →</a>@endif
<p class="control-caption">Snapshot #{{ $row['snapshot_id']??$row['sap_snapshot_id']??$row['review_id']??'belum tersedia' }}</p></div></details></td></tr>
@empty<tr><td colspan="{{ count($columns)+1 }}" class="control-empty">{{ isset($reportDisplay) && $reportDisplay['status']!=='READY'?'Detail belum tersedia selama persiapan laporan.':'Belum ada data pada filter ini. Tidak ada angka contoh yang dimasukkan ke laporan operasional.' }}</td></tr>@endforelse
</tbody></table></div><div class="control-pagination">{{ $rows->links() }}</div><p class="control-caption">Maksimum scope dihitung utuh sebelum pagination. Filter status membatasi detail, bukan mengubah total atau menyembunyikan pengecualian. Cut-off finansial berbeda dengan waktu status workflow saat capture.</p></x-ui.card>
<aside class="rc-side"><x-ui.card title="Scope & Sumber Bukti" icon="shield"><p><strong>{{ $input['environment'] }} · {{ $input['currency'] }}</strong></p><p>Cut-off {{ $input['cutoff'] }}</p><p>{{ $analysis===null?'Cakupan perusahaan belum tersedia.':count($analysis['access_company_ids']).' perusahaan termasuk peer terkait.' }}</p><p class="control-caption">Saldo/total yang tidak lengkap tetap belum tersedia. Approval internal tidak membuktikan sumber SAP live.</p>
@if($canCapture&&!$report)<form method="post" action="{{ route('reports.capture') }}" data-pending-form>@csrf<input type="hidden" name="kind" value="{{ $kind }}"><input type="hidden" name="request_key" value="{{ \Illuminate\Support\Str::uuid() }}">@foreach($input as $key=>$value)@if(is_array($value))@if($key==='company_ids')@foreach($value as $id)<input type="hidden" name="company_ids[]" value="{{ $id }}">@endforeach @endif @else<input type="hidden" name="{{ $key }}" value="{{ $value }}">@endif @endforeach<button class="control-button control-primary" type="submit" data-pending-label="Menyimpan snapshot…">Simpan Snapshot</button></form>@endif
@if($report&&$canExport)<p data-report-download-status role="status" aria-live="polite"></p><div class="rc-export">@foreach(['xlsx'=>'Ekspor Excel','pdf'=>'Ekspor PDF','print'=>'Cetak'] as $format=>$label)<a class="control-button" href="{{ route('reports.export',[$report,$format]) }}" @if($format!=='print') data-report-download @endif @if($format==='print') target="_blank" rel="noopener" @endif>{{ $label }}</a>@endforeach</div>@else<p class="control-caption">Ekspor memerlukan snapshot tersimpan serta izin export terpisah pada seluruh scope.</p>@endif
@if($report)<p class="control-caption">Snapshot tersimpan · {{ $analysis['captured_at'] }} UTC. Hak akses diperiksa kembali saat membuka dan ekspor.</p>@endif
</x-ui.card>
@if($kind==='working_capital')<x-ui.card title="Komponen laporan mingguan" icon="chart"><ul><li>Budget Mingguan & baseline</li><li>Budget vs Actual & variance</li><li>Rencana AR / Rencana AP</li><li>Forecast & Saldo Cut-off</li><li>Funding Holding: proposal / realisasi</li></ul><p class="control-caption">Actual mendatang belum tersedia. Usulan funding tidak menambah saldo riil.</p></x-ui.card>@endif
</aside></div>
@if($kind==='working_capital' && (!isset($reportDisplay) || $reportDisplay['status']==='READY'))
@include('workspace.operations.report-funding')
@endif
@if($kind==='audit_closing')
@include('workspace.operations.report-closing')
@endif
<section id="rc-history"><x-ui.card title="Riwayat Laporan" icon="clock"><div class="control-scroll"><table><thead><tr><th>Capture (UTC)</th><th>Cut-off</th><th>Currency</th><th></th></tr></thead><tbody>@forelse($history as $item)<tr><td>{{ $item->captured_at }}</td><td>{{ $item->cutoff }}</td><td>{{ $item->currency_code }}</td><td><a class="control-link" href="{{ route('reports.show',$item->id) }}" data-premium-nav>Buka Snapshot →</a></td></tr>@empty<tr><td colspan="4" class="control-empty">Belum ada snapshot yang dapat diakses pada scope ini.</td></tr>@endforelse</tbody></table></div>{{ $history->links() }}</x-ui.card></section>
</section>
@endsection
