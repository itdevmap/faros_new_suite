@php($journals = collect($report['plUnprovenJournals'] ?? [])->sortBy(fn($j) => $j['company'].':'.$j['source_id'].':'.$j['date'].':'.$j['journal']))
@if($journals->isNotEmpty())
<section class="closing-card" data-closing-pnl-journal-references>
<header><h3>Jurnal penyebab P&amp;L belum lengkap</h3><span>{{ $journals->count() }} jurnal · jenis jurnal belum terbukti</span></header>
<p class="closing-caption">Cari <strong>No. Transaksi / Trans. No. (JdtNum)</strong> berikut pada Journal Entry di SAP dengan CompanyDB yang sama. Nomor ini berasal dari jurnal sumber, bukan nomor invoice. Daftar mencakup periode laporan dan bulan pembanding. Status ini belum menyatakan jurnal tersebut salah atau merupakan jurnal penutup.</p>
<div class="closing-table-scroll" style="max-height:420px;overflow:auto"><table class="closing-matrix">
<thead><tr><th>Perusahaan / sumber SAP</th><th>No. jurnal SAP (JdtNum)</th><th>Tanggal posting</th><th>Periode</th><th>Baris P&amp;L terdampak</th></tr></thead>
<tbody>@foreach($journals as $j)
<tr><th>{{ $j['company'] }}<small>{{ $j['company_db'] }} · {{ $j['environment'] }} · Sumber #{{ $j['source_id'] }}</small></th><td><strong>{{ $j['journal'] }}</strong></td><td>{{ \Carbon\CarbonImmutable::parse($j['date'])->format('d/m/Y') }}</td><td>{{ $j['period']==='current'?'Periode laporan':'Bulan pembanding' }}</td><td>{{ $j['affected_lines'] }}</td></tr>
@endforeach</tbody></table></div>
</section>
@endif
