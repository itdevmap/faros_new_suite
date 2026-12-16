@php
    $ga=$bankGlAnalysis??null;
    $gm=fn($n)=>$n===null?'Belum terbukti':app(\App\Support\OperationalDashboard::class)->money($n,$account?->currency_code??'');
    $gc=$ga['comparison']??null;
    $bankOpening=$gc?\App\Support\Decimal::sub($gc['bank_closing'],$gc['bank_movement']):null;
    $glOpening=($gc['gl_closing']??null)===null?null:\App\Support\Decimal::sub($gc['gl_closing'],$gc['gl_movement']);
    $openingDifference=$glOpening===null?null:\App\Support\Decimal::sub($bankOpening,$glOpening);
    $gbase=['module'=>'bank','mode'=>'operational','tab'=>'Bank-to-GL','environment'=>$environment,'account_id'=>$account?->id,'snapshot_id'=>$snapshot?->id,'cutoff'=>$cutoff,'statement_snapshot_id'=>$ga['statement_id']??request('statement_snapshot_id')];
@endphp
<link rel="stylesheet" href="{{ asset('css/bank-gl-analysis.css') }}">
<section class="bank-gl-analysis" data-bank-gl-analysis data-source-revision="{{ request()->attributes->get('faros.context')['revision']??'' }}" @if($bankGlPending??false) data-bank-gl-pending data-refresh-url="{{ request()->fullUrl() }}" @endif>
@if(!empty($error))<p class="control-feedback error" role="alert">{{ $error }}</p>@endif
@if(!empty($ga['refreshing']))<p class="control-feedback" role="status" data-bank-last-verified>Hasil terakhir terverifikasi {{ $ga['prepared_at'] }} untuk sumber dan periode yang sama. Pemeriksaan ulang berjalan; nilai ini tidak mengajukan atau menyetujui rekonsiliasi.</p>@endif
@if($bankGlPending??false)
<div class="control-feedback" role="status" data-gl-preparation><span class="premium-spinner" aria-hidden="true"></span> <span data-gl-preparation-message>Menyiapkan bukti Bank-to-GL di latar belakang. Anda dapat berpindah tab; hasil akan tampil otomatis setelah siap.</span><progress aria-label="Persiapan bukti Bank-to-GL"></progress><button type="button" class="control-button" data-gl-preparation-retry hidden>Coba lagi</button></div>
@endif
<x-ui.card title="Analisis Bank-to-GL" icon="layers">
<p class="ops-note">Sistem membandingkan rekening koran approved dengan baris jurnal rekening bank di SAP. IP/OP dan dokumen pendukung tidak dijumlahkan lagi sebagai arus kas.</p>
@include('workspace.pages.bank-gl-opening')
<form method="get" class="control-filter"><input type="hidden" name="mode" value="operational"><input type="hidden" name="tab" value="Bank-to-GL"><input type="hidden" name="environment" value="{{ $environment }}"><input type="hidden" name="account_id" value="{{ $account?->id }}"><input type="hidden" name="snapshot_id" value="{{ $snapshot?->id }}"><input type="hidden" name="cutoff" value="{{ $cutoff }}"><label>Rekening koran<select name="statement_snapshot_id"><option value="">Otomatis: periode terbaru yang tercakup</option>@foreach($statementSnapshots as $s)<option value="{{ $s->id }}" @selected(($ga['statement_id']??request('statement_snapshot_id'))===$s->id)>{{ $s->period_start }} — {{ $s->period_end }}</option>@endforeach</select></label><button type="submit" class="control-button">Terapkan</button></form>
@include('workspace.pages.bank-balance-overview')
@if($ga)
<p class="control-feedback" data-gl-account-scope><strong>Detail rekening terpilih: {{ $account->bank_code }} · ••••{{ $account->last_six }}</strong> · COA {{ $account->gl_account }} · {{ $ga['currency'] }}. Angka di bawah hanya untuk rekening ini; posisi perusahaan di atas mencakup seluruh rekening pada tanggal yang sama.</p>
<p class="control-caption" data-gl-window>Periode perbandingan <strong>{{ $gc['window'][0] }} — {{ $gc['window'][1] }}</strong> · Batas snapshot SAP {{ $cutoff }} · {{ $ga['currency'] }}</p>
<p class="control-caption" data-gl-freshness>Data disiapkan: {{ !empty($ga['prepared_at']) ? \Carbon\CarbonImmutable::parse($ga['prepared_at'])->timezone('Asia/Jakarta')->format('d/m/Y H:i:s').' WIB' : 'Waktu belum tersedia' }} · Snapshot SAP: {{ \Carbon\CarbonImmutable::parse($snapshot->captured_at, 'UTC')->timezone('Asia/Jakarta')->format('d/m/Y H:i:s') }} WIB · {{ $ga['bank_allocation']['total'] }} mutasi bank / {{ $ga['gl_allocation']['total'] }} baris GL diperbandingkan.</p>
<div class="bank-gl-kpis">
@foreach(['movement_difference'=>'Selisih mutasi neto','bank_closing'=>'Saldo akhir bank','gl_closing'=>'Saldo akhir GL terbukti','closing_difference'=>'Selisih saldo akhir'] as $key=>$label)
<div><span>{{ $label }}</span><strong data-gl-metric="{{ $key }}">{{ $gm($gc[$key]) }}</strong></div>
@endforeach
</div>
<p class="control-feedback" role="status">{{ \App\Support\Decimal::cmp($gc['movement_difference'],'0')===0?'Mutasi neto seimbang.':'Terdapat selisih mutasi neto.' }} {{ $gc['history_complete']?'Saldo GL dihitung dari riwayat jurnal yang cakupannya telah diverifikasi.':'Saldo akhir GL belum dapat dipastikan: bukti saldo awal / jurnal historis lengkap belum tersedia.' }}</p>
@if($ga['net_zero_only'])<p class="control-feedback" role="note">Selisih neto nol belum berarti rekonsiliasi selesai. Periksa sisa alokasi dan bukti saldo akhir di bawah.</p>@endif
<div class="control-scroll"><table><caption>Perhitungan arus kas pada periode yang sama</caption><thead><tr><th>Komponen</th><th>Bank</th><th>SAP GL</th><th>Bank − GL</th></tr></thead><tbody>
<tr data-gl-opening-bridge><th>Saldo awal periode</th><td>{{ $gm($bankOpening) }}</td><td>{{ $gm($glOpening) }}</td><td data-gl-opening-difference>{{ $gm($openingDifference) }}</td></tr>
<tr><th>Uang masuk</th><td>{{ $gm($ga['movement']['bank_in']) }}</td><td>{{ $gm($ga['movement']['gl_in']) }}</td><td>{{ $gm($ga['movement']['in_difference']) }}</td></tr>
<tr><th>Uang keluar</th><td>{{ $gm($ga['movement']['bank_out']) }}</td><td>{{ $gm($ga['movement']['gl_out']) }}</td><td>{{ $gm($ga['movement']['out_difference']) }}</td></tr>
<tr><th>Mutasi neto</th><td>{{ $gm($gc['bank_movement']) }}</td><td>{{ $gm($gc['gl_movement']) }}</td><td>{{ $gm($gc['movement_difference']) }}</td></tr>
<tr data-gl-closing-bridge><th>Saldo akhir periode</th><td>{{ $gm($gc['bank_closing']) }}</td><td>{{ $gm($gc['gl_closing']) }}</td><td>{{ $gm($gc['closing_difference']) }}</td></tr>
</tbody></table></div>
<p class="control-caption" data-gl-balance-bridge>Selisih saldo akhir = selisih saldo awal + selisih mutasi neto: {{ $gm($openingDifference) }} + {{ $gm($gc['movement_difference']) }} = {{ $gm($gc['closing_difference']) }}. Selisih saldo dan mutasi dapat berbeda jika sudah ada selisih pada saldo awal.</p>
@if(\App\Support\Decimal::cmp($gc['movement_difference'],'0')===0 && (\App\Support\Decimal::cmp($ga['movement']['in_difference'],'0')!==0 || \App\Support\Decimal::cmp($ga['movement']['out_difference'],'0')!==0))
<p class="control-feedback" data-gl-gross-warning>Mutasi neto seimbang, tetapi uang masuk dan keluar bank berbeda dari GL. Selisih kedua arah saling mengimbangi; periksa rincian harian dan sisa alokasi. Neto nol tidak berarti seluruh transaksi cocok.</p>
@endif
<p class="control-caption">Bank: kredit − debit = saldo akhir − saldo awal. SAP rekening bank: debit − kredit. Selisih neto = mutasi bank − mutasi GL. Pembalikan jurnal tetap dihitung sesuai arah dan tanggal pencatatannya.</p>
@if($ga['offsets']['lines'])<p class="control-feedback" data-gl-offsets>Sistem menemukan {{ $ga['offsets']['lines'] }} baris dalam {{ $ga['offsets']['journals'] }} jurnal SAP yang saling meniadakan pada rekening dan tanggal yang sama: masuk {{ $gm($ga['offsets']['in']) }} dan keluar {{ $gm($ga['offsets']['out']) }}. Nilai netonya nol. Baris ini tetap tercantum pada sisa alokasi; temuan ini belum menetapkan Matched, pembatalan, atau penyelesaian SAP.</p>@endif
@if($ga['matching_reasons'])<div class="control-scroll"><table data-gl-matching-reasons><caption>Analisis sistem: mengapa mutasi belum dialokasikan final</caption><thead><tr><th>Hasil analisis</th><th>Jumlah mutasi</th></tr></thead><tbody>@foreach($ga['matching_reasons'] as $reason=>$count)<tr><td>{{ match($reason){'NOT_ANALYZED'=>'Belum ada hasil matching untuk mutasi ini.','STALE_ANALYSIS'=>'Hasil matching memakai snapshot, cut-off atau kebijakan yang berbeda.','MULTIPLE_EXACT_CANDIDATES'=>'Lebih dari satu kandidat cocok; relasi harus dipastikan sebelum alokasi.','FINAL_ALLOCATION_ALREADY_COMPLETE'=>'Hasil lama menyatakan penuh; sisa final saat ini tetap perlu diperiksa.',default=>\App\Support\OperationMessage::forCode($reason)} }}</td><td>{{ $count }}</td></tr>@endforeach</tbody></table></div>@endif
@if($ga['matching_constraints'])<p class="control-caption">Syarat yang belum terpenuhi pada kandidat teratas transaksi perlu review; satu kandidat dapat mempunyai beberapa alasan:</p><ul>@foreach($ga['matching_constraints'] as $key=>$count)<li>{{ match($key){'namespace_currency'=>'Perusahaan, sumber atau mata uang belum sesuai','direction'=>'Arah uang belum sesuai','within_seven_days_and_cutoff'=>'Tanggal di luar toleransi / cut-off','positive_capacity'=>'Sisa kapasitas tidak tersedia','exact_residual_amount'=>'Nominal sisa bank dan GL belum sama','strong_reference'=>'Referensi bank belum sesuai','verified_relationship'=>'Hubungan dokumen SAP belum terbukti','search_coverage_complete','candidate_search_complete'=>'Cakupan pencarian belum lengkap','previous_rejection_resolved'=>'Keputusan penolakan sebelumnya belum diselesaikan',default=>'Pemeriksaan bukti tambahan'} }}: {{ $count }} kandidat.</li>@endforeach</ul>@endif
@elseif(!($bankGlPending??false) && empty($error))
<p class="ops-empty">Belum ada rekening koran approved yang seluruh periodenya tercakup snapshot SAP pada cut-off ini. Periksa rekening, sumber, periode, dan bukti rekening koran. Nilai yang belum terbukti tidak dianggap nol.</p>
@endif
</x-ui.card>
@if($ga)
<x-ui.card title="Pasangan mutasi bank dan SAP GL" icon="layers">
    <p class="control-caption">Urut berdasarkan tanggal mutasi bank. Kandidat ditampilkan jika tanggal, arah, dan nominal sisa sama serta hanya ada satu baris di masing-masing sisi. Periksa referensi kandidat di Matching.</p>
    <div class="control-scroll" tabindex="0" role="region" aria-label="Pasangan mutasi bank dan SAP GL">
        <table data-gl-row-pairs>
            <thead><tr><th scope="col">Tanggal bank</th><th scope="col">Mutasi bank</th><th scope="col">Tanggal GL</th><th scope="col">Jurnal : Line</th><th scope="col">Nominal pasangan</th><th scope="col">Status</th></tr></thead>
            <tbody>
            @forelse($ga['pairs']['rows'] as $pair)
                <tr data-gl-pair-status="{{ $pair['status'] }}">
                    <td>{{ $pair['bank_date'] }}</td>
                    <td><a data-premium-nav href="{{ route('workspace.show',array_replace($gbase,['tab'=>'Matching','statement_snapshot_id'=>null,'bank_transaction_id'=>$pair['bank_id']])) }}">Mutasi #{{ substr($pair['bank_id'],0,8) }}</a><br>{{ $gm($pair['bank_signed']) }}</td>
                    <td>{{ $pair['gl_date'] }}</td>
                    <td>
                        @if(config('v2.matching_workbench') && config('v2.matching'))
                            <a data-premium-nav href="{{ route('workspace.show',array_replace($gbase,['tab'=>'Matching','statement_snapshot_id'=>null,'gl_key'=>$pair['gl_id']])) }}">{{ $pair['gl_id'] }}</a>
                        @else
                            {{ $pair['gl_id'] }}
                        @endif
                        <br>{{ $gm($pair['gl_signed']) }}
                    </td>
                    <td>{{ $gm(\App\Support\Decimal::cmp($pair['bank_signed'],'0') < 0 ? '-'.$pair['amount'] : $pair['amount']) }}</td>
                    <td>{{ match($pair['status']) {'final' => 'Alokasi final', 'provisional' => 'Matched sementara', 'candidate' => 'Kandidat · perlu review'} }}</td>
                </tr>
            @empty
                <tr><td colspan="6">Belum ada pasangan yang dapat ditampilkan pada periode ini. Periksa sisa alokasi di bawah.</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
    @if($ga['pairs']['total'])
        @include('workspace.pages.bank-gl-pagination',['gp'=>$ga['pairs'],'gparam'=>'pair_gl_page'])
    @endif
