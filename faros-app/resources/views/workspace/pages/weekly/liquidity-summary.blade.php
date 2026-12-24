@if(($totals['kmk_accounts']??0)>0)
<section class="wcw-panel" data-kmk-summary aria-label="Pemisahan kas dan fasilitas KMK">
<h2>Kas Operasional & Pemakaian KMK</h2>
<div class="wcw-formula"><span>Subtotal kas operasional terbukti <strong>{{ $money($totals['opening_subtotal']) }}</strong></span><span>KMK digunakan <strong>{{ $money($totals['kmk_used']) }}</strong></span></div>
<p class="control-caption" data-kmk-additional>Tambahan KMK dalam proyeksi: <strong>{{ $money($dailyTotal['kmk_additional']??null) }}</strong> · Memerlukan verifikasi limit dan persetujuan fasilitas; belum menjadi dana tersedia.</p>
<details><summary>Rincian {{ $totals['kmk_accounts'] }} rekening KMK dan saldo sumber asli</summary>
<p>Saldo sumber neto {{ $money($totals['signed_opening']) }} = kas operasional − KMK digunakan. Nilai merupakan subtotal bukti tersedia; periksa kelengkapan seluruh perusahaan.</p>
<p>Sisa plafon KMK belum tersedia dan tidak dihitung sebagai kas. Penerimaan ke rekening KMK mengurangi pemakaian terlebih dahulu. Pokok pinjaman existing tidak otomatis menjadi kebutuhan setoran holding.</p>
<div class="control-scroll"><table><thead><tr><th>Perusahaan / Rekening</th><th>Kas operasional</th><th>KMK digunakan</th><th>Saldo sumber asli</th><th>Dasar klasifikasi</th></tr></thead><tbody>
@foreach($accounts as $bank)@if(($positions[$bank->id]['liquidity_type']??'operating')==='kmk')
<tr><th>{{ $companies->firstWhere('id',$bank->company_id)?->company_code }} · {{ $bank->bank_code }} •{{ $bank->last_six }}</th><td>{{ $money($positions[$bank->id]['cash_balance']) }}</td><td>{{ $money($positions[$bank->id]['kmk_used']) }}</td><td>{{ $money($positions[$bank->id]['balance']) }}</td><td>{{ $bank->liquidity_reference }}<small>Klasifikasi v{{ $bank->liquidity_version }} · {{ $positions[$bank->id]['status'] }}</small></td></tr>
@endif @endforeach
</tbody></table></div>
</details>
</section>
@endif
