@extends('layouts.dashboard-v3')
@section('title', 'Dokumen Kartu Kredit')
@section('content')
<section class="v3-page-header ops-heading">
    <span class="v3-page-symbol" aria-hidden="true"><x-ui.icon name="credit-card" :size="34"/></span>
    <div class="v3-heading-copy"><h1>Dokumen Kartu Kredit</h1></div>
    <img class="v3-skyline" src="{{ asset('images/v3-skyline.svg') }}" alt="">
</section>
@include('workspace.pages.statement-tabs', ['tabItems' => $canViewStatements ? $definition['tabs'] : [$definition['tabs'][0], $tab, 'Upload Manual']])
@include('workspace.pages.master-feedback')
    @php
        $list = ['module'=>'statements', 'tab'=>$tab, 'mode'=>'operational'];
        $revision = request()->attributes->get('faros.context')['revision'] ?? '';
        $states = \App\Http\Controllers\CreditCardDocumentController::STATUSES;
        $messages = \App\Http\Controllers\CreditCardDocumentController::ISSUES;
    @endphp
    <x-ui.card title="Tagihan Kartu Kredit" icon="statement">
        <x-slot:action>
            @if($uploadCards->isNotEmpty())
                <a class="control-button control-primary" data-premium-nav href="{{ route('workspace.show', ['module' => 'statements', 'tab' => 'Upload Manual', 'mode' => 'operational', 'document_type' => 'credit_card_statement']) }}">Upload Dokumen</a>
            @endif
        </x-slot:action>
        <form method="get" action="{{ route('workspace.show', ['module'=>'statements']) }}" class="control-form">
            <input type="hidden" name="tab" value="{{ $tab }}"><input type="hidden" name="mode" value="operational">
            <label>Cari<input type="search" name="q" maxlength="80" value="{{ $filter['q'] ?? '' }}"></label>
            <label>Bank<select name="bank_id"><option value="">Semua</option>@foreach($cards->pluck('bank')->unique('id')->sortBy('name') as $bank)<option value="{{ $bank->id }}" @selected(($filter['bank_id'] ?? null) == $bank->id)>{{ $bank->name }}</option>@endforeach</select></label>
            <label>Kartu<select name="card_id"><option value="">Semua</option>@foreach($cards as $card)<option value="{{ $card->id }}" @selected(($filter['card_id'] ?? null) == $card->id)>{{ $card->company->company_code }} · {{ $card->name }} ••••{{ $card->last_four }}</option>@endforeach</select></label>
            <label>Periode<input type="month" name="period" value="{{ $filter['period'] ?? '' }}"></label>
            <label>Status<select name="status"><option value="">Semua</option>@foreach($states as $value => $label)<option value="{{ $value }}" @selected(($filter['status'] ?? null) === $value)>{{ $label }}</option>@endforeach</select></label>
            <button type="submit" class="control-button">Terapkan</button>
        </form>
        <div class="control-scroll"><table>
            <thead><tr><th>Nama Dokumen</th><th>Bank / Kartu</th><th>Periode Tagihan</th><th>Jatuh Tempo</th><th>Total Tagihan</th><th>Status</th><th>Aksi</th></tr></thead>
            <tbody>@forelse($documents as $item)
                <tr><td>Tagihan Kartu Kredit ({{ strtoupper($item->format) }})</td><td>{{ $item->issuer_code }} · {{ $item->card?->name ?? 'Kartu' }} ••••{{ $item->last_four }}</td>
                    <td>{{ $item->period_start ?? '—' }} – {{ $item->period_end ?? '—' }}</td>
                    <td>{{ $item->due_at ?? '—' }}</td>
                    <td>{{ $item->statement_balance === null ? 'Belum terbaca' : $item->currency_code.' '.$item->statement_balance }}</td>
                    <td><span class="control-pill {{ $item->status === 'approved' ? 'yes' : '' }}">{{ $states[$item->status] }}</span></td>
                    <td><a class="control-link" data-premium-nav href="{{ route('workspace.show', $list + ['document'=>$item->id]) }}#card-detail">Lihat</a></td></tr>
            @empty<tr><td colspan="7" class="ops-empty">{{ array_filter($filter, fn ($value, $key) => $key !== 'document' && $value !== null, ARRAY_FILTER_USE_BOTH) ? 'Belum ada dokumen yang sesuai.' : 'Belum ada dokumen kartu kredit.' }}</td></tr>@endforelse</tbody>
        </table></div>
        {{ $documents->links() }}
    </x-ui.card>

    @if($selected)
        <section id="card-detail">
        <x-ui.card title="Detail Dokumen" icon="statement">
            <p>{{ $selected->issuer_code }} · {{ $selected->card?->name }} ••••{{ $selected->last_four }} · {{ $selected->currency_code }} · {{ $states[$selected->status] }}</p>
            @if($selected->status === 'queued')<a href="{{ route('workspace.show', $list + ['document'=>$selected->id]) }}#card-detail" class="control-link">Muat ulang status</a>@endif
            @if($evidenceError)
                <p class="control-feedback error" role="alert">{{ $messages['CARD_EVIDENCE_INVALID'] }}</p>
            @elseif($rows)
                <div class="control-scroll"><table>
                    <thead><tr><th>Periode</th><th>Tanggal Cetak</th><th>Jatuh Tempo</th><th>Asal</th></tr></thead>
                    <tbody><tr><td>{{ $selected->period_start ?? '—' }} – {{ $selected->period_end ?? '—' }}</td><td>{{ $selected->printed_at ?? '—' }}</td><td>{{ $selected->due_at ?? '—' }}</td><td>{{ $selected->origin === 'gmail' ? 'Gmail' : 'Upload manual' }}</td></tr></tbody>
                </table></div>
                <div class="control-scroll"><table>
                    <thead><tr><th>Saldo Sebelumnya</th><th>Pembayaran</th><th>Pembelian</th><th>Biaya / Bunga</th><th>Total Tagihan</th><th>Minimum Bayar</th></tr></thead>
                    <tbody><tr>@foreach(['previous_balance','total_payment','total_purchase','total_fees','statement_balance','minimum_payment'] as $key)<td>{{ $selected->{$key} ?? '—' }}</td>@endforeach</tr></tbody>
                </table></div>
                @if($selected->issues)
                    <ul class="control-feedback error">@foreach($selected->issues as $issue)<li>{{ $messages[$issue] ?? 'Validasi belum lengkap.' }}</li>@endforeach</ul>
                @else
                    <p class="control-feedback" role="status">Validasi dokumen dan saldo lengkap.</p>
                @endif
                @if(in_array('correct', $actions, true))
                    <form id="card-correction" method="post" action="{{ route('card-document.transition', [$selected->id, 'correct']) }}" data-pending-form>
                        @csrf<input type="hidden" name="_source_revision" value="{{ $revision }}"><input type="hidden" name="version" value="{{ $selected->version }}">
                    </form>
                @endif
                <div class="control-scroll"><table>
                    <thead><tr><th>Tanggal Transaksi</th><th>Posting</th><th>Deskripsi</th><th>Referensi</th><th>Jenis</th><th>Nominal</th></tr></thead>
                    <tbody>@forelse($rows as $row)
                        <tr><td>{{ $row['transaction_date'] ?? '—' }}</td><td>{{ $row['posting_date'] ?? '—' }}</td><td>{{ $row['description'] ?? '—' }}</td><td>{{ $row['reference'] ?? '—' }}</td>
                            <td>@if(in_array('correct', $actions, true))
                                <select form="card-correction" name="card_correction[{{ $row['source_row'] }}]" aria-label="Jenis transaksi baris {{ $row['source_row'] }}">
                                    @foreach(\App\Services\Parsing\CreditCardParser::TYPES as $type)<option @selected($row['type'] === $type)>{{ $type }}</option>@endforeach
                                </select>
                            @else{{ $row['type'] }}@endif</td><td>{{ $row['currency'] }} {{ $row['amount'] ?? '—' }}</td>
                        </tr>
                    @empty<tr><td colspan="6" class="ops-empty">Tidak ada transaksi pada dokumen.</td></tr>@endforelse</tbody>
                </table></div>
                {{ $rows->links() }}
            @endif
            <div class="control-actions">
                @if(in_array('correct', $actions, true) && $rows?->count())<button class="control-button" form="card-correction" type="submit">Simpan Koreksi Jenis</button>@endif
                @foreach(['parse'=>'Ulang Parsing','submit'=>'Ajukan Review','review'=>'Tandai Direview','return'=>'Kembalikan','approve'=>'Setujui'] as $action => $label)
                    @continue(!in_array($action, $actions, true))
                    <form method="post" action="{{ route('card-document.transition', [$selected->id, $action]) }}" data-pending-form>
                        @csrf<input type="hidden" name="_source_revision" value="{{ $revision }}"><input type="hidden" name="version" value="{{ $selected->version }}">
                        <button class="control-button {{ $action === 'approve' ? 'control-primary' : '' }}" type="submit">{{ $label }}</button>
                    </form>
                @endforeach
            </div>
        </x-ui.card>
        </section>
    @endif

    @if($fetchRuns->isNotEmpty())
        <x-ui.card title="Riwayat Gmail Kartu Kredit" icon="clock">
            <p role="status" data-ops-poll-state class="control-caption"></p>
            <div class="control-scroll"><table><thead><tr><th>Periode</th><th>Status</th><th>Dokumen Masuk</th><th>Lampiran Dilewati</th></tr></thead><tbody>
                @foreach($fetchRuns as $run)
                    <tr @if(in_array($run->status,['queued','running'],true)) data-ops-job="{{ route('gmail.status',$run->id) }}" @endif>
                        <td>{{ $run->period_start }} – {{ $run->period_end }}</td>
                        <td><span data-ops-status>{{ \App\Support\OperationMessage::status($run->status) }}</span><small data-ops-progress>{{ $run->processed_count }} pesan diperiksa</small><small data-ops-error>{{ $run->error_code ? \App\Support\OperationMessage::forCode($run->error_code) : '' }}</small></td>
                        <td>{{ $run->imported_count }}</td><td>{{ $run->skipped_count }} @if($run->skipped_count)<small>Periksa lampiran di Gmail dan pilih kartu secara manual bila identitasnya ambigu.</small>@endif</td>
                    </tr>
                @endforeach
            </tbody></table></div>
        </x-ui.card>
    @endif
    @if($mailboxes->isNotEmpty())
        <x-ui.card title="Email Inbox Kartu Kredit" icon="mail">
            @foreach($mailboxes as $mailbox)
                <details class="ops-details">
                    <summary>{{ $cards->firstWhere('id', $mailbox->credit_card_account_id)?->name ?? 'Mailbox rekening koran' }} · {{ $mailbox->is_active ? 'Terhubung' : 'Belum terhubung' }}</summary>
                    @if($emailAdmin)
                        <form method="post" class="control-form" action="{{ route('card-document.mailbox', $mailbox->id) }}" data-pending-form>
                            @csrf<input type="hidden" name="_source_revision" value="{{ $revision }}"><input type="hidden" name="version" value="{{ $mailbox->version }}">
                            <label>Tujuan lampiran<select name="card_id"><option value="">Rekening koran</option>@foreach($cards->where('company_id', $mailbox->company_id)->where('is_active', true) as $card)<option value="{{ $card->id }}" @selected($mailbox->credit_card_account_id === $card->id)>{{ $card->name }} ••••{{ $card->last_four }}</option>@endforeach</select></label>
                            <button class="control-button" type="submit">Simpan Tujuan</button>
                        </form>
                    @endif
                    @if($mailbox->credit_card_account_id && in_array($mailbox->company_id, $uploadIds, true))
                        <div class="control-actions">
                            @include('workspace.pages.gmail-sync-actions')
                        </div>
                        <form method="post" class="control-form" action="{{ route('gmail.fetch', $mailbox->id) }}" data-pending-form>
                            @csrf<input type="hidden" name="_source_revision" value="{{ $revision }}"><input type="hidden" name="request_key" value="{{ (string) \Illuminate\Support\Str::uuid() }}">
                            <label>Dari<input name="period_start" type="date" required max="{{ now()->toDateString() }}"></label>
                            <label>Sampai<input name="period_end" type="date" required max="{{ now()->toDateString() }}"></label>
                            <button class="control-button" type="submit" @disabled(!$mailbox->is_active)>Ambil Lampiran</button>
                        </form>
                    @endif
                </details>
            @endforeach
        </x-ui.card>
    @endif
@endsection
