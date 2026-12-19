@if($advances)
<details class="ar-extended-source">
    <summary>Down Payment terkait</summary>
    <p class="ar-muted">FAROS memeriksa pemakaian DP melalui dokumen dan jurnal SAP. Nominal DP yang terverifikasi diperhitungkan satu kali pada invoice.</p>
    <div class="control-scroll"><table>
        <thead><tr><th>Dokumen DP</th><th>Jenis</th><th>Total DP</th><th>Dibayar saat snapshot</th><th>Dipakai pada invoice</th><th>Verifikasi</th></tr></thead>
        <tbody>
        @foreach($advances as $advance)
            <tr>
                <td>{{ $advance['document'] ?? $advance['source_key'] ?? 'Belum terbukti' }}</td>
                <td>{{ $advance['canceled'] ? 'Dibatalkan' : match($advance['type']) {'request' => 'DP Request', 'invoice' => 'DP Invoice', default => 'Belum terbukti'} }}</td>
                @foreach(['total', 'paid_at_capture', 'drawn_on_invoice'] as $field)
                <td><span class="faros-amount">{{ $advance[$field] === null ? 'Belum terbukti' : app(\App\Support\OperationalDashboard::class)->money($advance[$field], $advanceCurrency) }}</span></td>
                @endforeach
                <td>{{ ($advance['settlement_verified'] ?? false) ? 'Terverifikasi' : 'Menunggu bukti' }}</td>
            </tr>
        @endforeach
        </tbody>
    </table></div>
</details>
@endif
