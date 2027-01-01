<section class="wcw-panel wcw-tint" data-loan-register data-account="{{ $account->id }}" data-cutoff="{{ $cutoff }}" data-week="{{ $week }}" data-end="{{ $end }}" data-currency="{{ $currency }}">
    <h3>Master Cicilan &amp; Leasing</h3>
    <p>Batas approval berdasarkan <strong>total sisa jadwal kontrak</strong> pada tanggal sumber, termasuk pokok, bunga dan biaya. Approval data jadwal tidak mengesahkan pinjaman atau pembayaran. Alokasi budget tidak mengurangi saldo utang aktual.</p>
    <div class="wcw-toolbar"><button type="button" class="control-button" data-loan-load>Buka / Perbarui Master</button><button type="button" class="control-button" data-loan-new @disabled(!$abilities['plan'])>+ Master Jadwal</button></div>
    <p data-loan-feedback role="status" aria-live="polite">Master dibaca saat dibuka; tidak menjalankan sync SAP.</p>
    <div data-loan-list></div><div class="wcw-toolbar" data-loan-pagination></div><div data-loan-history></div>
    <details data-loan-editor><summary>Input / Revisi Sisa Jadwal</summary>
        <form method="post" action="{{ route('capital.installments.store') }}" data-loan-form>@include('workspace.pages.v2.source-fields')
            <input type="hidden" name="bank_account_id" value="{{ $account->id }}"><input type="hidden" name="base_id"><input type="hidden" name="request_key">
            <div class="wcw-filters">
                <label>Referensi kontrak<input name="reference" required minlength="3" maxlength="100"></label>
                <label>Kreditur / lessor<input name="payee" required maxlength="150"></label>
                <label>Jenis<select name="schedule_type"><option value="installment">Cicilan bank</option><option value="leasing">Leasing</option></select></label>
                <label>Sisa jadwal per tanggal<input name="as_of" type="date" value="{{ $cutoff }}" max="{{ now('Asia/Jakarta')->toDateString() }}" required></label>
                <label>Referensi bukti jadwal<input name="evidence_reference" required minlength="3" maxlength="250" placeholder="Nomor / lokasi dokumen jadwal kreditur"></label>
                <label>Alasan perubahan<input name="reason" required minlength="3" maxlength="500"></label>
            </div>
            <p>Isi kewajiban yang masih tersisa dari bukti sumber, termasuk tunggakan. Nominal tidak dihitung otomatis dari suku bunga. Hubungkan invoice AP jika kewajiban sudah tercatat di SAP; pembayaran kemudian dipilih melalui invoice AP.</p>
            <div class="control-scroll"><table><thead><tr><th>Referensi cicilan</th><th>Jatuh tempo</th><th>Pokok {{ $currency }}</th><th>Bunga</th><th>Biaya</th><th>Dokumen AP (opsional)</th><th>Aksi</th></tr></thead><tbody data-loan-input-rows></tbody></table></div>
            <div data-loan-ap-picker hidden><label>Cari invoice AP<input type="search" data-loan-ap-search maxlength="100" placeholder="Vendor / nomor invoice"></label><button type="button" class="control-button" data-loan-ap-find>Cari</button><button type="button" class="control-button" data-loan-ap-close>Tutup pencarian AP</button><div data-loan-ap-results></div></div>
            <div class="wcw-toolbar"><button type="button" class="control-button" data-loan-add-row>+ Baris Jadwal</button><strong data-loan-total></strong></div>
            <label><input name="remaining_confirmed" type="checkbox" required> Seluruh sisa jadwal kontrak telah dimasukkan sesuai referensi sumber; ini hanya persetujuan data jadwal.</label>
            <div class="wcw-toolbar"><button class="control-button control-primary" @disabled(!$abilities['plan'])>Simpan Draft Master</button></div>
        </form>
    </details>
</section>
