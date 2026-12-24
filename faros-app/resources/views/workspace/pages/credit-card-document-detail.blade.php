<x-ui.card title="Detail Dokumen" icon="statement">
    <p>{{ $selected->issuer_code }} · {{ $selected->card?->name }} ••••{{ $selected->last_four }} · {{ $selected->currency_code }} · {{ $states[$selected->status] }}</p>
    @if(\App\Models\AuditEvent::whereKey($selected->intake_audit_id)->where('action', 'card.document_scan_skipped')->exists())
        <p class="control-caption">Antivirus dinonaktifkan</p>
    @endif
    @if($selected->status === 'queued')<a href="{{ request()->fullUrl() }}#card-detail" class="control-link">Muat ulang status</a>@endif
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
                @if($embedCards)<input type="hidden" name="inbox" value="1">@endif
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
                    @else{{ $row['type'] }}@endif</td><td><span class="faros-amount">{{ $row['currency'] }} {{ $row['amount'] ?? '—' }}</span></td>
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
                @if($embedCards)<input type="hidden" name="inbox" value="1">@endif
                <button class="control-button {{ $action === 'approve' ? 'control-primary' : '' }}" type="submit">{{ $label }}</button>
            </form>
        @endforeach
    </div>
</x-ui.card>
