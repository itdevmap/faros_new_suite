@extends('layouts.dashboard-v3')
@section('title','Laporan & Management — Operasional')
@section('content')
@php
$fmt=function($v){if($v===null)return 'Belum tersedia';$parts=explode('.',(string)$v);return preg_replace('/\B(?=(\d{3})+(?!\d))/','.', $parts[0]).(isset($parts[1])&&trim($parts[1],'0')!==''?','.rtrim($parts[1],'0'):'');};
@endphp
<div class="management-reports" data-management-reports>
<section class="v3-page-header ops-heading"><span class="v3-page-symbol" aria-hidden="true"><x-ui.icon name="chart" :size="32"/></span><div class="v3-heading-copy"><h1>Dashboard Keuangan & Laporan</h1><x-ui.workspace-heading-info><p>Rekonsiliasi, exception dan kesiapan closing dalam cakupan bukti terpilih.</p><span class="control-data-label">OPERASIONAL FAROS · {{ $input['environment'] }} · {{ $input['currency'] }}</span></x-ui.workspace-heading-info></div></section>
@php
$visualReportKpis=[];
foreach(['bank_balance'=>'Saldo bank terbukti','ar_open'=>'AR outstanding dalam scope','ap_open'=>'AP outstanding dalam scope'] as $key=>$label){
 $total=$analysis['totals'][$key]??null;
 $visualReportKpis[]=['title'=>$label,'value'=>$fmt($total['value']??null),'icon'=>['bank_balance'=>'bank','ar_open'=>'users','ap_open'=>'coins'][$key],'note'=>$input['currency'].' · '.(!$total?'Bukti belum tersedia':(!$total['complete']?'Subset diketahui '.$fmt($total['known_subset']).'; total belum lengkap':'Cakupan nilai lengkap'))];
}
$visualReportKpis[]=['title'=>'Closing readiness sesuai scope','value'=>$analysis ? $analysis['ready_companies'].' / '.count($analysis['companies']) : null,'icon'=>'check','note'=>'Perusahaan memenuhi pemeriksaan terpilih'];
@endphp
<x-ui.operational-kpis :items="$visualReportKpis"/>
<nav class="control-tabs ops-tabs" aria-label="Laporan Management">@foreach(\App\Services\Reporting\ManagementReports::TABS as $name)<a data-premium-nav href="{{ request()->fullUrlWithQuery(['tab'=>$name,'rows_page'=>null]) }}" @if($tab===$name) aria-current="page" @endif><x-ui.workspace-tab-icon :name="$name"/><span>{{ $name }}</span></a>@endforeach</nav>
@if(session('status'))<p class="control-feedback" role="status">{{ session('status') }}</p>@endif
@if($error||session('report_error'))<p class="control-feedback control-error" role="alert">{{ $error??session('report_error') }}</p>@endif
@if($errors->any())<div class="control-feedback control-error" role="alert">@foreach($errors->all() as $message)<p>{{ $message }}</p>@endforeach</div>@endif
@if($report)<p class="control-feedback">Snapshot immutable · {{ $report }} · diambil {{ $analysis['captured_at']??'—' }} UTC. Hak akses diperiksa kembali; nilai historis tidak dihitung ulang.</p>@endif
<form method="get" action="{{ route('dashboard') }}" class="management-filters" data-pending-form>
<input type="hidden" name="mode" value="operational"><input type="hidden" name="tab" value="{{ $tab }}">
<label>Perusahaan dalam scope<select name="company_ids[]" multiple size="3" required>@foreach($companies as $company)<option value="{{ $company->id }}" @selected(in_array($company->id,$input['company_ids']))>{{ $company->company_code }}</option>@endforeach</select></label>

