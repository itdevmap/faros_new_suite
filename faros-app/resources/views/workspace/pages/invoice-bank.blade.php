@extends('layouts.dashboard-v3')
@section('title', 'Rekonsiliasi AR/AP - Bank')
@section('content')
@php
    $labels = \App\Services\Reconciliation\InvoiceBankRelationGraph::STATUSES;
    $counts = $invoiceBank['counts'] ?? array_fill_keys(array_keys($labels), 0);
    $resolutionLabels = \App\Services\Reconciliation\InvoiceBankResolution::LABELS;
    $resolutionCounts = $invoiceBank['resolutions'] ?? array_fill_keys(array_keys($resolutionLabels), 0);
    $money = fn ($value, $currency) => app(\App\Support\OperationalDashboard::class)->money($value, $currency);
    $loading = $invoiceBankDeferred ?? false;
    $number = fn ($row) => $row['number'] ?? (str_starts_with($row['key'], 'JE:') ? 'Rujukan '.$row['key'] : 'DocEntry '.$row['key']);
@endphp
<div data-invoice-bank data-invoice-bank-revision="{{ request()->attributes->get('faros.context')['revision'] ?? '' }}"
    data-invoice-bank-url="{{ $invoiceBankLoadUrl }}"
    @if($loading) data-invoice-bank-deferred aria-busy="true" @endif>
    <section class="v3-page-header"><div class="v3-heading-copy"><h1>Rekonsiliasi AR/AP - Bank</h1>
        <x-ui.workspace-heading-info><p>Menelusuri invoice ke pasangan mutasi Bank dan JE/GL yang sudah tercatat. Periode mengikuti tanggal mutasi bank; tanggal invoice boleh di luar periode.</p></x-ui.workspace-heading-info></div>
        <button type="button" class="control-button" data-refresh-preview>Muat ulang</button>
    </section>
    @include('workspace.pages.invoice-bank-tabs', ['periodFilters' => $f])
    @if($loading)
        <p class="control-feedback" role="status"><span data-invoice-bank-message>Memuat hubungan invoice dan mutasi bank...</span> <button type="button" class="control-button" data-invoice-bank-retry hidden>Coba lagi</button></p>
        <noscript><p><a href="{{ $invoiceBankLoadUrl }}">Tampilkan hasil pemeriksaan</a></p></noscript>
    @endif
    <p class="control-feedback error" role="alert" data-invoice-bank-navigation-error hidden>Hasil belum dapat diperbarui. Data sebelumnya tetap ditampilkan; coba kembali.</p>
    @if($errors->any())<div class="control-feedback error" role="alert" data-page-notice>@foreach($errors->all() as $message)<p>{{ $message }}</p>@endforeach</div>@endif
    @if(session('status'))<p class="control-feedback" role="status" data-page-notice>{{ session('status') }}</p>@endif
    <div class="invoice-bank-kpis">
        <x-ui.kpi-card title="Invoice & Rujukan" :value="$loading ? 'Memuat...' : array_sum($counts) - $counts['CANCELED']" note="Dokumen yang tidak dibatalkan." badge="FAROS"/>
        <x-ui.kpi-card title="Selesai" :value="$loading ? 'Memuat...' : $resolutionCounts['SOLVED']" note="Closed, saldo nol, relasi bank lengkap." badge="Terverifikasi"/>
        <x-ui.kpi-card title="Masih Outstanding" :value="$loading ? 'Memuat...' : $resolutionCounts['OPEN_BALANCE']" note="Invoice masih memiliki sisa saldo SAP." tone="amber" badge="Tindak lanjut"/>
        <x-ui.kpi-card title="Perlu Pemeriksaan" :value="$loading ? 'Memuat...' : array_sum($resolutionCounts) - $resolutionCounts['SOLVED'] - $resolutionCounts['OPEN_BALANCE'] - $resolutionCounts['CANCELED']" note="Saldo, status atau bukti perlu dilengkapi." tone="amber" badge="Periksa"/>
    </div>
    <x-ui.card title="Invoice dan Pasangan Mutasi" icon="sync">
        <form method="get" action="{{ route('workspace.show', ['module' => 'ar-ap-bank']) }}" class="invoice-bank-filters" data-invoice-bank-filter>
            @foreach(\Illuminate\Support\Arr::only($f, ['company_id', 'environment', 'period_start', 'period_end', 'currency']) as $field => $value)
                @if($value !== null)<input type="hidden" name="{{ $field }}" value="{{ $value }}">@endif
            @endforeach
            <label>Sumber<select name="source_id" @disabled($sources->isEmpty())>@foreach($sources as $option)<option value="{{ $option->id }}" @selected($source?->id === $option->id)>{{ $option->company_db }}</option>@endforeach</select></label>
            <label>Jenis invoice<select name="document_module">@foreach(['all' => 'AR dan AP', 'ar' => 'Invoice AR', 'ap' => 'Invoice AP'] as $value => $label)<option value="{{ $value }}" @selected($f['document_module'] === $value)>{{ $label }}</option>@endforeach</select></label>
            <label>Hasil pemeriksaan<select name="resolution"><option value="ALL">Semua hasil</option>@foreach($resolutionLabels as $value => $label)<option value="{{ $value }}" @selected(($f['resolution'] ?? 'ALL') === $value)>{{ $label }}</option>@endforeach</select></label>
            <label>Keterkaitan bank<select name="bank_status"><option value="ALL" @selected($f['bank_status'] === 'ALL')>Semua, termasuk di luar periode (tanpa pembatalan)</option>@foreach($labels as $value => $label)<option value="{{ $value }}" @selected($f['bank_status'] === $value)>{{ $value === 'HAS_BANK' ? 'Ada pasangan bank pada periode' : $label }}</option>@endforeach</select></label>
            <label>Invoice / JE / Mitra<input type="search" name="q" maxlength="64" value="{{ $f['q'] ?? '' }}" placeholder="Cari nomor atau nama"></label>
            <button type="submit" class="control-button control-primary">Tampilkan</button>
        </form>
        <p class="control-caption">Periode mengikuti <strong>tanggal mutasi bank</strong>. Outstanding adalah sisa saldo pada snapshot SAP; pembayaran yang sudah tercatat tidak dikurangi dua kali.</p>
        @if($invoiceBank['publications'] ?? [])<p class="control-caption">Bukti SAP: @foreach($invoiceBank['publications'] as $publication){{ $publication['module'] }} s.d. {{ $publication['date'] }}{{ !$loop->last ? ' · ' : '' }}@endforeach.</p>@endif
        @foreach($invoiceBank['issues'] ?? [] as $issue)<p class="control-feedback" role="status">{{ $issue }}</p>@endforeach
        <div class="control-scroll invoice-bank-table-scroll" role="region" aria-label="Invoice dan mutasi bank" tabindex="0">
            <table class="invoice-bank-table"><thead><tr><th scope="col">Invoice / Rujukan</th><th scope="col">Customer / Supplier</th><th scope="col" class="invoice-bank-numeric">Nilai Invoice</th><th scope="col" class="invoice-bank-numeric">Outstanding SAP</th><th scope="col">Status SAP</th><th scope="col">Hasil Pemeriksaan</th><th scope="col">Relasi Bank</th></tr></thead>
                <tbody>@forelse($invoiceBank['rows'] ?? [] as $row)
                    @php($dialogId = 'invoice-bank-'.substr(hash('sha256', $row['module'].':'.$row['key']), 0, 16))
                    <tr><th scope="row"><button type="button" class="control-link" data-control-dialog="{{ $dialogId }}">{{ strtoupper($row['module']) }} {{ $number($row) }}</button>
                        <small>Tgl invoice: {{ $row['date'] ?? 'Belum tersedia' }}</small>
                        @if(!$row['detail_available'])<small>Detail invoice belum tersedia</small>@endif
                        @if($row['reference_number'] !== null)<small>Referensi JE: {{ $row['reference_number'] }}</small>@endif</th>
                        <td>{{ $row['partner'] }}</td>
                        <td class="invoice-bank-numeric"><span class="faros-amount">{{ $money($row['total'], $row['currency']) }}</span>@if($row['total_basis'] === 'SAP_NET_DOCUMENT_TOTAL')<small>Neto SAP</small>@endif</td>
                        <td class="invoice-bank-numeric"><strong class="faros-amount">{{ $money($row['resolution']['outstanding'], $row['currency']) }}</strong></td>
                        <td>{{ ['OPEN' => 'Open', 'CLOSED' => 'Closed', 'UNKNOWN' => 'Belum tersedia'][$row['sap_status']] ?? $row['sap_status'] }}</td>
                        <td><span @class(['invoice-bank-status', 'is-solved' => $row['resolution']['state'] === 'SOLVED', 'needs-action' => !in_array($row['resolution']['state'], ['SOLVED', 'CANCELED'])])>{{ $resolutionLabels[$row['resolution']['state']] }}</span><small>{{ $labels[$row['status']] }}</small></td>
                        <td>{{ count(array_unique(array_column($row['links'], 'bank_id'))) }} mutasi
                            @if($row['links'])<small>JE {{ implode(', ', array_unique(array_column($row['links'], 'journal'))) }}</small>@elseif($row['outside'])<small>{{ count($row['outside']) }} pasangan di luar periode</small>@endif</td></tr>
                @empty<tr><td colspan="7" class="ops-empty">{{ $loading ? 'Menyiapkan hubungan dari pasangan Bank - JE/GL yang sudah tersedia...' : ($source ? 'Tidak ada invoice atau referensi yang memenuhi filter. Periksa cakupan sumber dan status keterkaitan.' : 'Belum ada sumber yang dapat diakses untuk pemeriksaan ini.') }}</td></tr>@endforelse</tbody>
            </table>
        </div>
        @if($invoiceBank)
            @php($invoiceRows = $invoiceBank['rows'])
            <nav class="invoice-bank-pagination control-actions" aria-label="Halaman invoice dan bank">
                <span class="control-caption">{{ $invoiceRows->firstItem() ?? 0 }}–{{ $invoiceRows->lastItem() ?? 0 }} dari {{ $invoiceRows->total() }} · Halaman {{ $invoiceRows->currentPage() }} / {{ $invoiceRows->lastPage() }}</span>
                @if($invoiceBank['prepared_at'] ?? null)<span class="control-caption">Diperiksa {{ $invoiceBank['prepared_at'] }} WIB</span>@endif
                @if($invoiceRows->previousPageUrl())<a class="control-button" data-invoice-bank-nav href="{{ $invoiceRows->previousPageUrl() }}">Sebelumnya</a>@endif
                @if($invoiceRows->nextPageUrl())<a class="control-button" data-invoice-bank-nav href="{{ $invoiceRows->nextPageUrl() }}">Berikutnya</a>@endif
            </nav>
        @endif
    </x-ui.card>
    @foreach($invoiceBank['rows'] ?? [] as $row)
        @php($dialogId = 'invoice-bank-'.substr(hash('sha256', $row['module'].':'.$row['key']), 0, 16))
        <dialog id="{{ $dialogId }}" class="control-dialog invoice-bank-dialog" aria-labelledby="{{ $dialogId }}-title">
            <header><h2 id="{{ $dialogId }}-title">Invoice {{ strtoupper($row['module']) }} {{ $number($row) }}</h2><button type="button" class="control-button" data-control-close>Tutup</button></header>
            <div class="invoice-bank-dialog-body">
                <section @class(['invoice-bank-resolution', 'is-solved' => $row['resolution']['state'] === 'SOLVED'])>
                    <h3>{{ $resolutionLabels[$row['resolution']['state']] }}</h3><p>{{ $row['resolution']['explanation'] }}</p>
                    <strong>Tindak lanjut</strong><p>{{ $row['resolution']['next_action'] }}</p>
                    @foreach($row['resolution']['reasons'] as $reason)<p class="control-caption">{{ $reason }}</p>@endforeach
                    <div class="control-actions invoice-bank-follow-up">
                        @if($row['detail_available'] && ctype_digit($row['key']))<a class="control-button" data-premium-nav href="{{ route('workspace.show', ['module' => $row['module'], 'source_id' => $f['source_id'], 'document_key' => $row['key'], 'currency' => $row['currency'], 'balance_basis' => 'snapshot', 'date_from' => $row['date'], 'date_to' => $row['date']]) }}">Buka invoice {{ strtoupper($row['module']) }}</a>@endif
                        <a class="control-button" data-premium-nav href="{{ route('workspace.show', ['module' => 'bank', 'tab' => 'Matching', 'source_id' => $f['source_id'], 'period_start' => $f['period_start'], 'period_end' => $f['period_end']]) }}">Buka Matching Bank</a>
                    </div>
                </section>
                <dl class="invoice-bank-facts"><div><dt>Status keterkaitan</dt><dd>{{ $labels[$row['status']] }}</dd></div><div><dt>DocEntry</dt><dd>{{ str_starts_with($row['key'], 'JE:') ? 'Belum tersedia' : $row['key'] }}</dd></div>
                    <div><dt>DocNum</dt><dd>{{ $row['number'] ?? 'Belum tercatat pada bukti yang tersedia' }}</dd></div><div><dt>Tanggal invoice</dt><dd>{{ $row['date'] ?? 'Belum tersedia' }}</dd></div><div><dt>Nilai invoice</dt><dd>{{ $money($row['total'], $row['currency']) }}</dd></div><div><dt>Status SAP pada bukti</dt><dd>{{ $row['sap_status'] }} · {{ $row['source_date'] }}</dd></div></dl>
                <dl class="invoice-bank-facts invoice-bank-amounts"><div><dt>Outstanding SAP</dt><dd class="faros-amount">{{ $money($row['resolution']['outstanding'], $row['currency']) }}</dd></div><div><dt>Terbayar menurut SAP</dt><dd class="faros-amount">{{ $money($row['resolution']['paid'], $row['currency']) }}</dd></div><div><dt>Aplikasi invoice pada pembayaran terkait</dt><dd class="faros-amount">{{ $money($row['resolution']['bank_applied'], $row['currency']) }}</dd></div></dl>
                @if(!$row['detail_available'])<p class="control-feedback">Identitas diambil dari referensi JE atau pembayaran. Detail invoice belum tersedia di database; nilai dan tanggal tidak diisi perkiraan.</p>@endif
                @foreach(['links' => 'Pasangan Bank pada Periode Ini', 'outside' => 'Pasangan di Luar Periode', 'suspected' => 'Referensi yang Perlu Diperiksa'] as $field => $title)
                    @if($row[$field])<h3>{{ $title }}</h3><div class="control-scroll"><table class="invoice-bank-table"><thead><tr><th>Relasi Dokumen</th><th>JE / Baris GL</th><th>Mutasi Bank</th><th>Nominal</th></tr></thead><tbody>
                        @foreach($row[$field] as $pair)<tr><td>{{ $pair['via'] }}<small>{{ $pair['basis'] }}</small></td><td>JE {{ $pair['journal'] }}<small>Baris {{ $pair['gl_key'] }}</small></td><td><a class="control-link" data-premium-nav href="{{ route('workspace.show', ['module' => 'bank', 'tab' => 'Matching', 'account_id' => $pair['account_id'], 'bank_transaction_id' => $pair['bank_id'], 'period_start' => $pair['date'], 'period_end' => $pair['date'], 'source_id' => $f['source_id']]) }}">{{ $pair['account'] }} · {{ $pair['date'] }}</a><small>{{ $pair['description'] }}</small></td><td><span class="faros-amount">{{ $money($pair['signed'], $pair['currency']) }}</span><small>Alokasi Bank–GL: {{ $money($pair['amount'], $pair['currency']) }}</small>@if(isset($pair['document_amount']))<small>Aplikasi SAP ke invoice ini: {{ $money($pair['document_amount'], $pair['currency']) }}</small>@endif<small>Sisa alokasi GL: {{ $money($pair['gl_remaining'] ?? null, $pair['currency']) }}</small></td></tr>@endforeach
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
