@if($bankBalanceOverview ?? null)
@php($bo=$bankBalanceOverview)
<link rel="stylesheet" href="{{ asset('css/bank-balance-overview.css') }}">
<section class="bank-balance-overview" data-bank-balance-overview aria-label="Saldo global perusahaan dan rincian rekening">
    <header><div><span class="bank-balance-eyebrow">POSISI SALDO PERUSAHAAN</span><h3>{{ $bo['company']['company_code'] }} · {{ $bo['company']['company_name'] }}</h3></div><span class="bank-balance-context">{{ $bo['environment'] }} · Sumber SAP #{{ $bo['source_id'] }}</span></header>
    <p class="control-caption">Saldo per <strong>{{ $bo['date'] }}</strong> · Snapshot SAP hingga {{ $bo['snapshot_cutoff'] }}. Seluruh rekening aktif pada perusahaan dan sumber SAP terpilih; setiap mata uang dihitung terpisah.</p>
    @forelse($bo['groups'] as $group)
    @php($money=fn($v)=>$v===null?'Belum tersedia':app(\App\Support\OperationalDashboard::class)->money($v,$group['currency']))
    <div class="bank-balance-group" data-balance-currency="{{ $group['currency'] }}">
        @if(in_array(true,array_column($group['rows'],'pending'),true))
        <p class="control-feedback" role="status"><span class="bank-balance-loader" aria-hidden="true"></span> Menyiapkan bukti saldo GL di latar belakang. <a href="{{ request()->fullUrl() }}">Periksa kembali</a></p>
        @endif
        <div class="bank-balance-totals">
            <div><span>{{ $group['bank_total']===null?'Saldo rekening tersedia':'Total saldo rekening' }} · {{ $group['currency'] }}</span><strong data-balance-total="bank">{{ $money($group['bank_total']??$group['bank_subtotal']) }}</strong><small>{{ $group['bank_known'] }} / {{ $group['account_count'] }} rekening memiliki saldo approved pada tanggal ini</small>@if($group['bank_total']===null)<small>{{ $group['bank_subtotal']===null?'Belum ada saldo rekening approved pada tanggal ini':'Sebagian saldo · '.($group['account_count']-$group['bank_known']).' rekening belum tersedia' }}</small>@endif</div>
            <div><span>{{ $group['gl_total']===null?'Saldo GL tersedia':'Total saldo GL terkait' }} · {{ $group['currency'] }}</span><strong data-balance-total="gl">{{ $money($group['gl_total']??$group['gl_subtotal']) }}</strong><small>{{ $group['gl_known'] }} / {{ $group['coa_count'] }} COA unik terbukti @if($group['unmapped']) · {{ $group['unmapped'] }} rekening belum dipetakan @endif</small>@if($group['gl_total']===null)<small>{{ $group['gl_subtotal']===null?'Belum ada saldo GL yang terbukti':'Sebagian saldo · bukti COA lainnya belum lengkap' }}</small>@endif</div>
            <div><span>{{ $group['difference']===null?'Selisih rekening tersedia':'Selisih total rekening − GL' }}</span><strong data-balance-total="difference">{{ $money($group['difference']??$group['paired_difference']??null) }}</strong><small>@if($group['difference']!==null)Perbandingan saldo, bukan status approval / matching @elseif(($group['paired_count']??0)>0){{ $group['paired_count'] }} / {{ $group['account_count'] }} rekening memiliki kedua saldo · selisih sebagian rekening @else Menunggu saldo bank dan GL pada rekening serta tanggal yang sama @endif</small></div>
        </div>
        <div class="control-scroll"><table><caption>Rincian rekening dan COA terkait · {{ $group['currency'] }}</caption><thead><tr><th>Rekening bank</th><th>COA / GL terkait</th><th>Saldo rekening</th><th>Saldo GL terbukti</th><th>Selisih</th><th>Keterangan</th></tr></thead><tbody>
        @foreach($group['rows'] as $row)
        <tr data-balance-account="{{ $row['id'] }}" data-balance-statement="{{ $row['statement_id']??'' }}"><th scope="row">{{ $row['bank'] }} · ••••{{ $row['last_four'] }}</th><td>{{ $row['coa'] ?: 'Belum dipetakan' }}@if($row['shared_coa'])<small>COA bersama · total dihitung sekali</small>@endif</td><td>{{ $row['bank_balance']===null?'Belum tersedia':$money($row['bank_balance']) }}</td><td>{{ $row['gl_balance']===null?'Belum terbukti':$money($row['gl_balance']) }}</td><td>{{ $row['shared_coa']?'COA bersama':($row['difference']===null?'Belum terbukti':$money($row['difference'])) }}</td><td><small>{{ $row['bank_status'] }}</small><small>{{ $row['gl_status'] }}</small></td></tr>
        @endforeach
        </tbody></table></div>
    </div>
    @empty
    <p class="control-feedback" role="status">Belum ada rekening aktif pada perusahaan dan sumber ini.</p>
    @endforelse
    <p class="control-caption">Total GL hanya mencakup COA yang dipetakan ke rekening terdaftar; COA bersama dihitung satu kali. Saldo yang belum terbukti tidak dianggap nol. Rekening koran berbeda tanggal tidak digabungkan.</p>
</section>
@endif
