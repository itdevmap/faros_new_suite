@php
    $detailBank = $detailRow['bank'];
    $detailGl = $detailRow['gl'];
    $detailJournal = $trace['journals'][$detailGl['journal_key'] ?? ''] ?? [];
@endphp
<dialog id="{{ $detailId }}" class="control-dialog bank-gl-trace-dialog" aria-labelledby="{{ $detailId }}-title">
    <header class="bank-gl-dialog-heading">
        <h2 id="{{ $detailId }}-title">{{ $detailGl ? 'Rincian JE '.$detailGl['journal_key'] : 'Rincian mutasi bank' }}</h2>
        <button type="button" class="control-button" data-control-close aria-label="Tutup rincian pasangan">Tutup</button>
    </header>
    <div class="bank-gl-dialog-facts">
        @if($detailBank)
            <section>
                <h3>Mutasi bank · {{ $traceDate($detailBank['date']) }}</h3>
                <p>{{ $detailBank['description'] }}</p>
                <strong class="faros-amount">{{ $gm($detailBank['signed']) }}</strong>
            </section>
        @endif
        @if($detailGl)
            <section>
                <h3>JE {{ $detailGl['journal_key'] }} · Baris {{ $detailGl['line_id'] }} · {{ $traceDate($detailGl['date']) }}</h3>
                <p>{{ $detailGl['description'] }}</p>
                <p>{{ $traceAccountLabel($account->gl_account) }}</p>
                <strong class="faros-amount">{{ $gm($detailGl['signed']) }}</strong>
            </section>
        @endif
    </div>
    <div class="bank-gl-dialog-allocation">
        <span>Nominal pasangan <strong class="faros-amount">{{ $gm($detailRow['amount']) }}</strong></span>
        <span>Selisih <strong class="faros-amount">{{ $gm($detailRow['difference']) }}</strong></span>
    </div>
    @if(!empty($detailJournal['documents']))
        <section class="bank-gl-dialog-section">
            <h3>Rujukan SAP</h3>
            <ul class="bank-gl-dialog-documents">@foreach($detailJournal['documents'] as $document)<li>{{ $document }}</li>@endforeach</ul>
        </section>
    @endif
    @if(!empty($detailJournal['lines']))
        <section class="bank-gl-dialog-section">
            <h3>Rincian baris jurnal</h3>
            <p class="control-caption">Debit dan kredit dalam mata uang lokal SAP</p>
            <div class="control-scroll">
                <table class="bank-gl-detail-table">
                    <thead><tr><th scope="col">Baris</th><th scope="col">Akun GL</th><th scope="col">Debit</th><th scope="col">Kredit</th></tr></thead>
                    <tbody>@foreach($detailJournal['lines'] as $line)
                        <tr>
                            <td>{{ $line['line'] ?? '—' }}</td>
                            <td>{{ $traceAccountLabel($line['account'] ?? null) }}</td>
                            <td class="faros-amount">{{ $line['debit'] === null ? '—' : $localAmount($line['debit']) }}</td>
                            <td class="faros-amount">{{ $line['credit'] === null ? '—' : $localAmount($line['credit']) }}</td>
                        </tr>
                    @endforeach</tbody>
                </table>
            </div>
        </section>
    @elseif($detailGl)
        <p class="control-caption">Rincian baris jurnal belum tersedia.</p>
    @endif
</dialog>