<label>Currency<input name="currency" value="{{ $input['currency'] }}" pattern="[A-Z]{3}" maxlength="3" required></label>
<label>Dari tanggal<input type="date" name="period_start" value="{{ $input['period_start'] }}" required></label>
<label>Cut-off<input type="date" name="cutoff" value="{{ $input['cutoff'] }}" max="{{ now('Asia/Jakarta')->toDateString() }}" required></label>
<label>Control account AR<input name="ar_control" value="{{ $input['ar_control'] }}" maxlength="64" placeholder="Pilih kode akun yang direview"></label>
<label>Control account AP<input name="ap_control" value="{{ $input['ap_control'] }}" maxlength="64" placeholder="Pilih kode akun yang direview"></label>
<label>Ambang SLA (jam)<input type="number" min="1" max="8760" name="sla_hours" value="{{ $input['sla_hours'] }}" required></label>
<button type="submit" class="control-primary" data-pending-label="Menghitung…">Terapkan Filter</button></form>
<p class="management-note">{{ $input['environment']==='Testing'?'TESTING · ':'' }}Data berasal dari bukti lokal FAROS, bukan klaim SAP live. Readiness hanya untuk rekening dan control account terpilih; bukan sertifikasi closing seluruh perusahaan. Nilai belum lengkap tetap “Belum tersedia”.</p>
@if($analysis)

