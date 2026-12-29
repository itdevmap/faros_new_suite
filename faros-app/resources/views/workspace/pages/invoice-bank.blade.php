@extends('layouts.dashboard-v3')
@section('title', 'Rekonsiliasi AR/AP - Bank')
@section('content')
@php
    $labels = \App\Services\Reconciliation\InvoiceBankRelationGraph::STATUSES;
    $counts = $invoiceBank['counts'] ?? array_fill_keys(array_keys($labels), 0);
    $money = fn ($value, $currency) => app(\App\Support\OperationalDashboard::class)->money($value, $currency);
    $loading = $invoiceBankDeferred ?? false;
    $number = fn ($row) => $row['number'] ?? (str_starts_with($row['key'], 'JE:') ? 'Rujukan '.$row['key'] : 'DocEntry '.$row['key']);
@endphp
<div data-invoice-bank data-invoice-bank-revision="{{ request()->attributes->get('faros.context')['revision'] ?? '' }}"
    @if($loading) data-invoice-bank-deferred data-invoice-bank-url="{{ $invoiceBankLoadUrl }}" aria-busy="true" @endif>
    <section class="v3-page-header"><div class="v3-heading-copy"><h1>Rekonsiliasi AR/AP - Bank</h1>
        <x-ui.workspace-heading-info><p>Menelusuri invoice ke pasangan mutasi Bank dan JE/GL yang sudah tercatat. Periode mengikuti tanggal mutasi bank; tanggal invoice boleh di luar periode.</p></x-ui.workspace-heading-info></div>
        <button type="button" class="control-button" data-refresh-preview>Muat ulang</button>
    </section>
    @if($loading)
        <p class="control-feedback" role="status"><span data-invoice-bank-message>Memuat hubungan invoice dan mutasi bank...</span> <button type="button" class="control-button" data-invoice-bank-retry hidden>Coba lagi</button></p>
        <noscript><p><a href="{{ $invoiceBankLoadUrl }}">Tampilkan hasil pemeriksaan</a></p></noscript>
    @endif
    @if($errors->any())<div class="control-feedback error" role="alert" data-page-notice>@foreach($errors->all() as $message)<p>{{ $message }}</p>@endforeach</div>@endif
    @if(session('status'))<p class="control-feedback" role="status" data-page-notice>{{ session('status') }}</p>@endif
    <div class="invoice-bank-kpis">
        <x-ui.kpi-card title="Invoice & Rujukan" :value="$loading ? 'Memuat...' : array_sum($counts) - $counts['CANCELED']" note="Dokumen yang tidak dibatalkan." badge="FAROS"/>
        <x-ui.kpi-card title="Ada Pasangan Bank" :value="$loading ? 'Memuat...' : $counts['HAS_BANK']" note="Relasi dokumen dan pasangan bank tercatat." badge="Terhubung"/>
        <x-ui.kpi-card title="Belum Ada di Periode Ini" :value="$loading ? 'Memuat...' : $counts['NO_BANK'] + $counts['OUTSIDE']" note="Termasuk pasangan pada periode lain." tone="amber" badge="Periksa periode"/>
        <x-ui.kpi-card title="Perlu Bukti / Pemeriksaan" :value="$loading ? 'Memuat...' : $counts['CHECK'] + $counts['UNVERIFIED']" note="Referensi atau bukti belum lengkap." tone="amber" badge="Periksa"/>
    </div>
    <x-ui.card title="Invoice dan Pasangan Mutasi" icon="sync">
        <form method="get" action="{{ route('workspace.show', ['module' => 'ar-ap-bank']) }}" class="invoice-bank-filters" data-invoice-bank-filter>
            @foreach(\Illuminate\Support\Arr::only($f, ['company_id', 'environment', 'period_start', 'period_end', 'currency']) as $field => $value)
                @if($value !== null)<input type="hidden" name="{{ $field }}" value="{{ $value }}">@endif
            @endforeach
            <label>Sumber<select name="source_id" @disabled($sources->isEmpty())>@foreach($sources as $option)<option value="{{ $option->id }}" @selected($source?->id === $option->id)>{{ $option->company_db }}</option>@endforeach</select></label>
            <label>Jenis invoice<select name="document_module">@foreach(['all' => 'AR dan AP', 'ar' => 'Invoice AR', 'ap' => 'Invoice AP'] as $value => $label)<option value="{{ $value }}" @selected($f['document_module'] === $value)>{{ $label }}</option>@endforeach</select></label>
            <label>Keterkaitan bank<select name="bank_status"><option value="ALL" @selected($f['bank_status'] === 'ALL')>Semua, tanpa pembatalan</option>@foreach($labels as $value => $label)<option value="{{ $value }}" @selected($f['bank_status'] === $value)>{{ $label }}</option>@endforeach</select></label>
            <label>No. invoice / JE<input type="search" name="q" maxlength="64" value="{{ $f['q'] ?? '' }}" placeholder="Nomor dokumen atau JE"></label>
            <button type="submit" class="control-button control-primary">Tampilkan</button>
        </form>
        <p class="control-caption">Periode di header menyaring <strong>tanggal mutasi bank</strong>. Invoice dari tanggal mana pun tetap dapat muncul. Hubungan dokumen ini tidak mengubah status pelunasan AR/AP.</p>
        @if($invoiceBank['publications'] ?? [])<p class="control-caption">Bukti SAP: @foreach($invoiceBank['publications'] as $publication){{ $publication['module'] }} s.d. {{ $publication['date'] }}{{ !$loop->last ? ' · ' : '' }}@endforeach.</p>@endif
        @foreach($invoiceBank['issues'] ?? [] as $issue)<p class="control-feedback" role="status">{{ $issue }}</p>@endforeach
        <div class="control-scroll invoice-bank-table-scroll" role="region" aria-label="Invoice dan mutasi bank" tabindex="0">
            <table class="invoice-bank-table"><thead><tr><th scope="col">Invoice / Rujukan</th><th scope="col">Tanggal Invoice</th><th scope="col">Customer / Supplier</th><th scope="col">Nilai Invoice</th><th scope="col">Keterkaitan Bank</th><th scope="col">Mutasi di Periode Ini</th></tr></thead>
                <tbody>@forelse($invoiceBank['rows'] ?? [] as $row)
                    @php($dialogId = 'invoice-bank-'.substr(hash('sha256', $row['module'].':'.$row['key']), 0, 16))
                    <tr><th scope="row"><button type="button" class="control-link" data-control-dialog="{{ $dialogId }}">{{ strtoupper($row['module']) }} {{ $number($row) }}</button>
                        @if(!$row['detail_available'])<small>Detail invoice belum tersedia</small>@endif
                        @if($row['reference_number'] !== null)<small>Referensi JE: {{ $row['reference_number'] }}</small>@endif</th>
                        <td>{{ $row['date'] ?? 'Belum tersedia' }}</td><td>{{ $row['partner'] }}</td>
                        <td><span class="faros-amount">{{ $money($row['total'], $row['currency']) }}</span>@if($row['total_basis'] === 'SAP_NET_DOCUMENT_TOTAL')<small>Nilai neto dokumen SAP</small>@endif</td>
                        <td><span @class(['control-pill', 'yes' => $row['status'] === 'HAS_BANK'])>{{ $labels[$row['status']] }}</span></td>
                        <td>{{ count(array_unique(array_column($row['links'], 'bank_id'))) }} mutasi
                            @if($row['links'])<small>JE {{ implode(', ', array_unique(array_column($row['links'], 'journal'))) }}</small>@elseif($row['outside'])<small>{{ count($row['outside']) }} pasangan di luar periode</small>@endif</td></tr>
                @empty<tr><td colspan="6" class="ops-empty">{{ $loading ? 'Menyiapkan hubungan dari pasangan Bank - JE/GL yang sudah tersedia...' : ($source ? 'Tidak ada invoice atau referensi yang memenuhi filter. Periksa cakupan sumber dan status keterkaitan.' : 'Belum ada sumber yang dapat diakses untuk pemeriksaan ini.') }}</td></tr>@endforelse</tbody>
            </table>
        </div>
        @if($invoiceBank)
            @php($invoiceRows = $invoiceBank['rows'])
            <nav class="invoice-bank-pagination control-actions" aria-label="Halaman invoice dan bank">
                <span class="control-caption">{{ $invoiceRows->firstItem() ?? 0 }}–{{ $invoiceRows->lastItem() ?? 0 }} dari {{ $invoiceRows->total() }} · Halaman {{ $invoiceRows->currentPage() }} / {{ $invoiceRows->lastPage() }}</span>
                @if($invoiceRows->previousPageUrl())<a class="control-button" data-premium-nav href="{{ $invoiceRows->previousPageUrl() }}">Sebelumnya</a>@endif
                @if($invoiceRows->nextPageUrl())<a class="control-button" data-premium-nav href="{{ $invoiceRows->nextPageUrl() }}">Berikutnya</a>@endif
            </nav>
        @endif
    </x-ui.card>
    @foreach($invoiceBank['rows'] ?? [] as $row)
        @php($dialogId = 'invoice-bank-'.substr(hash('sha256', $row['module'].':'.$row['key']), 0, 16))
        <dialog id="{{ $dialogId }}" class="control-dialog invoice-bank-dialog" aria-labelledby="{{ $dialogId }}-title">
            <header><h2 id="{{ $dialogId }}-title">Invoice {{ strtoupper($row['module']) }} {{ $number($row) }}</h2><button type="button" class="control-button" data-control-close>Tutup</button></header>
            <div class="invoice-bank-dialog-body">
                <dl class="invoice-bank-facts"><div><dt>Status keterkaitan</dt><dd>{{ $labels[$row['status']] }}</dd></div><div><dt>DocEntry</dt><dd>{{ str_starts_with($row['key'], 'JE:') ? 'Belum tersedia' : $row['key'] }}</dd></div>
                    <div><dt>DocNum</dt><dd>{{ $row['number'] ?? 'Belum tercatat pada bukti yang tersedia' }}</dd></div><div><dt>Tanggal invoice</dt><dd>{{ $row['date'] ?? 'Belum tersedia' }}</dd></div><div><dt>Nilai invoice</dt><dd>{{ $money($row['total'], $row['currency']) }}</dd></div><div><dt>Status SAP pada bukti</dt><dd>{{ $row['sap_status'] }} · {{ $row['source_date'] }}</dd></div></dl>
                @if(!$row['detail_available'])<p class="control-feedback">Identitas diambil dari referensi JE atau pembayaran. Detail invoice belum tersedia di database; nilai dan tanggal tidak diisi perkiraan.</p>@endif
                @foreach(['links' => 'Pasangan Bank pada Periode Ini', 'outside' => 'Pasangan di Luar Periode', 'suspected' => 'Referensi yang Perlu Diperiksa'] as $field => $title)
                    @if($row[$field])<h3>{{ $title }}</h3><div class="control-scroll"><table class="invoice-bank-table"><thead><tr><th>Relasi Dokumen</th><th>JE / Baris GL</th><th>Mutasi Bank</th><th>Nominal</th></tr></thead><tbody>
                        @foreach($row[$field] as $pair)<tr><td>{{ $pair['via'] }}<small>{{ $pair['basis'] }}</small></td><td>JE {{ $pair['journal'] }}<small>Baris {{ $pair['gl_key'] }}</small></td><td><a class="control-link" data-premium-nav href="{{ route('workspace.show', ['module' => 'bank', 'tab' => 'Matching', 'account_id' => $pair['account_id'], 'bank_transaction_id' => $pair['bank_id'], 'period_start' => $pair['date'], 'period_end' => $pair['date'], 'source_id' => $f['source_id']]) }}">{{ $pair['account'] }} · {{ $pair['date'] }}</a><small>{{ $pair['description'] }}</small></td><td><span class="faros-amount">{{ $money($pair['signed'], $pair['currency']) }}</span><small>Bagian pasangan: {{ $money($pair['amount'], $pair['currency']) }}</small></td></tr>@endforeach
                    </tbody></table></div>@endif
                @endforeach
                @if(!$row['links'] && !$row['outside'] && !$row['suspected'])<p>Belum ada pasangan bank pada bukti yang tersedia untuk invoice ini.</p>@endif
                @if($row['references'])<h3>Referensi Dokumen SAP</h3><ul class="invoice-bank-references">@foreach($row['references'] as $reference)<li><strong>{{ $reference['label'] }}</strong><span>{{ $reference['basis'] }}</span>@if(!$reference['available'])<small>Detail referensi belum tersedia</small>@endif</li>@endforeach</ul>@endif
                <p class="control-caption">Satu pembayaran dapat terkait beberapa invoice. Nominal mutasi tidak dijumlahkan ulang sebagai nilai pelunasan setiap invoice.</p>
            </div>
        </dialog>
    @endforeach
</div>
@endsection
