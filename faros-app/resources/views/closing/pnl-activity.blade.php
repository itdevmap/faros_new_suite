@php
use App\Services\Closing\{ClosingAccess, ClosingReport, ClosingMath as M};
$activity = collect($report['plActivity'] ?? [])->sortBy(fn($a) => $a['company'].':'.$a['code']);
$unmappedActivity = $activity->filter(fn($a) => $a['group'] === null)->count();
$trendCompanies = app(ClosingAccess::class)->companies(request()->user(), 'coa-trend');
@endphp
<section class="closing-card" data-closing-pnl-activity>
<header><h3>Rincian akun P&amp;L dari jurnal SAP</h3><span>{{ $activity->count() }} akun dengan aktivitas saat ini / bulan sebelumnya · {{ $input['currency'] }}</span></header>
@if($unmappedActivity)
<p class="closing-caption">Data jurnal tersedia. Pesan <strong>COA belum dipetakan</strong> berarti akun belum mempunyai kategori P&amp;L yang dibuktikan, seperti beban operasional, nonoperasional atau pajak; bukan berarti data SAP hilang.</p>
@else
<p class="closing-caption" data-closing-pnl-categories-complete>Kategori seluruh akun beraktivitas sudah tersedia. P&amp;L final tetap mengikuti pemeriksaan kebutuhan data di atas, termasuk jenis jurnal untuk pengecualian jurnal penutup.</p>
@endif
<p class="closing-warning">Rincian berikut adalah <strong>mutasi mentah sebelum pengecualian jurnal penutup</strong>, bukan laba bersih atau P&amp;L final. Kredit − debit ditampilkan dengan tanda asli; beban umumnya negatif. Kebutuhan bukti yang masih tercantum harus dilengkapi sebelum KPI resmi dihitung. Akun bulan sebelumnya tetap ditampilkan agar penghambat pembanding dapat ditelusuri.</p>
@if($activity->contains(fn($a) => !empty($a['confirmed_closing_journals'])))
<p class="closing-caption">Penutup terkonfirmasi: klasifikasi FAROS berdasarkan konfirmasi pengguna pada jurnal yang ditentukan; dikecualikan dari P&amp;L, tetap tampil dalam mutasi mentah. Jenis jurnal asli SAP tidak diubah.</p>
@endif
<div class="closing-table-scroll" style="max-height:520px;overflow:auto"><table class="closing-matrix">
<thead><tr><th>SBU / COA</th><th>Nama akun / kategori</th><th>No. Jurnal SAP (JdtNum)</th><th>Debit periode</th><th>Kredit periode</th><th>Kredit − debit periode</th><th>Kredit − debit bulan sebelumnya</th><th>Kesiapan laporan</th></tr></thead>
<tbody>
@foreach($activity as $a)
<tr><th>{{ $a['company'] }}<small>{{ $a['code'] }}</small>
@if(in_array($a['company_id'],$trendCompanies,true))<a href="{{ route('closing.index',['tab'=>'coa-trend','start_month'=>$input['end_month'],'end_month'=>$input['end_month'],'company_ids'=>[$a['company_id']],'currency'=>$input['currency'],'coa'=>[$a['key']],'trend_mode'=>'sbu','interval'=>'monthly']) }}">Telusuri jurnal</a>@endif</th>
<td>{{ $a['name'] }}<small>{{ ClosingReport::PL_GROUPS[$a['group']] ?? 'Belum dipetakan' }}</small></td>
<td data-closing-account-journals><div style="max-height:120px;overflow:auto;min-width:180px;white-space:normal">
@foreach(['current'=>'Periode laporan','previous'=>'Bulan pembanding'] as $period=>$label)
@if(!empty($a['journals'][$period]))<small>{{ $label }}</small>
@foreach($a['journals'][$period] as $journal=>$date)<span title="Tanggal posting {{ \Carbon\CarbonImmutable::parse($date)->format('d/m/Y') }}">{{ $journal }}@if(!empty($a['confirmed_closing_journals'][$journal])) (penutup terkonfirmasi)@endif</span>@unless($loop->last), @endunless @endforeach
@endif
@endforeach
</div></td>
<td>{{ M::money($a['current_lines'] ? $a['debit'] : null) }}</td>
<td>{{ M::money($a['current_lines'] ? $a['credit'] : null) }}</td>
<td>{{ M::money($a['current_lines'] ? $a['movement'] : null) }}</td>
<td>{{ M::money($a['previous_lines'] ? $a['previous_movement'] : null) }}</td>
<td>{{ $a['group'] ? 'Kategori tersedia' : 'Kategori perlu dipetakan' }}
@if($a['unknown_type_lines'])<small>Jenis jurnal belum terbukti: {{ $a['unknown_type_lines'] }} baris</small>@endif
<small>{{ $a['current_lines'] }} baris periode · {{ $a['previous_lines'] }} baris pembanding</small></td></tr>
@endforeach
</tbody></table></div>
<p class="closing-caption">Perusahaan, periode, currency dan bukti snapshot mengikuti filter dan sumber di atas. Klik Telusuri jurnal untuk membuka Tren COA dengan akun dan SBU yang sama. Kategori mengikuti aturan sumber pada laporan; perubahan mapping tidak mengubah COA atau jurnal SAP.</p>
</section>