<div class="management-two"><section class="control-card"><h2>{{ $tab==='Ringkasan'?'Ringkasan Lintas Perusahaan':$tab }}</h2><p>Periode {{ $input['period_start'] }} — {{ $input['cutoff'] }} · diambil {{ $analysis['captured_at'] }} UTC</p>
@if($tab==='Riwayat')<p>Buka snapshot di panel riwayat. Capture laporan tidak mengubah status rekonsiliasi.</p>
@elseif($rows->isEmpty())<p role="status">Tidak ada baris untuk filter ini. Ketiadaan data tidak berarti seluruh proses selesai.</p>
@else<div class="management-table"><table><thead><tr>
@if($tab==='Bank')<th>Company / Rekening</th><th>Cut-off / Coverage</th><th>Saldo / Selisih GL</th><th>Mutasi terbukti</th><th>Tindak lanjut</th>
@elseif(in_array($tab,['AR','AP']))<th>Company / Source / Control</th><th>Review</th><th>Outstanding / Selisih GL</th><th>Dokumen / Unknown</th><th>Tindak lanjut</th>
@elseif($tab==='Exceptions')<th>Company</th><th>Modul</th><th>Referensi</th><th>Alasan / Tindak lanjut</th>
@elseif($tab==='SLA')<th>Company / Modul</th><th>Status</th><th>Jam berjalan / selesai</th><th>Ambang</th><th>SLA</th>
@else<th>Perusahaan</th><th>Bank / AR / AP ({{ $input['currency'] }})</th><th>Scope</th><th>Exception</th><th>Readiness</th>@endif</tr></thead><tbody>
@foreach($rows as $row)<tr>
@if($tab==='Bank')<td>#{{ $row['company_id'] }} / #{{ $row['account_id'] }}</td><td><span class="management-state {{ $row['quality']==='VERIFIED'?'is-good':'is-warning' }}">{{ $row['quality'] }}</span><small>{{ $row['period_covered']?'Periode tercakup':'Coverage periode kurang' }} · {{ $row['unmatched'] }} unmatched / {{ $row['transactions'] }}</small></td><td><span class="faros-amount">{{ $fmt($row['balance']) }}</span><small>Selisih <span class="faros-amount">{{ $fmt($row['difference']) }}</span></small></td><td>Masuk <span class="faros-amount">{{ $fmt($row['receipts']) }}</span><small>Keluar <span class="faros-amount">{{ $fmt($row['payments']) }}</span></small></td><td><a href="{{ route('workspace.show',['module'=>'bank','mode'=>'operational','account_id'=>$row['account_id'],'environment'=>$input['environment'],'cutoff'=>$input['cutoff']]) }}">Periksa Bank</a></td>
@elseif(in_array($tab,['AR','AP']))<td>#{{ $row['company_id'] }} / #{{ $row['source_id'] }}<small>{{ $row['company_db'] }} · <x-ui.gl-account :code="$row['control']" :source-id="$row['source_id']" :snapshot-id="$row['snapshot_id'] ?? null" /></small></td><td><span class="management-state {{ $row['complete']?'is-good':'is-warning' }}">{{ $row['complete']?'EVIDENCED':$row['reason'] }}</span><small>{{ $row['review_id']??'Belum ada review eligible' }}</small></td><td><span class="faros-amount">{{ $fmt($row['open_amount']) }}</span><small>Selisih <span class="faros-amount">{{ $fmt($row['difference']) }}</span></small></td><td>{{ $row['documents']??'—' }}<small>Unknown {{ $row['unknown']??'—' }}</small></td><td><a href="{{ route('workspace.show',['module'=>$row['module'],'mode'=>'operational','source_id'=>$row['source_id'],'cutoff'=>$input['cutoff'],'currency'=>$input['currency'],'control_account'=>$row['control'],'environment'=>$input['environment']]) }}">Periksa {{ strtoupper($row['module']) }}</a></td>
@elseif($tab==='Exceptions')<td>#{{ $row['company_id'] }}</td><td>{{ strtoupper($row['module']) }}</td><td>{{ $row['entity_id'] }}</td><td>{{ $row['reason'] }}<small>Lengkapi bukti / review sumber melalui workspace terkait.</small></td>
@elseif($tab==='SLA')<td>#{{ $row['company_id'] }} · {{ strtoupper($row['module']) }}</td><td>{{ $row['status'] }}</td><td>{{ $row['elapsed_hours'] }}</td><td>{{ $row['threshold_hours'] }} jam</td><td><span class="management-state {{ $row['breached']?'is-warning':'is-good' }}">{{ $row['breached']?'MELEWATI AMBANG':'DALAM AMBANG' }}</span><small>{{ $row['case_id'] }}</small></td>
@else<td>{{ $row['company_code'] }}<small>#{{ $row['company_id'] }}</small></td><td><span class="faros-amount">{{ $fmt($row['bank_balance']) }}</span><small>AR <span class="faros-amount">{{ $fmt($row['ar_open']) }}</span> · AP <span class="faros-amount">{{ $fmt($row['ap_open']) }}</span></small></td><td>{{ $row['bank_accounts'] }} rekening<small>{{ $row['sources'] }} sumber</small></td><td>{{ $row['exceptions'] }}</td><td><span class="management-state {{ $row['status']==='READY_IN_SELECTED_SCOPE'?'is-good':'is-warning' }}">{{ $row['status'] }}</span></td>@endif
</tr>@endforeach</tbody></table></div>{{ $rows->links() }}@endif</section>
<aside><section class="control-card"><h2>Simpan & Ekspor</h2><p>Snapshot menyimpan parameter, sumber, hasil, exception, SLA dan waktu pengambilan. Tidak membuat approval finansial.</p>@unless($report)<form method="post" action="{{ route('management.capture') }}" data-pending-form>@csrf<input type="hidden" name="request_key" value="{{ (string)\Illuminate\Support\Str::uuid() }}">@foreach($input as $key=>$value)@if(is_array($value))@foreach($value as $member)<input type="hidden" name="{{ $key }}[]" value="{{ $member }}">@endforeach @else<input type="hidden" name="{{ $key }}" value="{{ $value }}">@endif @endforeach<button type="submit" class="control-primary" data-pending-label="Menyimpan…">Simpan Snapshot</button></form>@else @if($canExport)<a class="control-primary" href="{{ route('management.export',$report) }}">Ekspor CSV privat</a>@else<p>Ekspor memerlukan reports.export untuk seluruh member terkait.</p>@endif @endunless</section><section class="control-card"><h2>Coverage & Exception</h2><strong class="management-big">{{ count($analysis['exceptions']) }}</strong><p>Temuan dalam scope · {{ count($analysis['banks']) }} rekening · {{ count($analysis['documents']) }} pemeriksaan control.</p><p>Bank Matched terpisah dari AR/AP Settled. Approval tidak menggantikan verifikasi bukti. Transfer Holding tidak ditambahkan kembali sebagai kas.</p></section></aside></div>
@else<p class="control-feedback" role="status">Belum ada laporan yang dapat ditampilkan. Perbaiki filter, sumber dan akses, lalu coba kembali.</p>@endif
<section class="control-card"><h2>Riwayat Snapshot Laporan</h2><div class="management-table"><table><thead><tr><th>Snapshot</th><th>Cut-off</th><th>Captured UTC</th><th>Aksi</th></tr></thead><tbody>@forelse($history as $item)<tr><td>{{ $item->id }}</td><td>{{ $item->cutoff }}</td><td>{{ $item->captured_at }}</td><td><a data-premium-nav href="{{ route('management.show',$item->id) }}">Buka snapshot</a></td></tr>@empty<tr><td colspan="4">Belum ada snapshot yang dapat diakses pada environment/currency ini.</td></tr>@endforelse</tbody></table></div>{{ $history->links() }}</section></div>
@endsection
