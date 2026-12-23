<link rel="stylesheet" href="{{ asset('css/bank-multiple-allocation.css') }}?v={{ filemtime(public_path('css/bank-multiple-allocation.css')) }}">
@php($bankLabel = $selected->transaction_date.' · '.(\Illuminate\Support\Str::limit($selected->reference ?: '#'.substr($selected->id, 0, 8), 24)))
<section class="wb-box wb-allocation ma-allocation" aria-label="Alokasi Manual" data-multiple-allocation>
<form method="post" action="{{ route('bank.create') }}" data-pending-form data-bank-document-allocation data-catalog-url="{{ route('bank.allocation.documents') }}" data-search-url="{{ route('bank.allocation.documents.search') }}" data-mutations-url="{{ route('bank.allocation.mutations') }}" data-account="{{ $account->id }}" data-snapshot="{{ $snapshot->id }}" data-bank="{{ $selected->id }}" data-bank-label="{{ $bankLabel }}" data-bank-signed="{{ \App\Support\Decimal::sub($selected->credit_amount,$selected->debit_amount) }}" data-cutoff="{{ $cutoff }}" data-currency="{{ $account->currency_code }}" data-bank-remaining="{{ $available }}" data-source-revision="{{ request()->attributes->get('faros.context')['revision']??'' }}">
    @include('workspace.pages.v2.source-fields')
    <input type="hidden" name="kind" value="matching">
    <input type="hidden" name="bank_account_id" value="{{ $account->id }}">
    <input type="hidden" name="sap_snapshot_id" value="{{ $snapshot->id }}">
    <input type="hidden" name="cutoff" value="{{ $cutoff }}">
    <input type="hidden" name="request_key" value="{{ \Illuminate\Support\Str::uuid() }}">
    <div data-ma-inputs></div>
    <div class="ma-bank-target">
        <strong data-ma-bank-label>{{ $bankLabel }}</strong>
        <div class="ma-allocation-buttons">
            <button type="button" class="control-button" data-ma-choose-bank disabled>Pilih Mutasi</button>
            <button type="button" class="control-button" data-ma-add disabled>+ Tambah Alokasi</button>
        </div>
    </div>
    <div class="ma-feedback" data-ma-error role="alert" hidden></div>
    <div class="ma-scroll" tabindex="0" role="region" aria-label="Daftar alokasi">
        <table class="ma-table ma-selected-allocations" data-table-single-line>
            <thead><tr><th>Mutasi</th><th>Dokumen SAP</th><th>Alokasi ({{ $account->currency_code }})</th><th><span class="sr-only">Hapus</span></th></tr></thead>
            <tbody data-ma-rows></tbody>
        </table>
    </div>
    <div class="ma-allocation-footer">
        <div aria-live="polite"><strong>Sisa</strong><span class="faros-amount" data-ma-remaining></span></div>
        <button type="submit" class="control-button control-primary" data-ma-save disabled data-pending-label="Menyimpan…">Simpan Alokasi</button>
    </div>
    <p class="ma-allocation-note" data-ma-note role="status" hidden></p>
</form>
<dialog class="ma-dialog" data-ma-bank-picker aria-labelledby="ma-bank-title">
    <header><h3 id="ma-bank-title">Pilih Mutasi Bank</h3><button type="button" class="control-button" data-ma-bank-close>Tutup</button></header>
    <div class="ma-filters"><label>Cari mutasi<input data-ma-bank-query maxlength="64" placeholder="Referensi lengkap, tanggal, atau ID"></label><button type="button" class="control-button" data-ma-bank-search>Cari</button></div>
    <div class="ma-bank-list" data-ma-bank-rows aria-live="polite"></div>
    <footer><button type="button" class="control-button" data-ma-bank-prev>Sebelumnya</button><span data-ma-bank-page></span><button type="button" class="control-button" data-ma-bank-next>Berikutnya</button></footer>
</dialog>
<dialog class="ma-dialog" data-ma-picker aria-labelledby="ma-picker-title"><header><h3 id="ma-picker-title">Pilih Dokumen SAP</h3><button type="button" class="control-button" data-ma-close aria-label="Tutup pemilih dokumen">Tutup</button></header><div class="ma-filters"><label>Cari dokumen / partner<input data-ma-query maxlength="100" placeholder="Nomor dokumen atau kode partner"></label><label>Tipe<select data-ma-type><option value="">Semua tipe</option>@foreach(['AR','AP','IP','OP','JE','CM-AR','CM-AP'] as $type)<option value="{{ $type }}">{{ $type }}</option>@endforeach</select></label><button type="button" class="control-button" data-ma-search>Cari</button></div><div class="ma-feedback" data-ma-picker-error role="alert" hidden></div><p data-ma-loading role="status" hidden>Memuat dokumen SAP…</p><div class="ma-scroll"><table class="ma-table"><thead><tr><th>Pilih</th><th>Dokumen SAP</th><th>Tipe / Partner</th><th>Nominal</th><th>Ketersediaan</th></tr></thead><tbody data-ma-picker-rows></tbody></table></div><footer><button type="button" class="control-button" data-ma-prev>Sebelumnya</button><span data-ma-page role="status"></span><button type="button" class="control-button" data-ma-next>Berikutnya</button><button type="button" class="control-button control-primary" data-ma-close>Gunakan Pilihan</button></footer></dialog>
<dialog class="ma-dialog ma-document-detail" data-ma-detail aria-labelledby="ma-detail-title"><header><h3 id="ma-detail-title">Bukti Dokumen SAP</h3><button type="button" class="control-button" data-ma-detail-close aria-label="Tutup detail dokumen">Tutup</button></header><dl data-ma-facts></dl></dialog>
</section>
