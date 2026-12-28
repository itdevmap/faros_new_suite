@php
    $trace = $ga['trace'];
    $flowLabels = ['in' => 'Masuk', 'out' => 'Keluar'];
    $statusLabels = \App\Services\Reconciliation\BankGlTrace::STATUS_LABELS;
    $traceFilters = array_filter(['gl_trace_flow' => $trace['flow'], 'gl_trace_status' => $trace['status'], 'gl_trace_search' => $trace['search']], fn ($value) => $value !== null && $value !== '');
    $traceDate = fn ($date) => \Carbon\CarbonImmutable::parse($date)->locale('id')->translatedFormat('d M Y');
    $localAmount = app(\App\Support\OperationalDashboard::class)->amount(...);
    $traceAccountCodes = [$account->gl_account];
    foreach ($trace['journals'] as $traceJournal) {
        array_push($traceAccountCodes, ...array_column($traceJournal['lines'] ?? [], 'account'));
    }
    $traceAccountNames = app(\App\Support\GlAccountLabel::class)->names(auth()->user(), $traceAccountCodes, $account->sap_data_source_id, $snapshot?->id);
    $traceAccountLabel = fn ($code) => filled($code) ? $code.' · '.($traceAccountNames[$code] ?? 'Nama akun belum tersedia') : '—';
    $canExportTrace = app(\App\Services\AccessControl::class)->allows(auth()->user(), 'reports.export', $account->company_id);
    $traceExportReady = !in_array($trace['state'], ['pending', 'unavailable'], true) && empty($ga['refreshing']);
    $traceExportQuery = \Illuminate\Support\Arr::except($gbase + $traceFilters, ['module', 'mode', 'tab']);
