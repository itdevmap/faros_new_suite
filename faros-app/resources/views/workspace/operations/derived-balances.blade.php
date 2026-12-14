@if($balanceDerivation)
<p class="control-feedback" role="note"><strong>Dihitung dari mutasi.</strong> Saldo awal = saldo transaksi pertama + debit pertama - kredit pertama. Saldo akhir = saldo transaksi terakhir. Seluruh saldo berjalan serta total dan frekuensi debit/kredit pada laporan bank telah dicocokkan. Baris sumber {{ $balanceDerivation['first_source_row'] }} sampai {{ $balanceDerivation['last_source_row'] }} ({{ $balanceDerivation['transaction_count'] }} transaksi). Nilai hasil perhitungan, bukan label saldo tercetak. Approval keuangan tetap terpisah.</p>
@endif
