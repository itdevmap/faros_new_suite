@php($displayPayment=$payments->first())
<section class="canonical-payment-evidence" data-payment-evidence>
<h3>{{ $module==='ar'?'Detail Incoming Payment':'Detail Outgoing Payment' }}</h3>
<div class="canonical-selected-bank"><span><strong>{{ $displayPayment?'#'.$displayPayment['source_key']:'Belum ada payment terpilih' }}</strong><small>{{ $displayPayment['card_code']??'Pilih sumber, currency dan akun kontrol' }}</small></span><strong>{{ $displayPayment['cash_total']??'Belum tersedia' }}</strong></div>
<dl class="ops-source-facts"><dt>Tanggal / Currency</dt><dd>{{ $displayPayment['date']??'Belum tersedia' }} &middot; {{ $displayPayment['currency']??'Belum tersedia' }}</dd><dt>Aplikasi diketahui</dt><dd>{{ $displayPayment['known_applied']??'Belum tersedia' }}</dd><dt>Unapplied dari sumber</dt><dd>{{ $displayPayment['unapplied']??'Belum tersedia' }}</dd></dl>
<h3>Alokasi Pembayaran dari SAP</h3>
<div class="control-scroll"><table data-source-allocations><thead><tr><th>Invoice</th><th>Tanggal Aplikasi</th><th>Nominal</th></tr></thead><tbody>@forelse($displayPayment['links']??[] as $link)<tr><td>#{{ $link['invoice_key'] }}</td><td>{{ $link['date'] }}</td><td><span class="faros-amount">{{ $link['amount'] }}</span></td></tr>@empty<tr><td colspan="3" class="ops-empty">Belum ada alokasi sumber yang dapat dibuktikan.</td></tr>@endforelse</tbody></table></div>
<a class="control-link" data-premium-nav href="{{ request()->fullUrlWithQuery(['tab'=>$module==='ar'?'Incoming Payment':'Outgoing Payment']) }}">Lihat seluruh payment &amp; bukti alokasi</a>
<p class="control-caption">Alokasi di atas berasal dari SAP. Draft review FAROS menyimpan pemeriksaan bukti; tidak membuat atau mengubah alokasi payment SAP.</p>
</section>