@endphp
<x-ui.card title="Pasangan mutasi bank dan SAP GL" icon="layers" class="bank-gl-matches" id="bank-gl-trace">
    <x-slot:action>
        <div class="bank-gl-export-actions">
            <span class="bank-gl-count" data-gl-paired-bank>{{ $ga['paired_bank_count'] }} dari {{ $ga['bank_allocation']['total'] }} mutasi punya pasangan</span>
            @if($canExportTrace)
                <button type="button" class="control-button" data-bank-gl-copy
                    data-copy-url="{{ route('bank.gl-trace.export', $traceExportQuery + ['format' => 'tsv']) }}"
                    @disabled(!$traceExportReady) title="Salin seluruh baris sesuai filter, termasuk halaman berikutnya">Salin tabel</button>
                @if($traceExportReady)
                    <a class="control-button" href="{{ route('bank.gl-trace.export', $traceExportQuery + ['format' => 'csv']) }}" download
                        title="Unduh seluruh baris sesuai filter, termasuk halaman berikutnya">Unduh CSV</a>
                @else
                    <button type="button" class="control-button" disabled title="Tunggu rincian jurnal selesai dimuat">Unduh CSV</button>
                @endif
            @endif
        </div>
    </x-slot:action>

    <form method="GET" action="{{ route('workspace.show', ['module' => 'bank']) }}#bank-gl-trace" class="bank-gl-trace-controls">
        @foreach(array_filter(\Illuminate\Support\Arr::except($gbase + $traceFilters, ['module', 'gl_trace_status', 'gl_trace_search'])) as $name => $value)
            <input type="hidden" name="{{ $name }}" value="{{ $value }}">
        @endforeach
        <label>Cari mutasi atau JE
            <input type="search" name="gl_trace_search" value="{{ $trace['search'] }}" maxlength="100" placeholder="Cari deskripsi mutasi atau nomor JE">
        </label>
        <label>Status
            <select name="gl_trace_status">
                <option value="">Semua status</option>
                @foreach($statusLabels as $value => $label)
                    <option value="{{ $value }}" @selected($trace['status'] === $value)>{{ $label }}</option>
                @endforeach
            </select>
        </label>
        <button type="submit" class="control-button">Terapkan</button>
        @if($traceFilters)
            <a class="control-link" href="{{ route('workspace.show', $gbase) }}#bank-gl-trace">Reset filter</a>
        @endif
    </form>
    @if($canExportTrace)
        <p class="control-caption" data-bank-gl-copy-status role="status" aria-live="polite" hidden></p>
        <dialog class="control-dialog" data-bank-gl-copy-dialog aria-labelledby="bank-gl-copy-title">
            <h2 id="bank-gl-copy-title">Salin tabel Bank-to-GL</h2>
            <p>Salin teks yang dipilih, lalu tempel ke Excel atau spreadsheet.</p>
            <textarea class="bank-gl-copy-text" data-bank-gl-copy-text readonly aria-label="Isi tabel untuk disalin" spellcheck="false"></textarea>
            <div class="control-actions">
                <button type="button" class="control-button" data-bank-gl-copy-select>Pilih semua</button>
                <form method="dialog"><button type="submit" class="control-button">Tutup</button></form>
            </div>
        </dialog>
    @endif
    @if($trace['flow'])
        <div class="bank-gl-trace-filter">
            <strong>Selisih {{ strtolower($flowLabels[$trace['flow']]) }} {{ $gm($ga['movement'][$trace['flow'].'_difference']) }}</strong>
            <span>{{ $trace['total'] }} baris</span>
            <a class="control-link" href="{{ route('workspace.show', $gbase + \Illuminate\Support\Arr::except($traceFilters, ['gl_trace_flow'])) }}#bank-gl-trace">Semua arus</a>
        </div>
    @endif
    @if($trace['state'] === 'unavailable')
        <p class="control-caption">Rincian jurnal dan dokumen terkait belum tersedia.</p>
    @endif
    <div class="control-scroll workspace-compact-scroll" tabindex="0" role="region" aria-label="Pasangan mutasi bank dan SAP GL" data-gl-scroll="pairs"
         data-scroll-key="{{ json_encode([$account->id, $snapshot?->id, $ga['period'] ?? null, $trace['page'], $trace['flow'], $trace['status'], $trace['search']], JSON_THROW_ON_ERROR) }}">
        <table data-gl-row-pairs data-table-scroll role="table">
            <thead role="rowgroup"><tr role="row">
                <th scope="col" role="columnheader">Mutasi bank</th>
                <th scope="col" role="columnheader" class="bank-gl-trace-number">Nominal bank</th>
                <th scope="col" role="columnheader">Jurnal SAP GL</th>
                <th scope="col" role="columnheader" class="bank-gl-trace-number">Nominal JE</th>
                <th scope="col" role="columnheader" class="bank-gl-trace-number bank-gl-trace-difference">Selisih</th>
                <th scope="col" role="columnheader">Status</th>
            </tr></thead>
            <tbody role="rowgroup">
                @forelse($trace['rows'] as $row)
                    @php
                        $bank = $row['bank'];
                        $gl = $row['gl'];
                        $journal = $trace['journals'][$gl['journal_key'] ?? ''] ?? [];
                        $status = $statusLabels[$row['status_group']];
                    @endphp
                    <tr role="row" class="bank-gl-trace-row" data-gl-pair-status="{{ $row['status'] }}" @if($gl) data-gl-line="{{ $gl['key'] }}" @endif>
                        <td role="cell" data-trace-label="Mutasi bank">
                            @if($bank)
                                <time datetime="{{ $bank['date'] }}">{{ $traceDate($bank['date']) }}</time>
                                <a class="control-link bank-gl-mutation-description" data-premium-nav
                                    href="{{ route('workspace.show', array_replace($gbase, ['tab' => 'Matching', 'statement_snapshot_id' => null, 'bank_transaction_id' => $bank['id']])) }}"
                                    title="{{ $bank['description'] }}" data-gl-mutation="{{ $bank['id'] }}">{{ filled($bank['description']) ? $bank['description'] : 'Mutasi #'.substr($bank['id'], 0, 8) }}</a>
                                @unless($gl)<button type="button" class="control-link bank-gl-detail-trigger" data-control-dialog="bank-gl-detail-{{ $loop->index }}" aria-haspopup="dialog" aria-controls="bank-gl-detail-{{ $loop->index }}">Rincian mutasi</button>@endunless
                            @endif
                        </td>
                        <td role="cell" class="bank-gl-trace-number" data-trace-label="Nominal bank">
                            @if($bank)
                                <strong class="faros-amount">{{ $gm($row['amount']) }}</strong>
                                @if($row['amount'] !== $bank['signed'])
                                    <small>Total mutasi <span class="faros-amount">{{ $gm($bank['signed']) }}</span></small>
                                @endif
                            @endif
                        </td>
                        <td role="cell" data-trace-label="Jurnal SAP GL">
                            @if($gl)
                                <div class="bank-gl-row-heading">
                                    <strong>JE {{ $gl['journal_key'] }}</strong> <small>· Baris {{ $gl['line_id'] }}@if(!$bank || $gl['date'] !== $bank['date']) · {{ $traceDate($gl['date']) }}@endif</small>
                                </div>
                                @if(filled($gl['description']))<span class="bank-gl-journal-memo">{{ $gl['description'] }}</span>@endif
                                <div class="bank-gl-row-references">
                                @if(!empty($journal['documents']))
                                    <ul class="bank-gl-source-documents" aria-label="Rujukan SAP">
                                        @foreach($journal['documents'] as $document)<li>{{ $document }}</li>@endforeach
                                    </ul>
                                @endif
                                <button type="button" class="control-link bank-gl-detail-trigger" data-control-dialog="bank-gl-detail-{{ $loop->index }}" aria-haspopup="dialog" aria-controls="bank-gl-detail-{{ $loop->index }}">Rincian JE</button>
                                </div>
                            @endif
                        </td>
                        <td role="cell" class="bank-gl-trace-number" data-trace-label="Nominal JE">
                            @if($gl)
                                <strong class="faros-amount">{{ $gm($row['amount']) }}</strong>
                                @if($row['amount'] !== $gl['signed'])
                                    <small>Total baris JE <span class="faros-amount">{{ $gm($gl['signed']) }}</span></small>
                                @endif
                            @endif
                        </td>
                        <td role="cell" class="bank-gl-trace-number" data-trace-label="Selisih" data-gl-row-difference="{{ $row['difference'] }}">
                            @if(\App\Support\Decimal::cmp($row['difference'], '0') !== 0)
                                <small>{{ $flowLabels[$row['direction']] }}</small>
                                <strong class="faros-amount">{{ $gm($row['difference']) }}</strong>
                            @else
                                <span class="faros-amount">{{ $gm($row['difference']) }}</span>
                            @endif
                        </td>
                        <td role="cell" data-trace-label="Status"><span class="bank-gl-pair-status">{{ $status }}</span></td>
                    </tr>
                @empty
                    <tr role="row"><td role="cell" colspan="6" class="ops-empty">Tidak ada baris {{ $traceFilters ? 'yang sesuai dengan filter' : 'pada periode ini' }}.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    @if($trace['last'] > 1)
        @include('workspace.pages.bank-gl-pagination', [
            'gp' => $trace, 'gparam' => 'pair_gl_page', 'glabel' => $trace['total'].' baris',
            'gbase' => $gbase + $traceFilters, 'ganchor' => '#bank-gl-trace',
        ])
    @endif
    @foreach($trace['rows'] as $detailRow)
        @include('workspace.pages.bank-gl-trace-dialog', ['detailRow' => $detailRow, 'detailId' => 'bank-gl-detail-'.$loop->index])
    @endforeach
</x-ui.card>