</x-ui.card>
<div class="bank-gl-pair">
@foreach(['bank'=>'Mutasi bank','gl'=>'Baris jurnal SAP GL'] as $side=>$title)
@php($allocation=$ga[$side.'_allocation'])
<x-ui.card :title="$title.' — sisa alokasi'" icon="bank">
<p data-gl-allocation="{{ $side }}">{{ $allocation['total'] }} {{ $side==='bank'?'transaksi':'baris' }} · {{ $allocation['fully_allocated'] }} teralokasi penuh · {{ $allocation['partial'] }} parsial · {{ $allocation['unallocated'] }} belum dialokasikan</p>
<p>Sisa masuk <strong>{{ $gm($allocation['remaining_in']) }}</strong> · Sisa keluar <strong>{{ $gm($allocation['remaining_out']) }}</strong></p>
<p class="control-caption">Alokasi FAROS final yang terverifikasi saat ini. Draft / Matched sementara belum dihitung sebagai alokasi final. Status ini terpisah dari SAP Internal Reconciliation.</p>
<div class="control-scroll"><table><thead><tr><th>Tanggal</th><th>{{ $side==='bank'?'Mutasi':'Jurnal : Line' }}</th><th>Nominal bertanda</th><th>Sisa</th></tr></thead><tbody>
@forelse($ga[$side]['rows'] as $row)<tr><td>{{ $row['date'] }}</td><td>@if($side==='bank')<a data-premium-nav href="{{ route('workspace.show',array_replace($gbase,['tab'=>'Matching','statement_snapshot_id'=>null,'bank_transaction_id'=>$row['id']])) }}">Buka mutasi #{{ substr($row['id'],0,8) }}</a>@elseif(config('v2.matching_workbench') && config('v2.matching'))<a data-premium-nav href="{{ route('workspace.show',array_replace($gbase,['tab'=>'Matching','statement_snapshot_id'=>null,'gl_key'=>$row['id']])) }}">Lihat kandidat bank {{ $row['id'] }}</a>@else{{ $row['id'] }}@endif</td><td>{{ $gm($row['signed']) }}</td><td>{{ $gm($row['remaining']) }}</td></tr>@empty<tr><td colspan="4">Seluruh nominal pada sisi ini telah dialokasikan final di FAROS.</td></tr>@endforelse
</tbody></table></div>
@include('workspace.pages.bank-gl-pagination',['gp'=>$ga[$side],'gparam'=>$side==='bank'?'bank_gl_page':'gl_gl_page'])
</x-ui.card>
@endforeach
</div>
<x-ui.card title="Analisis harian" icon="calendar"><p class="ops-note">Perbedaan tanggal, biaya bank, bunga, transaksi belum dicatat dan pembalikan perlu ditelusuri melalui mutasi serta jurnal terkait; sistem tidak membuat jurnal koreksi SAP.</p>
<div class="control-scroll"><table><thead><tr><th>Tanggal</th><th>Bank masuk</th><th>Bank keluar</th><th>GL masuk</th><th>GL keluar</th><th>Selisih neto</th></tr></thead><tbody>
@foreach($ga['daily']['rows'] as $day)<tr><td>{{ $day['date'] }}</td>@foreach(['bank_in','bank_out','gl_in','gl_out','difference'] as $key)<td>{{ $gm($day[$key]) }}</td>@endforeach</tr>@endforeach
</tbody></table></div>@include('workspace.pages.bank-gl-pagination',['gp'=>$ga['daily'],'gparam'=>'day_gl_page'])
</x-ui.card>
@endif
</section>
